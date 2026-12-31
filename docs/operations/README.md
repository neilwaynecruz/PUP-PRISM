# Operations Runbooks

Operations and deployment documentation for PRISM. These guides cover local single-laptop setup, production deployment, backups and recovery, queues, Redis migration, and logging—without storing real credentials.

| Document | Purpose |
| -------- | ------- |
| [WINDOWS_LOCAL_INSTALLATION.md](./WINDOWS_LOCAL_INSTALLATION.md) | Single-laptop Windows setup for professors, startup scripts, and controlled updates |
| [PRODUCTION_DEPLOYMENT_RUNBOOK.md](./PRODUCTION_DEPLOYMENT_RUNBOOK.md) | Environment setup, release steps, worker/Reverb supervision, verification, and rollback |
| [BACKUP_DISASTER_RECOVERY_RUNBOOK.md](./BACKUP_DISASTER_RECOVERY_RUNBOOK.md) | PostgreSQL backup/restore procedures and disaster-recovery drills |
| [QUEUE_OPERATIONS.md](./QUEUE_OPERATIONS.md) | Queue layout (`security`, `mail`, `reports`, `default`, `notifications`, `broadcast`), monitoring, and failed-job recovery |
| [REDIS_PRODUCTION_MIGRATION.md](./REDIS_PRODUCTION_MIGRATION.md) | Moving cache, sessions, and queues from PostgreSQL to Redis |
| [PRODUCTION_LOGGING.md](./PRODUCTION_LOGGING.md) | Log rotation, centralization, and incident troubleshooting |

## Scheduled maintenance

The Laravel scheduler (`routes/console.php`) registers:

| Command | Schedule | Purpose |
| ------- | -------- | ------- |
| `app:generate-demand-forecasts` | Daily 01:30 | Refresh demand forecasting snapshots |
| `app:inventory-generate-alerts` | Daily 02:00 | Detect low-stock and expiring-lot conditions |
| `app:send-notification-digests` | Daily 08:00 | Send daily notification email digests |
| `trash:cleanup` | Daily 00:00 *(opt-in)* | Permanently delete soft-deleted records after 30 days (requires `RETENTION_SCHEDULING_ENABLED=true`) |
| `app:prune-operational-data` | Weekly Sun 03:30 *(opt-in)* | Prune aged audit logs, forecast snapshots, notifications, and failed jobs (requires `RETENTION_SCHEDULING_ENABLED=true`) |

Retention defaults live in `config/retention.php` and can be overridden via `.env`.

## Health monitoring

- **Operations Health UI:** `/admin/operations/health` (Admin role) — visual dashboard for queue depth, stuck/failed jobs, and scheduler heartbeats.
- **Health JSON API:** `GET /admin/health` (Admin role) — machine-readable queue and scheduler metadata, including `queue_operations`. See [QUEUE_OPERATIONS.md](./QUEUE_OPERATIONS.md).
