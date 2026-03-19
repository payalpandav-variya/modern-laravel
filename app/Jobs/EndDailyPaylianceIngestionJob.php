<?php

namespace App\Jobs;

use App\Enums\IngestionStatus;
use App\Models\DailyPaylianceIngestionJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Job to complete the daily Payliance ingestion process.
 *
 * This job is dispatched by the batch's finally() callback after all
 * FetchDailyPaylianceIngestionJob jobs have completed (successfully or not).
 * It:
 * 1. Updates the ingestion job status to 'ingested'
 * 2. Sets the completed_at timestamp
 * 3. Logs a warning if any gateways failed (gateways_processed < gateways_to_be_processed)
 *
 * This job runs regardless of whether individual gateway fetches succeeded,
 * allowing the ingestion to complete with partial data when some gateways fail.
 * The fetched data is then ready for the settlement processing stage.
 *
 * @see BeginDailyPaylianceIngestionJob Initiates the ingestion process
 * @see FetchDailyPaylianceIngestionJob Fetches from individual gateways
 */
class EndDailyPaylianceIngestionJob implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public DailyPaylianceIngestionJob $ingestionJob,
        public bool $chainSettlement = false
    ) {}

    /**
     * Execute the job.
     *
     * Marks the ingestion as complete and logs the outcome.
     * If gateways_processed doesn't match gateways_to_be_processed,
     * logs a warning to indicate partial failure.
     */
    public function handle(): void
    {
        Log::info('Ending Daily Payliance Ingestion Job', ['ingestion_job_id' => $this->ingestionJob->id, 'job_date' => $this->ingestionJob->job_date?->toDateString()]);

        $gatewayJobs = $this->ingestionJob->gatewayJobs;
        $gatewaysProcessed = $gatewayJobs
            ->where('ingestion_status', IngestionStatus::Ingested)
            ->count();

        $this->ingestionJob->update([
            'ingestion_status' => IngestionStatus::Ingested,
            'gateways_processed' => $gatewaysProcessed,
            'last_attempted_at' => now(),
            'completed_at' => now(),
        ]);

        if ($this->ingestionJob->gateways_to_be_processed !== $gatewaysProcessed) {
            Log::warning('Daily Payliance Ingestion Job completed with failed gateways', [
                'ingestion_job_id' => $this->ingestionJob->id,
                'job_date' => $this->ingestionJob->job_date?->toDateString(),
                'gateways_to_be_processed' => $this->ingestionJob->gateways_to_be_processed,
                'gateways_processed' => $gatewaysProcessed,
            ]);
        } else {
            Log::info('Daily Payliance Ingestion Job completed', [
                'ingestion_job_id' => $this->ingestionJob->id,
                'job_date' => $this->ingestionJob->job_date?->toDateString(),
                'gateways_processed' => $gatewaysProcessed,
            ]);
        }

        if ($this->chainSettlement) {
            Log::info('Chaining settlement for ingestion job', ['ingestion_job_id' => $this->ingestionJob->id]);
            dispatch(new BeginDailyPaylianceSettlementJob($this->ingestionJob));
        }
    }
}
