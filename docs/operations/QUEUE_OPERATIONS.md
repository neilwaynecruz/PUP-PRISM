# Queue Operations

> **Companion docs:** [Production deployment](./PRODUCTION_DEPLOYMENT_RUNBOOK.md), [Windows installation](./WINDOWS_LOCAL_INSTALLATION.md), [Project README](../../README.md)

PRISM uses Laravel's queue system for notifications, broadcasts, and other async work. Production requires a **persistent worker**; the database driver is the default (`QUEUE_CONNECTION=database`).

---

## 1. Queue topology

| Queue           | Used by                                                                 | Notes                                                                 |
| --------------- | ----------------------------------------------------------------------- | --------------------------------------------------------------------- |
| `security`      | Password resets, email verification, and security-critical notices      | Highest priority                                                      |
| `mail`          | Transactional emails (handover approvals, receipts, purchase orders)    | Processed ahead of general background work                            |
| `reports`       | Large PDF report exports (`GeneratePdfReportJob`, > 5,000 rows default) | Threshold controlled by `REPORT_MAX_PDF_ROWS` in `config/reports.php` |
| `default`       | General queued work                                                     | Standard Laravel fallback queue                                       |
| `notifications` | Workflow `*Notification` classes implementing `ShouldQueue`             | Mail, in-app database, and broadcast delivery                         |
| `broadcast`     | Laravel broadcast jobs                                                  | Real-time Laravel Reverb updates                                      |

**Recommended production worker command:**

```bash
php artisan queue:work --queue=security,mail,reports,default,notifications,broadcast --sleep=3 --tries=3 --timeout=180 --max-time=3600
```

Local development (`composer run dev` and `composer run share`) uses `queue:listen --queue=security,mail,reports,default,notifications,broadcast --tries=3 --timeout=180 --memory=512` so each job starts with fresh memory and code on Windows without needing PCNTL. The packaged Windows launcher also uses its own supervised `queue:listen` process. In production on Linux, run `queue:work` under Supervisor, systemd, Forge, or Laravel Cloud.

---

## 2. Required database tables

Ensure migrations have created:

- `jobs` — pending queue payloads
- `failed_jobs` — failed job audit (`QUEUE_FAILED_DRIVER=database-uuids`)

If missing:

```bash
php artisan make:queue-failed-table --no-interaction
php artisan migrate --force
```

---

## 3. Admin health monitoring

`GET /admin/health` (Admin role) exposes:

| Field                                             | Meaning                                      |
| ------------------------------------------------- | -------------------------------------------- |
| `queue_connection`                                | Active driver (`database`, `redis`, etc.)    |
| `failed_jobs_count`                               | Total rows in `failed_jobs`                  |
| `queue_operations.pending_jobs_count`             | Jobs waiting in `jobs`                       |
| `queue_operations.pending_by_queue`               | Breakdown by queue name                      |
| `queue_operations.reserved_jobs_count`            | Jobs currently claimed by a worker           |
| `queue_operations.possibly_stuck_jobs_count`      | Reserved longer than `retry_after`           |
| `queue_operations.oldest_pending_job_age_seconds` | Age of oldest pending job                    |
| `queue_operations.recent_failed_jobs`             | Last five failures (uuid, queue, failed_at)  |
| `queue_operations.recommended_worker_command`     | Copy-paste worker invocation                 |
| `scheduler_last_runs`                             | Last successful scheduler command timestamps |

**Alerting suggestions:**

- `possibly_stuck_jobs_count > 0` for > 15 minutes
- `failed_jobs_count` increasing over 24 hours
- `oldest_pending_job_age_seconds > 300` during business hours
- Scheduler heartbeat `null` for any tracked command after expected run time

---

## 4. Operational workflows

### 4.1 Deployments

After each deploy:

```bash
php artisan queue:restart
```

Workers finish the current job, then exit and respawn with new code.

### 4.2 Inspect failed jobs

```bash
php artisan queue:failed
php artisan queue:failed --queue=notifications
```

### 4.3 Retry failed jobs

```bash
# Single job
php artisan queue:retry <uuid>

# All failed jobs (use cautiously — ensure idempotency)
php artisan queue:retry all
```

### 4.4 Flush failed jobs

```bash
php artisan queue:flush
```

Only after root cause is fixed and retries are not needed.

### 4.5 Clear stuck reserved jobs

If a worker crashed mid-job, reserved rows may block retries until `retry_after` expires. Investigate before manual deletion:

```sql
-- Example: inspect stuck jobs (PostgreSQL)
SELECT id, queue, reserved_at, attempts, created_at
FROM jobs
WHERE reserved_at IS NOT NULL
ORDER BY reserved_at ASC
LIMIT 20;
```

Prefer `php artisan queue:restart` and waiting for `retry_after`. Delete rows only when certain the worker is dead.

### 4.6 Dry-run operational data pruning

Failed jobs older than `RETENTION_FAILED_JOBS_DAYS` (default 30) are pruned weekly:

```bash
php artisan app:prune-operational-data --only=failed_jobs --dry-run
```

---

## 5. Background jobs and notifications

- **Queued notifications (`app/Notifications/`):** Workflow notifications implement `ShouldQueue` and route through `security`, `mail`, or `notifications` with bounded retries and reliable mail delivery tracking.
- **Queued large PDF reports (`app/Jobs/GeneratePdfReportJob.php`):** Ordinary PDF reports (up to `REPORT_MAX_PDF_ROWS`, default `5000` rows) render directly as lightweight vector PDFs during the HTTP download. Exports exceeding that limit are offloaded to the `reports` queue and notify the requester with a download link when ready (stored for `REPORT_QUEUED_PDF_TTL_HOURS`, default `24` hours).

**Idempotency:** Retries may duplicate emails if a job fails after send but before acknowledgment. Monitor `failed_jobs` and prefer safe, repeatable notification content.

---

## 6. Supervisor example

```ini
[program:pup-prism-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/prism/artisan queue:work --queue=security,mail,reports,default,notifications,broadcast --sleep=3 --tries=3 --timeout=180 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/prism/storage/logs/queue-worker.log
stopwaitsecs=3600
```

Scale `numprocs` with load. Database-backed queues add DB write pressure — see [REDIS_PRODUCTION_MIGRATION.md](./REDIS_PRODUCTION_MIGRATION.md) when pending job latency grows.

---

## 7. Troubleshooting

| Symptom                   | Check                                                                     |
| ------------------------- | ------------------------------------------------------------------------- |
| Emails never arrive       | Worker running on `security,mail,notifications`? `failed_jobs`? Mail config? |
| Large PDFs never arrive   | Worker running on `reports` queue? Sufficient PHP memory (`--memory=512`)? |
| Real-time updates missing | `broadcast` queue worker; Reverb process; `BROADCAST_CONNECTION`          |
| Jobs retry forever        | Exception in logs; fix code; `queue:retry` after deploy                   |
| Health shows stuck jobs   | Restart workers; verify `DB_QUEUE_RETRY_AFTER` exceeds worker `--timeout` |

---

_Last updated: 2026-12-31_
