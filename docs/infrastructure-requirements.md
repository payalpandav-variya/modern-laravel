# Infrastructure Requirements

This document outlines the infrastructure requirements for deploying and running the APGM Laravel API.

## Runtime Requirements

| Component | Requirement | Notes |
|-----------|-------------|-------|
| PHP | 8.2+ | With extensions: pdo_pgsql, redis, mbstring, openssl |
| Web Server | Apache or Nginx | Document root: `public/` |
| Process Manager | Supervisor, systemd, or equivalent | For queue workers |

## Services

### Database

| Requirement | Details |
|-------------|---------|
| Engine | PostgreSQL 14+ |
| Connection | SSL recommended for production |
| Migrations | Run `php artisan migrate --force` on deploy |

### Cache & Queue

| Requirement | Details |
|-------------|---------|
| Engine | Redis 6+ |
| Purpose | Queue processing, caching, session storage |
| Persistence | Not required (queues are transactional) |

### Task Scheduler

A cron-like scheduler is required to invoke Laravel's scheduler:

```
* * * * * cd /path-to-app && php artisan schedule:run >> /dev/null 2>&1
```

Or use platform-specific scheduler (Heroku Scheduler, AWS EventBridge, etc.)

## Process Types

### Web Server

Serves HTTP requests via Apache/Nginx.

### Queue Worker

Processes background jobs from Redis queue.

```bash
php artisan queue:work redis --sleep=3 --tries=1
```

| Option | Value | Description |
|--------|-------|-------------|
| `--sleep` | 3 | Seconds to wait when queue is empty |
| `--tries` | 1 | Job attempts before failure (retries handled in-app) |
| `--max-time` | 3600 | Optional: restart worker hourly to free memory |

**Requirements:**
- At least 1 worker process running continuously
- Process supervisor to restart on failure
- Scale workers based on queue depth

## Environment Variables

### Required

| Variable | Description | Example |
|----------|-------------|---------|
| `APP_KEY` | Laravel encryption key | `base64:xxxxxxxxxxxxxxxx` |
| `APP_ENV` | Environment name | `production`, `staging` |
| `APP_DEBUG` | Debug mode (disable in production) | `false` |
| `APP_URL` | Application base URL | `https://api.example.com` |

### Database

| Variable | Description | Example |
|----------|-------------|---------|
| `DB_CONNECTION` | Database driver | `pgsql` |
| `DB_HOST` | Database host | `localhost` |
| `DB_PORT` | Database port | `5432` |
| `DB_DATABASE` | Database name | `apgm` |
| `DB_USERNAME` | Database user | `apgm_user` |
| `DB_PASSWORD` | Database password | `secret` |

Or use a connection URL:
| Variable | Description |
|----------|-------------|
| `DATABASE_URL` | Full connection string (takes precedence) |

### Redis

| Variable | Description | Example |
|----------|-------------|---------|
| `REDIS_HOST` | Redis host | `localhost` |
| `REDIS_PORT` | Redis port | `6379` |
| `REDIS_PASSWORD` | Redis password (if required) | `secret` |

Or use a connection URL:
| Variable | Description |
|----------|-------------|
| `REDIS_URL` | Full connection string (takes precedence) |

### Application Services

| Variable | Description | Default |
|----------|-------------|---------|
| `QUEUE_CONNECTION` | Queue driver | `redis` |
| `CACHE_STORE` | Cache driver | `redis` |
| `SESSION_DRIVER` | Session driver | `redis` |
| `LOG_CHANNEL` | Log destination | `stderr` or `stack` |

### Payliance Integration

| Variable | Description | Required |
|----------|-------------|----------|
| `PAYLIANCE_PRODUCTION_API_URL` | Production API endpoint | Yes |
| `PAYLIANCE_STAGING_API_URL` | Staging/sandbox API endpoint | Yes |
| `PAYLIANCE_SCHEDULE_TIME` | Daily settlement time (HH:MM) | No (default: `19:00`) |
| `PAYLIANCE_SCHEDULE_TIMEZONE` | Timezone for schedule | No (default: `America/New_York`) |
| `PAYLIANCE_RETRY_BACKOFF` | Seconds between retry attempts | No (default: `3600`) |

**API Endpoints:**
- Production: `https://api.payliance.com`
- Staging: `https://staging.api.payliance.com`

## Scheduled Tasks

| Schedule | Command | Description |
|----------|---------|-------------|
| Daily at `PAYLIANCE_SCHEDULE_TIME` | `payliance:settle` | Ingest and settle Payliance transactions |

The scheduler runs via `php artisan schedule:run` which should be invoked every minute (or every 10 minutes minimum).

## Network Requirements

### Outbound Connections

| Destination | Port | Protocol | Purpose |
|-------------|------|----------|---------|
| `api.payliance.com` | 443 | HTTPS | Production payment processing |
| `staging.api.payliance.com` | 443 | HTTPS | Sandbox payment processing |
| PostgreSQL host | 5432 | TCP | Database |
| Redis host | 6379 | TCP | Queue/Cache |

### Inbound Connections

| Port | Protocol | Purpose |
|------|----------|---------|
| 80/443 | HTTP/HTTPS | API requests |

## Deployment

### Release Process

On each deployment, run:

```bash
php artisan migrate --force
```

### Health Check

The application exposes a health endpoint:

```
GET /api/v1/health
```

Returns `200 OK` with JSON body `{"status": "healthy"}` when the application is operational.

## Scaling Guidelines

### Web Servers
- Stateless design allows horizontal scaling
- Scale based on request throughput and response times

### Queue Workers
- Scale based on queue depth and job processing time
- Monitor failed jobs table
- Each worker handles one job at a time

### Database
- Monitor connection pool utilization
- Scale vertically or use read replicas as needed

## Security Considerations

- Store all secrets in environment variables
- Enable HTTPS/TLS for all connections
- Database connections should use SSL in production
- API authentication via Bearer tokens (Laravel Sanctum)
- Application returns JSON-only responses (no HTML/redirects)
