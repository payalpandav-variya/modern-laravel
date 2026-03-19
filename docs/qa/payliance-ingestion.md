# QA Guide: Payliance Settlement

This guide covers how to test the Payliance daily settlement feature in the UAT environment.

## Overview

The settlement system fetches daily transaction updates from Payliance and processes them to update transaction states. It runs automatically at **7pm Eastern Time** daily, but can also be triggered manually.

**What gets fetched and processed:**
- Settled transactions → Transaction state updated to `Settled`
- Returned transactions → Transaction state updated to `Failed`, `Chargeback`, or NOC message
- Chargebacks → New chargeback transaction created automatically

## Prerequisites

- VPN access to AWS environment
- Database access (direct connection or AWS RDS console)
- Payliance sandbox UI access (for running reports and verification)

## Test Environments

| Environment | Payliance API | Description |
|-------------|---------------|-------------|
| UAT (AWS)   | Sandbox       | Testing environment |

## Running Settlement

### Scheduled Run

Settlement runs automatically at **7pm ET** daily. No action required.

To verify the schedule is configured:
```bash
php artisan schedule:list
```

### Ad-hoc / Manual Run

SSH into the AWS environment and run:

```bash
# Run full ingestion + settlement for today (recommended)
php artisan payliance:settle

# Run for a specific date (backfilling)
php artisan payliance:settle --date=2024-03-15
php artisan payliance:settle --date="March 15, 2024"

# Process settlement for an existing ingestion job
php artisan payliance:settle --ingestion=<ingestion_job_id>
```

**Note:** The command dispatches jobs to the queue and returns immediately. Jobs are processed asynchronously by the queue worker.

## Verifying Results

### 1. Check the Database

#### Ingestion Jobs Table
```sql
-- View recent jobs with both ingestion and settlement status
SELECT id, job_date,
       gateways_to_be_processed, gateways_processed,
       gateways_to_settle, gateways_settled,
       ingestion_status, settlement_status,
       completed_at
FROM daily_payliance_ingestion_jobs
ORDER BY created_at DESC
LIMIT 10;
```

**Expected status values:**

| `ingestion_status` | Meaning |
|--------|---------|
| `ingesting` | Fetching data from Payliance |
| `ingested` | Fetch complete, ready for settlement |
| `failed` | Fetch failed after all retry attempts |

| `settlement_status` | Meaning |
|--------|---------|
| `settling` | Processing transaction updates |
| `settled` | Settlement processing complete |
| `failed` | Settlement processing failed |

#### Gateway Jobs Table
```sql
-- View gateway-level status for a job
SELECT gj.id, g.name as gateway_name,
       gj.ingestion_status, gj.settlement_status,
       gj.attempts, gj.completed_at
FROM daily_payliance_gateway_ingestion_jobs gj
JOIN gateways g ON g.id = gj.gateway_id
WHERE gj.daily_payliance_ingestion_job_id = '<ingestion_job_id>'
ORDER BY gj.created_at;
```

#### Transaction Updates Table
```sql
-- View fetched transactions for a gateway job
SELECT id, transaction_id, created_at
FROM daily_payliance_transaction_updates
WHERE daily_payliance_gateway_ingestion_job_id = '<gateway_job_id>'
ORDER BY created_at DESC
LIMIT 20;

-- Count transactions per gateway job
SELECT daily_payliance_gateway_ingestion_job_id, COUNT(*) as transaction_count
FROM daily_payliance_transaction_updates
GROUP BY daily_payliance_gateway_ingestion_job_id;
```

### 2. Cross-reference with Payliance UI

1. Log into the Payliance sandbox portal
2. Run a report for the same date range as the ingestion
3. Compare transaction counts and IDs with what's stored in `daily_payliance_transaction_updates`

## Test Scenarios

### Scenario 1: Happy Path - Full Settlement Cycle

**Steps:**
1. Ensure test transactions exist in Payliance for today
2. SSH into AWS environment
3. Run: `php artisan payliance:settle`
4. Wait for queue to process (check logs or wait ~1-2 minutes)
5. Verify in database:
   - Job created with `ingestion_status = 'ingested'` AND `settlement_status = 'settled'`
   - Gateway jobs created for each active/sandbox gateway
   - Transaction states updated appropriately

**Expected Result:** All gateways ingested and settled successfully.

### Scenario 2: Backfill Historical Data

