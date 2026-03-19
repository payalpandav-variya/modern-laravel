# Payliance Settlement

This document describes the Payliance settlement system, which consists of two phases:
1. **Ingestion**: Fetches transaction updates from all active gateways via the Payliance API
2. **Settlement Processing**: Updates transaction states based on the ingested data

## Overview

The settlement process runs daily (via scheduler) and:

1. Queries all active and sandbox gateways
2. Fetches transaction updates (settlements, returns) from each gateway's Payliance API
3. Stores the updates for later processing
4. Processes the updates to update transaction states (settled, failed, chargeback, etc.)
5. Handles failures gracefully with retries

## Running Settlement

### Scheduled Execution

The full ingestion + settlement runs automatically via Laravel's scheduler at 7pm ET (configurable).
The schedule is defined in `routes/console.php`.

### Manual Execution

```bash
# Run full ingestion + settlement for today (recommended)
php artisan payliance:settle

# Run for a specific date (backfilling)
php artisan payliance:settle --date=2024-03-15
php artisan payliance:settle --date="March 15, 2024"

# Process settlement for an existing ingestion job
php artisan payliance:settle --ingestion=<ingestion_job_id>

# For detailed help
php artisan help payliance:settle
```

### Ingestion Only (without settlement)

If you need to run ingestion separately:

```bash
# Run ingestion only
php artisan payliance:ingest

# Run ingestion with chained settlement
php artisan payliance:ingest --settle

# For a specific date
php artisan payliance:ingest --date=2024-03-15
```

The `--date` option accepts any format that Carbon can parse. The date cannot be in the future.

Commands dispatch jobs to the queue and return immediately. Monitor progress via the database or logs.

## Architecture

The system uses a 6-job pipeline executed via Laravel's queue system:

### Phase 1: Ingestion

```
┌─────────────────────────────────────┐
│  BeginDailyPaylianceIngestionJob   │
│  - Creates ingestion job record     │
│  - Dispatches batch of fetch jobs   │
└──────────────────┬──────────────────┘
                   │
                   ▼
┌─────────────────────────────────────┐
│  FetchDailyPaylianceIngestionJob   │  ← One per gateway (batched)
│  - Fetches from Payliance API       │
│  - Stores transaction updates       │
│  - Retries on failure (3 attempts)  │
└──────────────────┬──────────────────┘
                   │
                   ▼
┌─────────────────────────────────────┐
│  EndDailyPaylianceIngestionJob     │
│  - Marks ingestion as complete      │
│  - Logs any failed gateways         │
│  - Chains to settlement (if flag)   │
└─────────────────────────────────────┘
```

### Phase 2: Settlement Processing

```
┌─────────────────────────────────────┐
│  BeginDailyPaylianceSettlementJob  │
│  - Dispatches batch of process jobs │
└──────────────────┬──────────────────┘
                   │
                   ▼
┌──────────────────────────────────────────┐
│  ProcessDailyPaylianceGatewaySettlement │  ← One per gateway (batched)
│  - Processes transaction updates         │
│  - Updates transaction states            │
│  - Creates chargeback transactions       │
│  - Skips duplicates via hash check       │
└──────────────────┬───────────────────────┘
                   │
                   ▼
┌─────────────────────────────────────┐
│  EndDailyPaylianceSettlementJob    │
│  - Marks settlement as complete     │
│  - Logs settlement counts           │
└─────────────────────────────────────┘
```

### Job Batching

Gateway fetch jobs are dispatched as a Laravel Batch, which:

- Runs jobs in parallel (based on queue worker configuration)
- Allows individual jobs to fail without blocking others
- Triggers the End job when all jobs complete (success or failure)

## Database Schema

### `daily_payliance_ingestion_jobs`

Tracks the overall ingestion and settlement process for a given day.

