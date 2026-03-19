<?php

namespace App\Jobs;

use App\Enums\PaylianceSourceType;
use App\Enums\SettlementStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\DailyPaylianceGatewayIngestionJob;
use App\Models\Transaction;
use App\Models\TransactionState;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Job to process settlement transaction updates for a single gateway.
 *
 * This job processes all transaction updates from a gateway ingestion job,
 * updating the corresponding transaction states based on whether they are
 * settlements (marking as Settled) or returns (marking as Failed).
 */
class ProcessDailyPaylianceGatewaySettlementJob implements ShouldQueue
{
    use Batchable;
    use Queueable;

    public function __construct(
        public DailyPaylianceGatewayIngestionJob $gatewayJob
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $ingestionJobId = $this->gatewayJob->daily_payliance_ingestion_job_id;
        $gatewayJobId = $this->gatewayJob->id;
        $gatewayId = $this->gatewayJob->gateway_id;

        // Counters for summary logging
        $counts = [
            'settled' => 0,
            'failed' => 0,
            'chargebacks' => 0,
            'nocs' => 0,
            'skipped_not_found' => 0,
            'skipped_duplicate' => 0,
        ];

        foreach ($this->gatewayJob->transactionUpdates as $update) {
            $transaction = Transaction::find($update->transaction_id);

            if (! $transaction) {
                $counts['skipped_not_found']++;
                Log::warning('Settlement update skipped: transaction not found', [
                    'ingestion_job_id' => $ingestionJobId,
                    'gateway_job_id' => $gatewayJobId,
                    'transaction_id' => $update->transaction_id,
                    'source' => $update->source,
                ]);

                continue;
            }

            $date = $update->raw['SettleDate'] ?? $update->raw['DateReturned'] ?? null;
            $hash = TransactionState::hashFromRaw($update->raw, $update->source);

            // Only process if we haven't already processed this exact update
            if ($transaction->transactionStates()->where('hash', $hash)->exists()) {
                $counts['skipped_duplicate']++;

                continue;
            }

            if ($update->source === PaylianceSourceType::Return && $update->raw['TranStatus'] === 1) {

                DB::transaction(function () use ($transaction, $update, $date, $hash, &$counts, $ingestionJobId, $gatewayJobId) {
                    // Create chargeback transaction with opposite type
                    $chargebackType = $transaction->transaction_type === TransactionType::Debit
                        ? TransactionType::Credit
                        : TransactionType::Debit;

                    $chargebackTransaction = Transaction::create([
                        'merchant_id' => $transaction->merchant_id,
                        'gateway_id' => $transaction->gateway_id,
                        'customer_id' => $transaction->customer_id,
                        'payment_method_id' => $transaction->payment_method_id,
                        'amount' => $transaction->amount,
                        'transaction_type' => $chargebackType,
                        'original_transaction_id' => $transaction->id,
                    ]);

                    $chargebackTransaction->transactionStates()->save(new TransactionState([
                        'state' => TransactionStatus::Unknown,
                        'message' => "Automatic chargeback for {$transaction->id}, please check your account",
                        'raw' => $update->raw,
                        'date' => $date,
                        'hash' => $hash,
                    ]));

                    // Update original transaction
                    $transaction->chargeback_transaction_id = $chargebackTransaction->id;
                    $transaction->save();

                    $transaction->transactionStates()->save(new TransactionState([
                        'state' => TransactionStatus::Chargeback,
                        'message' => "{$update->raw['ReturnReason']} - {$update->raw['Addenda']}",
                        'raw' => $update->raw,
                        'date' => $date,
                        'hash' => $hash,
                    ]));

                    $counts['chargebacks']++;
                    Log::info('Chargeback transaction created', [
                        'ingestion_job_id' => $ingestionJobId,
                        'gateway_job_id' => $gatewayJobId,
                        'original_transaction_id' => $transaction->id,
                        'chargeback_transaction_id' => $chargebackTransaction->id,
                        'amount' => $transaction->amount,
                        'reason' => $update->raw['ReturnReason'] ?? null,
                    ]);
                });

            } elseif ($update->source === PaylianceSourceType::Return && $update->raw['TranStatus'] === 3) {
                $transaction->transactionStates()->save(new TransactionState([
                    'state' => TransactionStatus::Pending,
                    'message' => "{$update->raw['ReturnReason']} - {$update->raw['Addenda']}",
                    'raw' => $update->raw,
                    'date' => $date,
                    'hash' => $hash,
                ]));
                $counts['nocs']++;
            } elseif ($update->source === PaylianceSourceType::Return) {
                $transaction->transactionStates()->save(new TransactionState([
                    'state' => TransactionStatus::Failed,
                    'message' => "{$update->raw['ReturnReason']} - {$update->raw['Addenda']}",
                    'raw' => $update->raw,
                    'date' => $date,
                    'hash' => $hash,
                ]));
                $counts['failed']++;
            } else {
                $transaction->transactionStates()->save(new TransactionState([
                    'state' => TransactionStatus::Settled,
                    'message' => 'Transaction settled',
                    'raw' => $update->raw,
                    'date' => $date,
                    'hash' => $hash,
                ]));
                $counts['settled']++;
            }
        }

        $this->gatewayJob->settlement_status = SettlementStatus::Settled;
        $this->gatewayJob->save();

        Log::info('Gateway settlement processing completed', [
            'ingestion_job_id' => $ingestionJobId,
            'gateway_job_id' => $gatewayJobId,
            'gateway_id' => $gatewayId,
            'settled' => $counts['settled'],
            'failed' => $counts['failed'],
            'chargebacks' => $counts['chargebacks'],
            'nocs' => $counts['nocs'],
            'skipped_not_found' => $counts['skipped_not_found'],
            'skipped_duplicate' => $counts['skipped_duplicate'],
            'total_processed' => $counts['settled'] + $counts['failed'] + $counts['chargebacks'] + $counts['nocs'],
        ]);
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        $this->gatewayJob->update(['settlement_status' => SettlementStatus::Failed]);

        Log::error('Gateway settlement processing failed', [
            'ingestion_job_id' => $this->gatewayJob->daily_payliance_ingestion_job_id,
            'gateway_job_id' => $this->gatewayJob->id,
            'gateway_id' => $this->gatewayJob->gateway_id,
            'error' => $exception->getMessage(),
        ]);
    }
}
