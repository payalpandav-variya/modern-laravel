<?php

namespace App\Console\Commands;

use App\Jobs\BeginDailyPaylianceIngestionJob;
use Carbon\Carbon;
use Illuminate\Console\Command;

class PaylianceIngest extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'payliance:ingest {--date= : The date to fetch transaction data for (any format Carbon can parse, defaults to today)} {--settle : Automatically run settlement after ingestion completes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Ingests the daily Payliance transaction data via API';

    /**
     * Get the console command help text.
     */
    public function getHelp(): string
    {
        return <<<'HELP'
        This command initiates the daily Payliance ingestion process,
        fetching transaction updates from all active and sandbox gateways.

        <comment>Architecture:</comment>
        The process uses a 3-job pipeline executed via Laravel's queue system:

          1. <info>BeginDailyPaylianceIngestionJob</info>
             Creates a DailyPaylianceIngestionJob record and dispatches a batch
             of FetchDailyPaylianceIngestionJob jobs (one per gateway).

          2. <info>FetchDailyPaylianceIngestionJob</info> (per gateway)
             Fetches transaction updates from each gateway's Payliance API
             and stores them as DailyPaylianceTransactionUpdate records.

          3. <info>EndDailyPaylianceIngestionJob</info>
             Marks the ingestion job as complete and ready for processing.

        <comment>Retry Behaviour:</comment>
        Each gateway fetch job will retry up to 3 times on failure, with a
        configurable backoff period between attempts (default: 1 hour).

        Set the backoff period via environment variable:
          <info>PAYLIANCE_RETRY_BACKOFF=3600</info>  (seconds, default: 3600)

        <comment>Partial Failure Handling:</comment>
        Individual gateway fetches can fail without blocking others. The
        ingestion job will complete even if some gateways fail, logging
        a warning when gateways_processed < gateways_to_be_processed.

        <comment>Monitoring:</comment>
        Check progress via the database tables:
          - <info>daily_payliance_ingestion_jobs</info>: Overall job status
          - <info>daily_payliance_gateway_jobs</info>: Per-gateway status
          - <info>daily_payliance_transaction_updates</info>: Fetched transactions
        HELP;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $dateOption = $this->option('date');

        if ($dateOption) {
            try {
                $date = Carbon::parse($dateOption);
            } catch (\Exception $e) {
                $this->error("Invalid date format: '{$dateOption}'. Please provide a valid date.");

                return 1;
            }

            if ($date->isFuture()) {
                $this->error('Cannot fetch settlement data for a future date.');

                return 1;
            }
        } else {
            $date = Carbon::today();
        }

        dispatch(new BeginDailyPaylianceIngestionJob($date, $this->option('settle')));
    }
}