| Column | Type | Description |
|--------|------|-------------|
| `id` | ULID | Primary key |
| `gateways_to_be_processed` | integer | Total number of gateways to fetch |
| `gateways_processed` | integer | Number successfully ingested |
| `gateways_to_settle` | integer | Total number of gateways to settle |
| `gateways_settled` | integer | Number successfully settled |
| `ingestion_status` | enum | Ingestion status (see below) |
| `settlement_status` | enum | Settlement status (see below) |
| `attempts` | integer | Number of job attempts |
| `job_date` | datetime | Date the job was created |
| `window_start` | datetime | Start of the fetch window (start of day) |
| `window_end` | datetime | End of the fetch window (end of day) |
| `last_attempted_at` | datetime | Last attempt timestamp |
| `completed_at` | datetime | Completion timestamp (null if in progress) |

### `daily_payliance_gateway_ingestion_jobs`

Tracks the fetch and settlement status for each individual gateway.

| Column | Type | Description |
|--------|------|-------------|
| `id` | ULID | Primary key |
| `daily_payliance_ingestion_job_id` | ULID | Parent ingestion job |
| `gateway_id` | ULID | The gateway being processed |
| `ingestion_status` | enum | Ingestion status |
| `settlement_status` | enum | Settlement status |
| `attempts` | integer | Number of fetch attempts |
| `job_date` | datetime | Date the job was created |
| `window_start` | datetime | Start of the fetch window (start of day) |
| `window_end` | datetime | End of the fetch window (end of day) |
| `last_attempted_at` | datetime | Last attempt timestamp |
| `completed_at` | datetime | Completion timestamp |

### `daily_payliance_transaction_updates`

Stores the fetched transaction data from Payliance.

| Column | Type | Description |
|--------|------|-------------|
| `id` | ULID | Primary key |
| `daily_payliance_gateway_ingestion_job_id` | ULID | Parent gateway ingestion job |
| `gateway_id` | ULID | The source gateway |
| `transaction_id` | string | Payliance transaction ID |
| `raw_data` | JSON | Full transaction payload from API |

## Status Enums

### Ingestion Status

The `IngestionStatus` enum (`App\Enums\IngestionStatus`) defines the following states:

| Status | Value | Description |
|--------|-------|-------------|
| `Ingesting` | `ingesting` | Ingestion job is actively fetching |
| `Ingested` | `ingested` | Fetch complete, ready for settlement |
| `Failed` | `failed` | Fetch failed after all retry attempts |

### Settlement Status

The `SettlementStatus` enum (`App\Enums\SettlementStatus`) defines the following states:

| Status | Value | Description |
|--------|-------|-------------|
| `Settling` | `settling` | Settlement processing in progress |
| `Settled` | `settled` | Settlement processing complete |
| `Failed` | `failed` | Settlement processing failed |

## Settlement Processing Logic

The `ProcessDailyPaylianceGatewaySettlementJob` processes each transaction update and updates the transaction state accordingly:

### Settlement Updates (`source = 'settlement'`)

When Payliance reports a transaction has settled:
- Transaction state → `Settled`
- Settlement date stored from `settleDate` field

### Return Updates (`source = 'return'`)

Returns are processed based on the `tranStatus` field:

| tranStatus | Result | Description |
|------------|--------|-------------|
| `1` | **Chargeback** | Creates a new chargeback transaction with opposite type (Debit→Credit or Credit→Debit). Original transaction marked as `Chargeback`. |
| `2` | **Failed** | Transaction state → `Failed`. Return reason and addenda stored in message. |
| `3` | **NOC** | Notification of Change. Transaction stays `Pending` with NOC message. |

### Deduplication

Settlement processing uses a hash-based deduplication system to prevent duplicate transaction states when re-processing historical data:

- Hash generated from: `source + uniqueTranId + settleDate/dateReturned + tranStatus`
- If a transaction state with the same hash exists, the update is skipped
- This allows safe re-runs of settlement for the same date

## Retry Behaviour

