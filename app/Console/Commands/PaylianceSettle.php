<?php

namespace App\Console\Commands;

use App\Enums\GatewayStatus;
use App\Enums\IngestionStatus;
use App\Jobs\BeginDailyPaylianceIngestionJob;
use App\Jobs\BeginDailyPaylianceSettlementJob;
use App\Models\DailyPaylianceIngestionJob;
use App\Models\Gateway;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PaylianceSettle extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'payliance:settle {--ingestion= : The ID of the ingestion job to process} {--date= : The date to fetch transaction data for (any format Carbon can parse, defaults to today)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Processes ingested Payliance data to update transaction states';

    /**
     * The console command help text.
     *
     * @var string
     */
    protected $help = <<<'HELP'
This command processes settlement and return data, updating transaction states accordingly.

<comment>Usage modes:</comment>
  1. <info>Without --ingestion</info>: Runs a full ingestion + settlement cycle for today
     (or the date specified with --date). This fetches fresh data from Payliance
     and then processes it.

  2. <info>With --ingestion</info>: Processes settlement for an existing ingestion job.
     The ingestion job must have status 'ingested' before settlement can begin.

<comment>Exit codes:</comment>
  0 - Settlement completed successfully
  1 - Error occurred (job not found, not ready, invalid date, or no active gateways)
HELP;

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $ingestionId = $this->option('ingestion');

        if ($ingestionId) {
            $ingestionJob = DailyPaylianceIngestionJob::find($ingestionId);

            if (! $ingestionJob) {
                Log::warning('Settlement command failed: ingestion job not found', [
                    'ingestion_job_id' => $ingestionId,
                ]);
                $this->error("Ingestion job with ID '{$ingestionId}' not found.");

                return 1;
            }

            if ($ingestionJob->ingestion_status !== IngestionStatus::Ingested) {
                Log::warning('Settlement command failed: ingestion job not ready', [
                    'ingestion_job_id' => $ingestionId,
                    'current_status' => $ingestionJob->ingestion_status->value,
                ]);
                $this->error("Ingestion job is not ready for settlement. Current status: '{$ingestionJob->ingestion_status->value}'");

                return 1;
            }

            Log::info('Settlement command initiated for existing ingestion', [
                'ingestion_job_id' => $ingestionJob->id,
                'job_date' => $ingestionJob->job_date?->toDateString(),
            ]);

            BeginDailyPaylianceSettlementJob::dispatchSync($ingestionJob);

            return 0;
        }

        // No --ingestion provided, run ingestion with chained settlement
        $gatewayCount = Gateway::whereIn('status', [GatewayStatus::Active, GatewayStatus::Sandbox])->count();

        if ($gatewayCount === 0) {
            Log::warning('Settlement command failed: no active gateways');
            $this->error('No active gateways found.');

            return 1;
        }

        $dateOption = $this->option('date');

        if ($dateOption) {
            try {
                $date = Carbon::parse($dateOption);
            } catch (\Exception $e) {
                Log::warning('Settlement command failed: invalid date format', [
                    'date_option' => $dateOption,
                ]);
                $this->error("Invalid date format: '{$dateOption}'. Please provide a valid date.");

                return 1;
            }

            if ($date->isFuture()) {
                Log::warning('Settlement command failed: future date provided', [
                    'date' => $date->toDateString(),
                ]);
                $this->error('Cannot fetch settlement data for a future date.');

                return 1;
            }
        } else {
            $date = Carbon::today();
        }

        Log::info('Settlement command initiated with fresh ingestion', [
            'date' => $date->toDateString(),
            'gateway_count' => $gatewayCount,
        ]);

        dispatch(new BeginDailyPaylianceIngestionJob($date, chainSettlement: true));

        return 0;
    }
}