**Steps:**
1. Choose a past date with known transactions in Payliance
2. Run: `php artisan payliance:settle --date=YYYY-MM-DD`
3. Verify the `job_date` matches the specified date
4. Verify transaction states were updated

**Expected Result:** Historical data fetched and processed correctly.

### Scenario 3: Invalid Date Handling

**Steps:**
1. Run: `php artisan payliance:settle --date=not-a-date`

**Expected Result:** Error message: "Invalid date format"

**Steps:**
1. Run: `php artisan payliance:settle --date=2099-01-01` (future date)

**Expected Result:** Error message: "Cannot fetch settlement data for a future date"

### Scenario 4: Partial Gateway Failure

**Steps:**
1. If possible, configure one gateway with invalid credentials in UAT
2. Run settlement
3. Verify:
   - Other gateways still process successfully
   - Failed gateway shows `ingestion_status = 'failed'` after 3 attempts
   - Job completes with `gateways_processed < gateways_to_be_processed`

**Expected Result:** Individual gateway failures don't block others.

### Scenario 5: Scheduled Run Verification

**Steps:**
1. Note the current time in ET
2. Wait for 7pm ET (or check logs from previous day's run)
3. Verify a job was created with both statuses = 'settled'/'ingested'

**Expected Result:** Automated job runs at scheduled time.

### Scenario 6: Transaction State Updates

**Steps:**
1. Create a test transaction in the system
2. Wait for it to settle in Payliance (or use test account)
3. Run: `php artisan payliance:settle`
4. Query the transaction and verify:
   - `transaction_state.state` = 'settled'
   - `transaction_state.date` = settlement date from Payliance

**Expected Result:** Transaction state updated with settlement info.

### Scenario 7: Chargeback Processing

**Steps:**
1. Create a test debit transaction that will be returned as chargeback
2. Run settlement after the return is reported
3. Verify:
   - Original transaction state = 'chargeback'
   - New credit transaction created with `original_transaction_id` set
   - Original transaction has `chargeback_transaction_id` set

**Expected Result:** Chargeback creates new transaction and links to original.

## Test Accounts

### Validation Test Accounts

These accounts return specific validation responses when creating transactions:

| Account Number | Expected Result |
|----------------|-----------------|
| 100000000 | Approved (Validated) |
| 111111112 | 125 - Account invalid |
| 111111113 | 127 - Transaction not allowed on account |
| 111111114 | 126 - Account blocked |
| 111111115 | 124 - Account closed |
| 111111117 | 129 - Amount not approved |
| 111111120 | 137 - Network error, contact support |
| 111111121 | 128 - Deceased customer |

### Settlement Test Accounts

<!-- TODO: Add accounts that trigger settlement states -->
| Account Number | Expected Result |
|----------------|-----------------|
| TBD | Settles successfully |
| TBD | Settles with delay |

### Return Test Accounts

<!-- TODO: Add accounts that trigger return states -->
| Account Number | Expected Result |
|----------------|-----------------|
| TBD | Returns - Insufficient funds |
| TBD | Returns - Account closed |

**Note:** Contact Payliance to confirm sandbox settlement/return test accounts and timing.

## Troubleshooting

### Jobs Not Processing

**Symptom:** Job stuck in `ingesting` or `settling` status

**Check:**
1. Is the queue worker running?
   ```bash
   # Check Procfile or process list for queue worker
   ps aux | grep queue:work
   ```
2. Check failed jobs table:
   ```sql
   SELECT * FROM failed_jobs ORDER BY failed_at DESC LIMIT 10;
   ```

### No Transactions Fetched

**Symptom:** Gateway job succeeds but no transaction updates

**Check:**
1. Were there actually transactions in Payliance for that date?
2. Check the `window_start` and `window_end` match the expected date range
3. Run a report in Payliance UI for the same date to verify

### Gateway Keeps Failing

**Symptom:** Gateway job shows multiple attempts, ends in `failed`

**Check:**
1. Gateway credentials are valid
2. Payliance sandbox API is accessible
3. Check application logs for specific error messages

## Configuration Reference

| Environment Variable | Default | Description |
|---------------------|---------|-------------|
| `PAYLIANCE_RETRY_BACKOFF` | 3600 | Seconds between retry attempts |
| `PAYLIANCE_SCHEDULE_TIME` | 19:00 | Daily run time (24h format) |
| `PAYLIANCE_SCHEDULE_TIMEZONE` | America/New_York | Timezone for schedule |

## Related Documentation

- [Technical Documentation](../payliance-settlement.md) - Architecture and implementation details
