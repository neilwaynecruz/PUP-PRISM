<?php

namespace App\Http\Controllers;

use App\Enums\AssetStatus;
use App\Models\User;
use App\Services\DashboardStatsService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidationValidator;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private DashboardStatsService $statsService) {}

    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $canViewForecasting = $user->hasAnyRole(['Admin', 'Supply Head']);

        $maxRangeDays = max(1, (int) config('dashboard.max_range_days', 366));
        $validator = Validator::make($request->all(), [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $validator->after(function (ValidationValidator $validator) use ($request, $maxRangeDays): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $fromInput = $request->input('from');
            $toInput = $request->input('to');

            if ($fromInput === null && $toInput === null) {
                return;
            }

            $from = is_string($fromInput) && $fromInput !== ''
                ? CarbonImmutable::parse($fromInput)->startOfDay()
                : CarbonImmutable::now()->startOfMonth();
            $to = is_string($toInput) && $toInput !== ''
                ? CarbonImmutable::parse($toInput)->endOfDay()
                : CarbonImmutable::now()->endOfDay();

            if ($from->diffInDays($to) > $maxRangeDays) {
                $validator->errors()->add('to', __('Choose a date range of :days days or less.', [
                    'days' => $maxRangeDays,
                ]));
            }
        });

        $validated = $validator->validate();

        $range = ['from' => $validated['from'] ?? null, 'to' => $validated['to'] ?? null];
        $emptyForecastSummary = [
            'forecast_date' => null,
            'last_generated_at' => null,
            'urgent_count' => 0,
            'at_risk_count' => 0,
            'average_confidence' => null,
            'items' => [],
        ];

        $dashboardVariant = match (true) {
            $user->hasRole('Admin') => 'admin',
            $user->hasRole('Supply Head') => 'supply_head',
            default => 'custodian',
        };

        $stats = null;
        $loadStats = function () use (&$stats, $dashboardVariant, $range, $user): array {
            return $stats ??= match ($dashboardVariant) {
                'admin' => $this->statsService->getAdminStats($range),
                'supply_head' => $this->statsService->getProcurementStats($range),
                default => $this->statsService->getCustodianStats($user, $range),
            };
        };
        $stat = static fn (string $key, mixed $default = []): Closure => static fn (): mixed => $loadStats()[$key] ?? $default;

        return Inertia::render('Dashboard', [
            'dashboardVariant' => $dashboardVariant,
            'canViewForecasting' => $canViewForecasting,
            'dateRange' => $range,
            'alerts' => $stat('alerts'),
            'forecastSummary' => fn (): array => $canViewForecasting
                ? ($loadStats()['forecastSummary'] ?? $this->statsService->getForecastSummary())
                : $emptyForecastSummary,
            'lowStock' => $stat('lowStock'),
            'unserviceableAssets' => $stat('unserviceableAssets'),
            'kpiSummary' => $stat('kpiSummary'),
            'nearExpiryLots' => $stat('nearExpiryLots'),
            'expiredLots' => $stat('expiredLots'),
            'custodianSummary' => $stat('custodianSummary', null),
            'assetStatusCounts' => static function () use ($loadStats): array {
                $counts = $loadStats()['assetStatusCounts'] ?? [];

                return [
                    'labels' => [AssetStatus::Unserviceable->value, AssetStatus::Condemned->value],
                    'data' => [
                        (int) ($counts[AssetStatus::Unserviceable->value] ?? 0),
                        (int) ($counts[AssetStatus::Condemned->value] ?? 0),
                    ],
                ];
            },
            'receivingTrends' => $stat('receivingTrends', ['labels' => [], 'data' => []]),
            'issuingTrends' => $stat('issuingTrends', ['labels' => [], 'data' => []]),
            'requisitionSummary' => $stat('requisitionSummary'),
            'bookingSummary' => $stat('bookingSummary'),
            'purchaseOrderSummary' => $stat('purchaseOrderSummary'),
            'supplierPerformance' => $stat('supplierPerformance'),
            'assetConditionSummary' => $stat('assetConditionSummary'),
            'recentlyDeleted' => $stat('recentlyDeleted'),
            'exportUrls' => $user->hasRole('Admin') ? [
                'assetConditionsCsv' => route('inventory.reports.asset-conditions', ['format' => 'csv'], absolute: false),
                'assetConditionsPdf' => route('inventory.reports.asset-conditions', ['format' => 'pdf'], absolute: false),
            ] : null,
        ]);
    }
}
