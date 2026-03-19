# Operations Runbook

This document provides operational procedures for managing the APGM Laravel API.

## Quick Reference

| Task | Command |
|------|---------|
| Health check | `GET /api/v1/health` |
| Run migrations | `php artisan migrate --force` |
| Process queue | `php artisan queue:work redis --sleep=3 --tries=1` |
| Run scheduler | `php artisan schedule:run` |
| Clear cache | `php artisan cache:clear` |
| Manual ingestion | `php artisan payliance:ingest` |
| Manual settlement | `php artisan payliance:settle` |

## Deployment

### Standard Deployment

1. **Pre-deployment checks:**
   - Ensure all tests pass in CI
   - Review database migration changes

2. **Deploy:**
   - Push to the deployment branch/environment
   - Migrations run automatically via release phase

3. **Post-deployment verification:**
   ```bash
   # Check health endpoint
   curl https://your-app.com/api/v1/health

   # Verify logs for errors
   # (platform-specific log access)
   ```

### Rollback

If issues are detected after deployment:

1. **Immediate rollback:**
   - Roll back to previous release via platform UI/CLI

2. **Database rollback (if needed):**
   ```bash
   php artisan migrate:rollback --step=1
   ```

   **Warning:** Only rollback migrations if the previous code version is compatible.

## Queue Management

### Monitoring Queue Health

Check for pending and failed jobs:

```bash
# View queue status
php artisan queue:monitor redis:default

# List failed jobs
php artisan queue:failed
```

### Processing Stuck Queues

If jobs are not processing:

1. **Verify worker is running:**
   - Check process status via platform dashboard
   - Review worker logs for errors

2. **Restart worker:**
   - Restart the worker dyno/process

3. **Process queue manually:**
   ```bash
   php artisan queue:work redis --once
   ```

### Handling Failed Jobs

```bash
# View failed jobs
php artisan queue:failed

# Retry a specific job
php artisan queue:retry <job-id>

# Retry all failed jobs
php artisan queue:retry all

# Delete a failed job
php artisan queue:forget <job-id>

# Clear all failed jobs
php artisan queue:flush
```

## Payliance Operations

### Daily Settlement Process

The `payliance:settle` command runs automatically at the scheduled time (default: 7:00 PM Eastern).

**What it does:**
1. Creates an ingestion job record
2. Fetches settlements and returns from Payliance API for each active gateway
3. Stores transaction updates
4. Processes updates to mark transactions as settled/failed/chargedback

### Manual Ingestion

To run ingestion manually (without settlement):

```bash
# Ingest today's data
php artisan payliance:ingest

# Ingest for a specific date
php artisan payliance:ingest --date=2024-01-15

# Ingest and immediately settle
php artisan payliance:ingest --settle
```

### Manual Settlement

To run settlement on an existing ingestion:

```bash
# Settle the most recent ingested job
php artisan payliance:settle

# Settle a specific ingestion job
php artisan payliance:settle <ingestion-job-id>
```

### Troubleshooting Payliance Issues

**Ingestion stuck in "Ingesting" state:**
- Check if `QUEUE_CONNECTION=redis` is set
- Verify worker processes are running
- Check for failed jobs in the queue

**API errors:**
- Verify `PAYLIANCE_PRODUCTION_API_URL` and `PAYLIANCE_STAGING_API_URL` are correct
- Check gateway credentials are valid
- Review logs for specific error messages

**Gateway showing as failed:**
- Check the `daily_payliance_gateway_ingestion_jobs` table for error details
- The job will be retried on the next scheduled run

## Cache Management

### Clearing Cache

```bash
# Clear application cache
php artisan cache:clear

# Clear config cache
php artisan config:clear

# Clear route cache
php artisan route:clear

# Clear all caches
php artisan optimize:clear
```

### When to Clear Cache

- After environment variable changes
- After configuration file changes
- If experiencing stale data issues

## Database Operations

### Running Migrations

```bash
# Run pending migrations
php artisan migrate --force

# Check migration status
php artisan migrate:status

# Rollback last batch
php artisan migrate:rollback --step=1
```

### Database Queries

**Check ingestion job status:**
```sql
SELECT id, ingestion_status, settlement_status,
       gateways_to_be_processed, gateways_processed,
       created_at
FROM daily_payliance_ingestion_jobs
ORDER BY created_at DESC
LIMIT 10;
```

**Check gateway job status:**
```sql
SELECT id, gateway_id, ingestion_status, settlement_status,
       created_at, completed_at
FROM daily_payliance_gateway_ingestion_jobs
WHERE daily_payliance_ingestion_job_id = '<job-id>';
```

**Check transaction updates for a gateway job:**
```sql
SELECT source, transaction_id, created_at
FROM daily_payliance_transaction_updates
WHERE daily_payliance_gateway_ingestion_job_id = '<gateway-job-id>';
```

## Logging

### Log Locations

| Platform | Location |
|----------|----------|
| Heroku | `heroku logs --tail` |
| AWS | CloudWatch Logs |
| Local | `storage/logs/laravel.log` |

### Log Levels

Configure via `LOG_LEVEL` environment variable:
- `debug` - All messages (development)
- `info` - Informational messages
- `warning` - Warnings and above
- `error` - Errors only (production recommended minimum)

### Key Log Patterns to Monitor

```
# Payliance API errors
"PaylianceTransactionStatusException"

# Queue job failures
"Job failed"

# Database connection issues
"SQLSTATE"

# Authentication failures
"Unauthenticated"
```

## Incident Response

### Application Not Responding

1. Check health endpoint: `GET /api/v1/health`
2. Review application logs for errors
3. Check database connectivity
4. Check Redis connectivity
5. Verify web dyno/process is running

### High Error Rate

1. Check logs for common error patterns
2. Review recent deployments
3. Check external service status (Payliance)
4. Verify environment variables are correct

### Queue Backup

1. Check worker process status
2. Review failed jobs: `php artisan queue:failed`
3. Scale up workers if needed
4. Check Redis memory usage

### Payliance Settlement Not Running

1. Verify scheduler is configured and running
2. Check `PAYLIANCE_SCHEDULE_TIME` and `PAYLIANCE_SCHEDULE_TIMEZONE`
3. Run manually: `php artisan payliance:settle`
4. Check logs for errors

## Maintenance Tasks

### Regular Maintenance

| Task | Frequency | Command |
|------|-----------|---------|
| Clear failed jobs | Weekly | `php artisan queue:flush` (after review) |
| Review logs | Daily | Check for recurring errors |
| Monitor queue depth | Continuous | Platform metrics |

### Before Maintenance Windows

1. Allow current queue jobs to complete
2. Disable scheduler temporarily if needed
3. Notify stakeholders of downtime

### After Maintenance

1. Verify health endpoint responds
2. Re-enable scheduler
3. Verify queue processing resumes
4. Check for any missed scheduled tasks
