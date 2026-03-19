<?php

namespace App\Jobs;

use App\Enums\GatewayStatus;
use App\Enums\IngestionStatus;
use App\Models\DailyPaylianceIngestionJob;
use App\Models\Gateway;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;

/**
 * Job to initiate the daily Payliance ingestion process.
 *
 * This is the entry point for the ingestion pipeline. It:
 * 1. Creates a DailyPaylianceIngestionJob record to track overall progress
 * 2. Queries all active and sandbox gateways
 * 3. Dispatches a batch of FetchDailyPaylianceIngestionJob jobs (one per gateway)
 * 4. Configures the batch to dispatch EndDailyPaylianceIngestionJob on completion
 *
 * The batch is configured with allowFailures() so individual gateway failures
 * don't prevent other gateways from being processed.
 *
 * @see FetchDailyPaylianceIngestionJob For individual gateway fetching
 * @see EndDailyPaylianceIngestionJob For ingestion completion
 */
class BeginDailyPaylianceIngestionJob implements ShouldQueue
{
    use Queueable;

    public Carbon $windowStart;

    public Carbon $windowEnd;

    public bool $chainSettlement;

    /**
     * Create a new job instance.
     *
     * @param  Carbon|null  $date  The date to fetch settlement data for (defaults to today).
     *                             Any time component will be normalized to start/end of day.
     * @param  bool  $chainSettlement  Whether to automatically run settlement after ingestion completes.
     */
    public function __construct(?Carbon $date = null, bool $chainSettlement = false)
    {
        $date = $date ?? Carbon::today();
        $this->windowStart = $date->copy()->startOfDay();
        $this->windowEnd = $date->copy()->endOfDay();
        $this->chainSettlement = $chainSettlement;
    }

    /**
     * Execute the job.
     *
     * Creates an ingestion job record, dispatches fetch jobs for all
     * active/sandbox gateways as a batch, and schedules the end job
     * to run when the batch completes (regardless of individual failures).
     */
    public function handle()
    {
        Log::info('Starting Daily Payliance Ingestion Job', [
            'window_start' => $this->windowStart->toISOString(),
            'window_end' => $this->windowEnd->toISOString(),
        ]);

        $gateways = Gateway::whereIn('status', [GatewayStatus::Active, GatewayStatus::Sandbox])->get();

        $job = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => $gateways->count(),
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => $this->windowStart,
            'window_start' => $this->windowStart,
            'window_end' => $this->windowEnd,
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        Log::debug('Created Daily Payliance Ingestion Job', ['ingestion_job_id' => $job->id, 'gateway_count' => $gateways->count()]);

        $jobs = $gateways->map(function (Gateway $gateway) use ($job) {
            return new FetchDailyPaylianceIngestionJob($job, $gateway, $this->windowStart, $this->windowEnd);
        })->toArray();

        if (count($jobs) === 0) {
            dispatch(new EndDailyPaylianceIngestionJob($job, $this->chainSettlement));
        } else {
            $chainSettlement = $this->chainSettlement;
            Bus::batch($jobs)
                ->name('Fetch Daily Payliance Ingestion Jobs for Job '.$job->id)
                ->allowFailures()
                ->finally(function () use ($job, $chainSettlement) {
                    dispatch(new EndDailyPaylianceIngestionJob($job->fresh(), $chainSettlement));
                    Log::info('Batch completed for Job (with possible failures)', ['ingestion_job_id' => $job->id]);
                })
                ->dispatch();
        }

        Log::info('Daily Payliance Ingestion Job started successfully', ['ingestion_job_id' => $job->id, 'gateway_count' => $gateways->count()]);
    }
}