Each gateway fetch job is configured with automatic retries:

- **Maximum attempts**: 3 (initial + 2 retries)
- **Backoff period**: 1 hour between attempts (configurable)
- **Behaviour on retry**: Uses `updateOrCreate` to prevent duplicate gateway job records

## Configuration

All Payliance settings are in `config/services.php` under the `payliance` key:

```php
'payliance' => [
    'retry_backoff' => env('PAYLIANCE_RETRY_BACKOFF', 3600),
    'schedule_time' => env('PAYLIANCE_SCHEDULE_TIME', '19:00'),
    'schedule_timezone' => env('PAYLIANCE_SCHEDULE_TIMEZONE', 'America/New_York'),
],
```

### Environment Variables

| Variable | Default | Description |
|----------|---------|-------------|
| `PAYLIANCE_RETRY_BACKOFF` | `3600` | Seconds between retry attempts |
| `PAYLIANCE_SCHEDULE_TIME` | `19:00` | Time to run the daily ingestion (24h format) |
| `PAYLIANCE_SCHEDULE_TIMEZONE` | `America/New_York` | Timezone for the schedule |

## Partial Failure Handling

The system is designed to handle partial failures gracefully:

1. **Individual gateway failures don't block others** - Each gateway fetch is independent
2. **Settlement job completes regardless** - The `EndDailyPaylianceIngestionJob` runs after all fetch jobs finish (success or failure)
3. **Failed gateways are logged** - A warning is logged when `gateways_processed < gateways_to_be_processed`
4. **Status tracking** - Failed gateway jobs have `ingestion_status = 'failed'`

### Identifying Failed Gateways

```php
// Find settlement jobs with failures
$jobsWithFailures = DailyPaylianceIngestionJob::query()
    ->whereColumn('gateways_processed', '<', 'gateways_to_be_processed')
    ->get();

// Find failed gateway jobs for a settlement
$failedGateways = $settlementJob->gatewayJobs()
    ->where('ingestion_status', IngestionStatus::Failed)
    ->get();
```

## Monitoring

### Log Messages

All logs include `ingestion_job_id` for correlation. Gateway-level logs also include `gateway_job_id`.

#### Ingestion Logs

| Level | Message | Context |
|-------|---------|---------|
| `INFO` | "Starting Daily Payliance Ingestion Job" | `ingestion_job_id`, `gateway_count` |
| `INFO` | "Daily Payliance Ingestion Job completed" | `ingestion_job_id`, `gateways_processed` |
| `WARNING` | "Daily Payliance Ingestion Job completed with failed gateways" | `ingestion_job_id` |
| `ERROR` | "Error fetching transaction updates" | `ingestion_job_id`, `gateway_job_id` |

#### Settlement Logs

| Level | Message | Context |
|-------|---------|---------|
| `INFO` | "Settlement processing started" | `ingestion_job_id`, `job_date`, `gateway_count` |
| `INFO` | "Gateway settlement processing completed" | `ingestion_job_id`, `gateway_job_id`, `settled`, `failed`, `chargebacks`, `nocs`, `skipped_*` |
| `INFO` | "Chargeback transaction created" | `ingestion_job_id`, `gateway_job_id`, `original_transaction_id`, `chargeback_transaction_id`, `amount`, `reason` |
| `INFO` | "Settlement processing completed" | `ingestion_job_id`, `gateways_to_settle`, `gateways_settled` |
| `WARNING` | "Settlement processing completed" | (when `gateways_settled < gateways_to_settle`) |
| `WARNING` | "Settlement update skipped: transaction not found" | `ingestion_job_id`, `gateway_job_id`, `transaction_id` |

#### Command Logs

| Level | Message | Context |
|-------|---------|---------|
| `INFO` | "Settlement command initiated for existing ingestion" | `ingestion_job_id`, `job_date` |
| `INFO` | "Settlement command initiated with fresh ingestion" | `date`, `gateway_count` |
| `WARNING` | "Settlement command failed: *" | Various error contexts |

