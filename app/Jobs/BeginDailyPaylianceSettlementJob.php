<?php

namespace App\Jobs;

use App\Enums\SettlementStatus;
use App\Models\DailyPaylianceIngestionJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;

/**
 * Job to begin processing settlements from a completed Payliance ingestion.
 *
 * This job dispatches a ProcessDailyPaylianceGatewaySettlementJob for each
 * gateway job within the ingestion, allowing parallel processing of
 * transaction updates per gateway.
 */
class BeginDailyPaylianceSettlementJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public DailyPaylianceIngestionJob $ingestionJob
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $ingestionJob = $this->ingestionJob;
        $gatewayJobs = $ingestionJob->gatewayJobs;
        $gatewayJobCount = $gatewayJobs->count();

        // Mark settlement as in progress
        $ingestionJob->update(['settlement_status' => SettlementStatus::Settling]);

        Log::info('Settlement processing started', [
            'ingestion_job_id' => $ingestionJob->id,
            'job_date' => $ingestionJob->job_date?->toDateString(),
            'gateway_count' => $gatewayJobCount,
        ]);

        if ($gatewayJobCount === 0) {
            // No gateways to process - mark as settled immediately
            $ingestionJob->update([
                'settlement_status' => SettlementStatus::Settled,
                'gateways_to_settle' => 0,
                'gateways_settled' => 0,
            ]);

            Log::info('Settlement processing completed with no gateways to process', [
                'ingestion_job_id' => $ingestionJob->id,
            ]);

            return;
        }

        $settlementJobs = $gatewayJobs
            ->map(fn ($gatewayJob) => new ProcessDailyPaylianceGatewaySettlementJob($gatewayJob))
            ->toArray();

        Bus::batch($settlementJobs)
            ->allowFailures()
            ->finally(function () use ($ingestionJob) {
                dispatch(new EndDailyPaylianceSettlementJob($ingestionJob->fresh()));
            })
            ->dispatch();
    }
}
