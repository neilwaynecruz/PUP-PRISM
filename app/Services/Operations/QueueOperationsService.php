<?php

namespace App\Services\Operations;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class QueueOperationsService
{
    private ?bool $jobsTableExists = null;

    private ?bool $failedJobsTableExists = null;

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $connection = (string) config('queue.default');
        $retryAfter = $this->retryAfterSeconds($connection);
        $jobStats = $this->jobAggregates($retryAfter);

        return [
            'connection' => $connection,
            'pending_jobs_count' => $jobStats['pending_jobs_count'],
            'pending_by_queue' => $this->pendingJobsByQueue(),
            'reserved_jobs_count' => $jobStats['reserved_jobs_count'],
            'possibly_stuck_jobs_count' => $jobStats['possibly_stuck_jobs_count'],
            'failed_jobs_count' => $this->failedJobsCount(),
            'oldest_pending_job_age_seconds' => $jobStats['oldest_pending_job_age_seconds'],
            'recent_failed_jobs' => $this->recentFailedJobs(),
            'recommended_worker_command' => 'php artisan queue:work --queue=security,mail,reports,default,notifications,broadcast --sleep=3 --tries=3 --max-time=3600',
        ];
    }

    /**
     * @return array{
     *     pending_jobs_count: int,
     *     reserved_jobs_count: int,
     *     possibly_stuck_jobs_count: int,
     *     oldest_pending_job_age_seconds: int|null
     * }
     */
    private function jobAggregates(int $retryAfter): array
    {
        if (! $this->hasJobsTable()) {
            return [
                'pending_jobs_count' => 0,
                'reserved_jobs_count' => 0,
                'possibly_stuck_jobs_count' => 0,
                'oldest_pending_job_age_seconds' => null,
            ];
        }

        $stuckBefore = CarbonImmutable::now()->subSeconds($retryAfter)->getTimestamp();
        $row = DB::table('jobs')
            ->selectRaw('COUNT(*) as pending_count')
            ->selectRaw('SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END) as reserved_count')
            ->selectRaw('SUM(CASE WHEN reserved_at IS NOT NULL AND reserved_at < ? THEN 1 ELSE 0 END) as stuck_count', [$stuckBefore])
            ->selectRaw('MIN(created_at) as oldest_created_at')
            ->first();

        $oldest = $row->oldest_created_at ?? null;
        $oldestAge = null;

        if (is_numeric($oldest)) {
            $oldestAge = max(0, CarbonImmutable::now()->getTimestamp() - (int) $oldest);
        } elseif (is_string($oldest) && $oldest !== '') {
            $oldestAge = max(0, (int) CarbonImmutable::parse($oldest)->diffInSeconds(CarbonImmutable::now(), false));
        }

        return [
            'pending_jobs_count' => (int) ($row->pending_count ?? 0),
            'reserved_jobs_count' => (int) ($row->reserved_count ?? 0),
            'possibly_stuck_jobs_count' => (int) ($row->stuck_count ?? 0),
            'oldest_pending_job_age_seconds' => $oldestAge,
        ];
    }

    public function pendingJobsCount(): int
    {
        if (! $this->hasJobsTable()) {
            return 0;
        }

        return (int) DB::table('jobs')->count();
    }

    /**
     * @return array<string, int>
     */
    public function pendingJobsByQueue(): array
    {
        if (! $this->hasJobsTable()) {
            return [];
        }

        return DB::table('jobs')
            ->select('queue', DB::raw('count(*) as total'))
            ->groupBy('queue')
            ->orderBy('queue')
            ->pluck('total', 'queue')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    public function reservedJobsCount(): int
    {
        if (! $this->hasJobsTable()) {
            return 0;
        }

        return (int) DB::table('jobs')->whereNotNull('reserved_at')->count();
    }

    public function possiblyStuckJobsCount(int $retryAfter): int
    {
        if (! $this->hasJobsTable()) {
            return 0;
        }

        $stuckBefore = CarbonImmutable::now()->subSeconds($retryAfter)->getTimestamp();

        return (int) DB::table('jobs')
            ->whereNotNull('reserved_at')
            ->where('reserved_at', '<', $stuckBefore)
            ->count();
    }

    public function failedJobsCount(): int
    {
        if (! $this->hasFailedJobsTable()) {
            return 0;
        }

        return (int) DB::table('failed_jobs')->count();
    }

    public function oldestPendingJobAgeSeconds(): ?int
    {
        if (! $this->hasJobsTable()) {
            return null;
        }

        $createdAt = DB::table('jobs')->min('created_at');

        if (! is_string($createdAt) || $createdAt === '') {
            return null;
        }

        return max(0, (int) CarbonImmutable::parse($createdAt)->diffInSeconds(CarbonImmutable::now(), false));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentFailedJobs(int $limit = 5): array
    {
        if (! $this->hasFailedJobsTable()) {
            return [];
        }

        return DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->limit($limit)
            ->get(['uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(function (object $job): array {
                return [
                    'uuid' => (string) $job->uuid,
                    'connection' => (string) $job->connection,
                    'queue' => (string) $job->queue,
                    'job_name' => $this->jobDisplayName((string) $job->payload),
                    'exception_class' => $this->exceptionClass((string) $job->exception),
                    'failed_at' => (string) $job->failed_at,
                ];
            })
            ->all();
    }

    private function jobDisplayName(string $payload): ?string
    {
        $decoded = json_decode($payload, true);

        if (! is_array($decoded) || ! is_string($decoded['displayName'] ?? null)) {
            return null;
        }

        return class_basename($decoded['displayName']);
    }

    /**
     * Only the exception class is exposed; messages can contain record data or connection details.
     */
    private function exceptionClass(string $exception): ?string
    {
        $firstLine = trim(strtok($exception, "\n") ?: '');

        if ($firstLine === '' || preg_match('/^([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)(?::|\s|$)/', $firstLine, $matches) !== 1) {
            return null;
        }

        return class_basename($matches[1]);
    }

    private function hasJobsTable(): bool
    {
        return $this->jobsTableExists ??= Schema::hasTable('jobs');
    }

    private function hasFailedJobsTable(): bool
    {
        return $this->failedJobsTableExists ??= Schema::hasTable('failed_jobs');
    }

    private function retryAfterSeconds(string $connection): int
    {
        $connections = config('queue.connections', []);

        if (! is_array($connections)) {
            return 90;
        }

        $connectionConfig = $connections[$connection] ?? [];

        if (! is_array($connectionConfig)) {
            return 90;
        }

        return max(1, (int) ($connectionConfig['retry_after'] ?? 90));
    }
}
