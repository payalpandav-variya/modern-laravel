<?php

namespace App\Jobs;

use App\Enums\SettlementStatus;
use App\Models\DailyPaylianceIngestionJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Job to finalize settlement processing for a daily ingestion job.
 *
 * This job calculates the settlement counts by querying gateway job statuses
 * and marks the ingestion job as processed.
 */
class EndDailyPaylianceSettlementJob implements ShouldQueue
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
        $gatewayJobs = $this->ingestionJob->gatewayJobs;

        $gatewaysToSettle = $gatewayJobs->count();
        $gatewaysSettled = $gatewayJobs
            ->where('settlement_status', SettlementStatus::Settled)
            ->count();

        $this->ingestionJob->gateways_to_settle = $gatewaysToSettle;
        $this->ingestionJob->gateways_settled = $gatewaysSettled;
        $this->ingestionJob->settlement_status = SettlementStatus::Settled;
        $this->ingestionJob->save();

        $logLevel = $gatewaysSettled < $gatewaysToSettle ? 'warning' : 'info';
        Log::{$logLevel}('Settlement processing completed', [
            'ingestion_job_id' => $this->ingestionJob->id,
            'job_date' => $this->ingestionJob->job_date?->toDateString(),
            'gateways_to_settle' => $gatewaysToSettle,
            'gateways_settled' => $gatewaysSettled,
            'all_gateways_settled' => $gatewaysSettled === $gatewaysToSettle,
        ]);
    }
}
