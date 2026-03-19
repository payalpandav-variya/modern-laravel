<?php

namespace App\Jobs;

use App\Enums\PaylianceSourceType;
use App\Models\DailyPaylianceGatewayIngestionJob;
use App\Models\DailyPaylianceIngestionJob;
use App\Models\DailyPaylianceTransactionUpdate;
use App\Models\Gateway;
use Carbon\Carbon;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Job to fetch transaction updates from a single gateway's Payliance API.
 *
 * This job is dispatched as part of a batch by BeginDailyPaylianceIngestionJob,
 * with one instance per active/sandbox gateway. It:
 * 1. Creates/updates a DailyPaylianceGatewayIngestionJob record to track this gateway's fetch
 * 2. Calls the gateway's adapter to fetch transaction updates from Payliance
 * 3. Stores the updates as DailyPaylianceTransactionUpdate records
 * 4. Marks the gateway job as complete or failed
 *
 * Retry behaviour:
 * - Retries up to 3 times on failure (initial + 2 retries)
 * - Backoff period between retries is configurable via PAYLIANCE_RETRY_BACKOFF
 * - Uses updateOrCreate to prevent duplicate gateway job records on retry
 *
 * Failure handling:
 * - On failure, marks the gateway job as failed and re-throws the exception
 * - Does not save partial data - either all transactions are saved or none
 * - Individual gateway failures don't block other gateways in the batch
 *
 * @see BeginDailyPaylianceIngestionJob Initiates the ingestion process
 * @see EndDailyPaylianceIngestionJob Completes the ingestion process
 */
class FetchDailyPaylianceIngestionJob implements ShouldQueue
{
    use Batchable;
    use Queueable;
    use SerializesModels;

    /**
     * The number of times the job should try (initial + 2 retries).
     */
    public $tries = 3;

    /**
     * Get the backoff time in seconds between retries.
     * Defaults to 1 hour, configurable via PAYLIANCE_RETRY_BACKOFF env.
     *
     * @return array<int>
     */
    public function backoff(): array
    {
        $seconds = (int) config('services.payliance.retry_backoff', 3600);

        return [$seconds, $seconds];
    }

    public function __construct(
        public DailyPaylianceIngestionJob $ingestionJob,
        public Gateway $gateway,
        public ?Carbon $windowStart = null,
        public ?Carbon $windowEnd = null
    ) {
        $this->windowStart = $windowStart ?? Carbon::today()->startOfDay();
        $this->windowEnd = $windowEnd ?? Carbon::today()->endOfDay();
    }

    /**
     * Handles the fetching of transaction updates for a single gateway for the daily Payliance ingestion job.
     *
     * This method creates a gateway job for the specified gateway, fetches any
     * transaction updates from the gateway's adapter, and stores them in the database
     * before marking the job as ingested.
     *
     * In the event of an error during the fetch process, it updates the gateway job's
     * status to 'failed' and logs the error. It does not save partial jobs i.e. there will
     * either be a complete job with complete transaction updates or a failed job with
     * no transactions.
     */
    public function handle()
    {
        Log::info('Processing gateway job', ['ingestion_job_id' => $this->ingestionJob->id, 'gateway_id' => $this->gateway->id, 'attempt' => $this->attempts()]);

        // Use updateOrCreate to handle retries - don't create duplicate records
        $gatewayJob = $this->ingestionJob->gatewayJobs()->updateOrCreate(
            ['gateway_id' => $this->gateway->id],
            array_merge(DailyPaylianceGatewayIngestionJob::fetching($this->gateway), [
                'attempts' => $this->attempts(),
                'window_start' => $this->windowStart,
                'window_end' => $this->windowEnd,
            ])
        );

        try {
            Log::debug('Fetching transaction updates', ['ingestion_job_id' => $this->ingestionJob->id, 'gateway_id' => $this->gateway->id]);
            $updates = $this->gateway->adapter()->updates($this->windowStart, $this->windowEnd);

            $settlementUpdates = DailyPaylianceTransactionUpdate::fromRawTransactions(
                $this->gateway,
                $gatewayJob,
                $updates['settlements'],
                PaylianceSourceType::Settlement
            );

            $returnUpdates = DailyPaylianceTransactionUpdate::fromRawTransactions(
                $this->gateway,
                $gatewayJob,
                $updates['returns'],
                PaylianceSourceType::Return
            );

            $transactionUpdates = array_merge($settlementUpdates, $returnUpdates);

            $gatewayJob->transactionUpdates()->createMany($transactionUpdates);
            $gatewayJob->markComplete();

            Log::debug('Fetch transactions completed', ['ingestion_job_id' => $this->ingestionJob->id, 'gateway_id' => $this->gateway->id, 'transaction_count' => count($transactionUpdates)]);
        } catch (\Exception $e) {
            Log::error('Error fetching transaction updates', ['ingestion_job_id' => $this->ingestionJob->id, 'gateway_id' => $this->gateway->id, 'error' => $e->getMessage()]);
            $gatewayJob->markFailed();
            throw $e;
        }
        Log::info('Completed a gateway job', ['ingestion_job_id' => $this->ingestionJob->id, 'gateway_id' => $this->gateway->id]);
    }

    /**
     * Handle a job failure after all retries are exhausted.
     */
    public function failed(\Throwable $exception): void
    {
        $gatewayJob = $this->ingestionJob->gatewayJobs()
            ->where('gateway_id', $this->gateway->id)
            ->first();

        if ($gatewayJob) {
            $gatewayJob->markFailed();
        }

        Log::error('Gateway ingestion permanently failed', [
            'ingestion_job_id' => $this->ingestionJob->id,
            'gateway_id' => $this->gateway->id,
            'error' => $exception->getMessage(),
        ]);
    }
}