### Database Queries

```php
// Today's job status
$today = DailyPaylianceIngestionJob::whereDate('job_date', today())->first();
echo "Ingestion: {$today->ingestion_status->value}, Settlement: {$today->settlement_status->value}";

// Check if any jobs are in progress
$inProgress = DailyPaylianceIngestionJob::where('ingestion_status', IngestionStatus::Ingesting)
    ->orWhere('settlement_status', SettlementStatus::Settling)
    ->exists();

// Recent ingestion failures
$ingestionFailures = DailyPaylianceGatewayIngestionJob::where('ingestion_status', IngestionStatus::Failed)
    ->where('last_attempted_at', '>=', now()->subDays(7))
    ->with('gateway')
    ->get();

// Recent settlement failures
$settlementFailures = DailyPaylianceGatewayIngestionJob::where('settlement_status', SettlementStatus::Failed)
    ->where('last_attempted_at', '>=', now()->subDays(7))
    ->with('gateway')
    ->get();
```

## Testing

The feature has comprehensive test coverage:

```bash
# Run all Payliance tests
php artisan test --filter=Payliance

# Ingestion integration tests
php artisan test tests/Integration/DailyPaylianceIngestionJobTest.php

# Settlement integration tests
php artisan test tests/Integration/DailyPaylianceSettlementJobTest.php

# Artisan command tests
php artisan test tests/Artisan/payliance/PaylianceIngestionTest.php
php artisan test tests/Artisan/payliance/PaylianceSettleTest.php
```

### Test Scenarios Covered

**Ingestion:**
- Successful ingestion for single and multiple gateways
- Partial failure (some gateways fail, others succeed)
- Temporary failure with successful retry
- Pagination handling for large result sets
- Empty gateway list handling
- Custom date parameter (various formats)
- Invalid/future date validation
- Chained settlement via `--settle` flag

**Settlement:**
- Settlement processing for valid ingestion jobs
- Failed returns (tranStatus 2)
- Chargebacks (tranStatus 1) with new transaction creation
- NOC handling (tranStatus 3)
- Unknown transaction handling (skipped gracefully)
- Duplicate update detection via hash
- Out-of-order event date handling
- Multiple gateways processing
- Settlement without `--ingestion` (full cycle)

## File Reference

| File | Purpose |
|------|---------|
| **Commands** | |
| `app/Console/Commands/PaylianceSettle.php` | Settlement command (recommended) |
| `app/Console/Commands/PaylianceIngest.php` | Ingestion-only command |
| **Ingestion Jobs** | |
| `app/Jobs/BeginDailyPaylianceIngestionJob.php` | Initiates ingestion process |
| `app/Jobs/FetchDailyPaylianceIngestionJob.php` | Fetches from single gateway |
| `app/Jobs/EndDailyPaylianceIngestionJob.php` | Completes ingestion, chains settlement |
| **Settlement Jobs** | |
| `app/Jobs/BeginDailyPaylianceSettlementJob.php` | Initiates settlement processing |
| `app/Jobs/ProcessDailyPaylianceGatewaySettlementJob.php` | Processes gateway updates |
| `app/Jobs/EndDailyPaylianceSettlementJob.php` | Completes settlement processing |
| **Models** | |
| `app/Models/DailyPaylianceIngestionJob.php` | Ingestion job model |
| `app/Models/DailyPaylianceGatewayIngestionJob.php` | Gateway job model |
| `app/Models/DailyPaylianceTransactionUpdate.php` | Transaction update model |
| **Enums** | |
| `app/Enums/IngestionStatus.php` | Ingestion status enum |
| `app/Enums/SettlementStatus.php` | Settlement status enum |
| **Config** | |
| `config/services.php` | Configuration (retry, schedule) |
| `routes/console.php` | Scheduler definition |
