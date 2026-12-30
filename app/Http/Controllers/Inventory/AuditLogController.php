<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\AuditLogIndexRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLog\AuditLogPresenter;
use App\Services\AuditLogService;
use App\Support\ExportFilename;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function __construct(
        private readonly AuditLogPresenter $presenter,
    ) {}

    public function index(AuditLogIndexRequest $request): Response
    {
        $filters = $request->filters();

        /** @var LengthAwarePaginator<int, AuditLog> $paginator */
        $paginator = $this->filteredQuery($filters)
            ->with('user:id,name,email')
            ->paginate(50)
            ->withQueryString();

        $logs = $paginator->through(fn (AuditLog $log): array => $this->presenter->present($log));

        return Inertia::render('inventory/AuditLog', [
            'logs' => $logs,
            'filters' => $filters,
            'filterOptions' => fn (): array => Cache::remember('audit_logs.filter_options', 60, static function (): array {
                $actions = AuditLog::query()
                    ->distinct()
                    ->pluck('action')
                    ->map(fn (string $action): array => [
                        'value' => $action,
                        'label' => AuditLogPresenter::actionLabel($action),
                    ])
                    ->sortBy('label')
                    ->values();

                $modelTypes = AuditLog::query()
                    ->distinct()
                    ->pluck('model_type')
                    ->map(fn (string $modelType): array => [
                        'value' => $modelType,
                        'label' => AuditLogPresenter::modelLabel($modelType),
                    ])
                    ->sortBy('label')
                    ->values();

                $actors = User::query()
                    ->whereIn('id', AuditLog::query()->whereNotNull('user_id')->select('user_id'))
                    ->orderBy('name')
                    ->get(['id', 'name', 'email'])
                    ->map(fn ($user): array => [
                        'id' => (int) $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ])
                    ->values();

                return [
                    'actions' => $actions,
                    'modelTypes' => $modelTypes,
                    'users' => $actors,
                ];
            }),
            'alerts' => fn (): array => $this->detectRiskAlerts(),
        ]);
    }

    /**
     * @param  array{search: string, action: string, model_type: string, user_id: int, date_from: string, date_to: string, sort: string}  $filters
     * @return Builder<AuditLog>
     */
    private function filteredQuery(array $filters): Builder
    {
        $direction = $filters['sort'] === 'oldest' ? 'asc' : 'desc';

        /** @var Builder<AuditLog> $query */
        $query = AuditLog::query();

        $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $search = $filters['search'];

                $query->where(function (Builder $nested) use ($search): void {
                    $nested->whereLike('description', "%{$search}%")
                        ->orWhereLike('action', "%{$search}%")
                        ->orWhereLike('ip_address', "%{$search}%")
                        ->orWhereHas('user', function (Builder $userQuery) use ($search): void {
                            $userQuery->whereLike('name', "%{$search}%")
                                ->orWhereLike('email', "%{$search}%");
                        });

                    if (ctype_digit($search)) {
                        $nested->orWhere('model_id', (int) $search);
                    }
                });
            })
            ->when($filters['action'] !== '', fn (Builder $query) => $query->where('action', $filters['action']))
            ->when($filters['model_type'] !== '', fn (Builder $query) => $query->where('model_type', $filters['model_type']))
            ->when($filters['user_id'] > 0, fn (Builder $query) => $query->where('user_id', $filters['user_id']))
            ->when($filters['date_from'] !== '', fn (Builder $query) => $query->where('created_at', '>=', CarbonImmutable::parse($filters['date_from'])->startOfDay()))
            ->when($filters['date_to'] !== '', fn (Builder $query) => $query->where('created_at', '<=', CarbonImmutable::parse($filters['date_to'])->endOfDay()))
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction);

        return $query;
    }

    /**
     * @return array<int, array{title: string, description: string, severity: string}>
     */
    private function detectRiskAlerts(): array
    {
        $alerts = [];
        $oneHourAgo = now()->subHour();

        // Mass deletion alert (5+ deletes in 1 hour)
        $massDeletions = AuditLog::query()
            ->where('action', 'delete')
            ->where('created_at', '>=', $oneHourAgo)
            ->whereNotNull('user_id')
            ->select('user_id')
            ->selectRaw('COUNT(*) as aggregate_count')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) >= ?', [5])
            ->first();

        if ($massDeletions) {
            $alerts[] = [
                'title' => 'Many deletions in a short time',
                'description' => 'One user deleted 5 or more records in the last hour.',
                'severity' => 'high',
            ];
        }

        // After-hours deletions (10pm - 6am)
        $afterHoursQuery = AuditLog::query()
            ->where('action', 'delete')
            ->where('created_at', '>=', now()->subDay());

        $hourExpr = match (DB::connection()->getDriverName()) {
            'pgsql' => 'EXTRACT(HOUR FROM created_at)',
            'sqlite' => "CAST(strftime('%H', created_at) AS INTEGER)",
            default => 'HOUR(created_at)',
        };

        $afterHours = $afterHoursQuery
            ->whereRaw("({$hourExpr} >= 22 OR {$hourExpr} < 6)")
            ->exists();

        if ($afterHours) {
            $alerts[] = [
                'title' => 'Deletions after hours',
                'description' => 'Records were deleted between 10 PM and 6 AM in the last 24 hours.',
                'severity' => 'medium',
            ];
        }

        // Delete-then-restore pattern (potential data integrity issue)
        $deleteRestorePairs = AuditLog::query()
            ->whereIn('action', ['delete', 'restore'])
            ->where('created_at', '>=', now()->subDay())
            ->whereNotNull('user_id')
            ->orderBy('created_at')
            ->get(['user_id', 'model_type', 'model_id', 'action', 'created_at'])
            ->groupBy(fn ($log): string => "{$log->user_id}|{$log->model_type}|{$log->model_id}")
            ->contains(function (Collection $entries): bool {
                $lastDeleteAt = null;

                foreach ($entries as $entry) {
                    if ($entry->action === 'delete') {
                        $lastDeleteAt = $entry->created_at;

                        continue;
                    }

                    if (
                        $entry->action === 'restore'
                        && $lastDeleteAt !== null
                        && $entry->created_at !== null
                        && $entry->created_at->diffInMinutes($lastDeleteAt) <= 30
                    ) {
                        return true;
                    }
                }

                return false;
            });

        if ($deleteRestorePairs) {
            $alerts[] = [
                'title' => 'Records deleted and quickly restored',
                'description' => 'Records were deleted and restored within 30 minutes. Check whether they were deleted by accident.',
                'severity' => 'low',
            ];
        }

        return $alerts;
    }

    public function export(AuditLogIndexRequest $request): StreamedResponse
    {
        $filters = $request->filters();
        $query = $this->filteredQuery($filters)->with('user:id,name,email');

        AuditLogService::logCustom(
            'audit_export',
            __('Audit log exported to CSV.'),
            null,
            null,
            ['filters' => array_filter($filters, fn (mixed $value): bool => $value !== '' && $value !== 0)],
        );

        $filename = ExportFilename::make('Activity Audit Log', 'csv');

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            fwrite($output, "\xEF\xBB\xBF");

            fputcsv($output, [
                'Date', 'User', 'Email', 'Action', 'Action Code', 'Record Type', 'Record ID',
                'Description', 'Changes', 'IP Address',
            ]);

            foreach ($query->lazy(500) as $log) {
                $actor = $log->user;

                fputcsv($output, array_map($this->csvSafe(...), [
                    $log->created_at?->format('Y-m-d H:i:s T') ?? '',
                    $actor !== null ? $actor->name : 'System',
                    $actor !== null ? $actor->email : '',
                    AuditLogPresenter::actionLabel($log->action),
                    $log->action,
                    AuditLogPresenter::modelLabel($log->model_type),
                    $log->model_id ?? '',
                    $log->description,
                    $this->presenter->changeSummary($log),
                    $log->ip_address ?? '',
                ]));
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Neutralise spreadsheet formulas so exported audit text cannot execute when opened.
     */
    private function csvSafe(mixed $value): string
    {
        $value = (string) $value;

        if ($value === '') {
            return '';
        }

        if (is_numeric($value) && str_starts_with(trim($value), '-')) {
            return $value;
        }

        $trimmedLeft = ltrim($value, " \t\r\n");
        if ($trimmedLeft !== '' && in_array($trimmedLeft[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        if (in_array($value[0], ["\t", "\r", "\n"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
