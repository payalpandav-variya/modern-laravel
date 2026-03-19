<?php

namespace Database\Factories;

use App\Enums\PaylianceSourceType;
use App\Models\DailyPaylianceGatewayIngestionJob;
use App\Models\DailyPaylianceTransactionUpdate;
use App\Models\Gateway;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyPaylianceTransactionUpdate>
 */
class DailyPaylianceTransactionUpdateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Creates a settlement update by default. Use settlement() or return()
     * states for specific update types.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source' => PaylianceSourceType::Settlement,
            'raw' => [],
        ];
    }

    /**
     * Create a settlement update for a transaction.
     *
     * @param  Transaction  $transaction  The transaction being settled.
     * @param  string|null  $settleDate  The settlement date (defaults to tomorrow).
     */
    public function settlement(Transaction $transaction, ?string $settleDate = null): static
    {
        $settleDate = $settleDate ?? now()->addDay()->toDateString();

        return $this->state(fn (array $attributes) => [
            'transaction_id' => $transaction->id,
            'source' => PaylianceSourceType::Settlement,
            'raw' => [
                'UniqueTranId' => $transaction->id,
                'SettleDate' => $settleDate,
                'Amount' => $transaction->check_amount,
            ],
        ]);
    }

    /**
     * Create a return update for a transaction.
     *
     * @param  Transaction  $transaction  The transaction being returned.
     * @param  int  $tranStatus  The return status: 1=chargeback, 2=failed, 3=NOC.
     * @param  string|null  $returnDate  The return date (defaults to tomorrow).
     * @param  string|null  $returnReason  The NACHA return reason code (defaults to random).
     * @param  string|null  $addenda  The addenda description (defaults to matching reason code).
     */
    public function return(
        Transaction $transaction,
        int $tranStatus,
        ?string $returnDate = null,
        ?string $returnReason = null,
        ?string $addenda = null
    ): static {
        $returnDate = $returnDate ?? now()->addDay()->toDateString();
        $returnReason = $returnReason ?? fake()->nachaCode();
        $addenda = $addenda ?? fake()->nachaDescription($returnReason);

        return $this->state(fn (array $attributes) => [
            'transaction_id' => $transaction->id,
            'source' => PaylianceSourceType::Return,
            'raw' => [
                'UniqueTranId' => $transaction->id,
                'TranStatus' => $tranStatus,
                'DateReturned' => $returnDate,
                'ReturnReason' => $returnReason,
                'Addenda' => $addenda,
                'Amount' => $transaction->check_amount,
            ],
        ]);
    }

    /**
     * Create a chargeback return (TranStatus 1).
     *
     * @param  Transaction  $transaction  The transaction being charged back.
     * @param  string|null  $returnDate  The return date (defaults to tomorrow).
     */
    public function chargeback(Transaction $transaction, ?string $returnDate = null): static
    {
        return $this->return($transaction, 1, $returnDate);
    }

    /**
     * Create a failed return (TranStatus 2).
     *
     * @param  Transaction  $transaction  The transaction that failed.
     * @param  string|null  $returnDate  The return date (defaults to tomorrow).
     */
    public function failed(Transaction $transaction, ?string $returnDate = null): static
    {
        return $this->return($transaction, 2, $returnDate);
    }

    /**
     * Create a Notification of Change return (TranStatus 3).
     *
     * @param  Transaction  $transaction  The transaction with a NOC.
     * @param  string|null  $returnDate  The return date (defaults to tomorrow).
     */
    public function noc(Transaction $transaction, ?string $returnDate = null): static
    {
        return $this->return($transaction, 3, $returnDate);
    }

    /**
     * Associate with a specific gateway ingestion job.
     *
     * @param  DailyPaylianceGatewayIngestionJob  $gatewayJob  The gateway job to associate with.
     */
    public function forGatewayJob(DailyPaylianceGatewayIngestionJob $gatewayJob): static
    {
        return $this->state(fn (array $attributes) => [
            'daily_payliance_gateway_ingestion_job_id' => $gatewayJob->id,
            'gateway_id' => $gatewayJob->gateway_id,
        ]);
    }

    /**
     * Associate with a specific gateway.
     *
     * @param  Gateway  $gateway  The gateway to associate with.
     */
    public function forGateway(Gateway $gateway): static
    {
        return $this->state(fn (array $attributes) => [
            'gateway_id' => $gateway->id,
        ]);
    }
}
