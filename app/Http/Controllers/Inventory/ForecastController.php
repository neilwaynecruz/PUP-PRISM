<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\UpdateForecastProfileRequest;
use App\Models\ForecastProfile;
use App\Models\ForecastSnapshot;
use App\Models\Product;
use App\Models\StockLot;
use App\Services\DashboardStatsService;
use App\Services\Forecasting\DemandForecaster;
use App\Services\Forecasting\ForecastBacktester;
use App\Services\Forecasting\ForecastPresenter;
use App\Services\InventoryRealtimeService;
use App\Services\Optimization\InventoryOptimizationCache;
use App\Services\Optimization\InventoryOptimizationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ForecastController extends Controller
{
    public function __construct(
        private readonly DemandForecaster $forecaster,
        private readonly ForecastPresenter $presenter,
        private readonly DashboardStatsService $dashboardStats,
        private readonly InventoryOptimizationService $optimizationService,
        private readonly InventoryOptimizationCache $optimizationCache,
        private readonly ForecastBacktester $backtester,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasAnyRole(['Admin', 'Supply Head']), 403);

        $search = $request->string('search')->trim()->toString();
        $urgency = $request->string('urgency')->trim()->toString();
        $method = $request->string('method')->trim()->toString();
        $minConfidence = $request->filled('min_confidence')
            ? $request->float('min_confidence')
            : null;

        $products = Product::query()
            ->where('type', ProductType::Consumable)
            ->where('is_active', true)
            ->with([
                'stock:id,product_id,on_hand_qty',
                'forecastProfile:id,product_id,method',
                'latestForecastSnapshot',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($nested) use ($search) {
                    $nested->whereLike('sku', "%{$search}%")
                        ->orWhereLike('name', "%{$search}%");
                });
            })
            ->when($method !== '', function ($query) use ($method) {
                $query->where(function ($nested) use ($method) {
                    $nested->whereHas('latestForecastSnapshot', fn ($snapshotQuery) => $snapshotQuery->where('forecast_method', $method))
                        ->orWhereHas('forecastProfile', fn ($profileQuery) => $profileQuery->where('method', $method));
                });
            })
            ->when($minConfidence !== null, function ($query) use ($minConfidence) {
                $query->whereHas('latestForecastSnapshot', fn ($snapshotQuery) => $snapshotQuery->where('confidence_score', '>=', $minConfidence));
            })
            ->when($urgency !== '', function ($query) use ($urgency) {
                $query->whereHas('latestForecastSnapshot', function ($snapshotQuery) use ($urgency) {
                    match ($urgency) {
                        'urgent' => $snapshotQuery->where('predicted_days_until_stockout', '<=', 7),
                        'at_risk' => $snapshotQuery->whereBetween('predicted_days_until_stockout', [8, 14]),
                        'stable' => $snapshotQuery->where('predicted_days_until_stockout', '>', 14),
                        'unknown' => $snapshotQuery->whereNull('predicted_days_until_stockout'),
                        default => null,
                    };
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Product $product) => $this->formatIndexRow($product));

        return Inertia::render('inventory/forecasting/Index', [
            'filters' => [
                'search' => $search,
                'urgency' => $urgency,
                'method' => $method,
                'min_confidence' => $minConfidence,
            ],
            'forecastSummary' => fn (): array => $this->dashboardStats->getForecastSummary(),
            'methodOptions' => fn (): array => $this->presenter->methodOptions(),
            'products' => $products,
            'optimization' => fn (): array => $this->optimizationService->getAbcAnalysis(),
            'expiringLots' => function (): array {
                $today = CarbonImmutable::now()->startOfDay();
                /** @var Collection<int, StockLot> $expiringLotModels */
                $expiringLotModels = StockLot::query()
                    ->where('qty_remaining', '>', 0)
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '<=', $today->addDays(60)->toDateString())
                    ->with('product:id,sku,name')
                    ->orderBy('expires_at')
                    ->limit(50)
                    ->get(['id', 'reference_no', 'product_id', 'qty_remaining', 'received_at', 'expires_at']);

                return $expiringLotModels
                    ->map(function (StockLot $lot) use ($today): array {
                        $expiresAt = CarbonImmutable::parse((string) $lot->expires_at)->startOfDay();
                        $diffDays = (int) $today->diffInDays($expiresAt, false);

                        return [
                            'id' => $lot->id,
                            'reference_no' => $lot->reference_no ?? "LOT-{$lot->id}",
                            'product_id' => $lot->product_id,
                            'sku' => $lot->product->sku ?? 'N/A',
                            'product_name' => $lot->product->name ?? 'Unknown',
                            'qty_remaining' => $lot->qty_remaining,
                            'received_at' => CarbonImmutable::parse((string) $lot->received_at)->toDateString(),
                            'expires_at' => $expiresAt->toDateString(),
                            'days_until_expiry' => $diffDays,
                            'status' => match (true) {
                                $diffDays < 0 => 'expired',
                                $diffDays <= 15 => 'critical',
                                $diffDays <= 30 => 'warning',
                                default => 'healthy',
                            },
                        ];
                    })
                    ->values()
                    ->all();
            },
        ]);
    }

    public function show(Request $request, Product $product): Response
    {
        abort_unless($request->user()?->hasAnyRole(['Admin', 'Supply Head']), 403);
        abort_unless($product->type === ProductType::Consumable, 404);

        $product->load([
            'stock:id,product_id,on_hand_qty',
            'forecastProfile',
        ]);

        $forecast = $this->resolveForecast($product);
        $profile = $this->resolveProfile($product);
        $optimization = $this->optimizationService->getProductOptimization($product);
        $backtest = $this->optimizationCache->rememberBacktest(
            (int) $product->id,
            fn (): array => $this->backtester->evaluate($product),
        );

        return Inertia::render('inventory/forecasting/Show', [
            'product' => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'on_hand_qty' => $product->stock->on_hand_qty ?? 0,
                'reorder_threshold' => $product->reorder_threshold,
            ],
            'forecast' => $forecast,
            'profile' => $profile,
            'optimization' => $optimization,
            'backtest' => $backtest,
            'confidenceExplanation' => $this->presenter->confidenceExplanation($forecast),
            'methodOptions' => $this->presenter->methodOptions(),
        ]);
    }

    public function updateProfile(UpdateForecastProfileRequest $request, Product $product): RedirectResponse
    {
        abort_unless($product->type === ProductType::Consumable, 404);

        ForecastProfile::query()->updateOrCreate(
            ['product_id' => $product->id],
            [
                ...$request->validated(),
                'is_active' => true,
            ],
        );

        app(InventoryRealtimeService::class)->invalidate(['forecasting'], ['admin', 'supply-head']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Forecast settings updated.')]);

        return to_route('inventory.forecasting.show', $product);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatIndexRow(Product $product): array
    {
        $snapshot = $product->latestForecastSnapshot;

        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'on_hand_qty' => $product->stock->on_hand_qty ?? 0,
            'profile_method' => $product->forecastProfile?->method,
            'snapshot' => $snapshot instanceof ForecastSnapshot
                ? [
                    'forecast_method' => $snapshot->forecast_method,
                    'current_on_hand_qty' => $snapshot->current_on_hand_qty,
                    'predicted_daily_consumption' => round($snapshot->predicted_daily_consumption, 2),
                    'predicted_days_until_stockout' => $snapshot->predicted_days_until_stockout,
                    'predicted_stockout_date' => $this->presenter->formatDateString($snapshot->predicted_stockout_date),
                    'recommended_reorder_qty' => $snapshot->recommended_reorder_qty,
                    'confidence_score' => $snapshot->confidence_score !== null
                        ? round($snapshot->confidence_score, 2)
                        : null,
                    'forecast_date' => $this->presenter->formatDateString($snapshot->forecast_date),
                ]
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveForecast(Product $product): array
    {
        $latestSnapshot = ForecastSnapshot::query()
            ->where('product_id', $product->id)
            ->latest('forecast_date')
            ->latest('generated_at')
            ->first();

        if (
            $latestSnapshot instanceof ForecastSnapshot
            && $this->presenter->isSnapshotFromToday($latestSnapshot)
        ) {
            return $this->presenter->fromSnapshot($latestSnapshot);
        }

        return $this->presenter->fromResult(
            $this->forecaster->forecast($product, $product->forecastProfile),
            'live',
        );
    }

    /**
     * @return array<string, int|string>
     */
    private function resolveProfile(Product $product): array
    {
        $profile = $product->forecastProfile;

        if ($profile instanceof ForecastProfile) {
            return [
                'method' => $profile->method,
                'lookback_days' => $profile->lookback_days,
                'forecast_horizon_days' => $profile->forecast_horizon_days,
                'lead_time_days' => $profile->lead_time_days,
                'safety_stock_days' => $profile->safety_stock_days,
            ];
        }

        return [
            'method' => 'exponential_smoothing',
            'lookback_days' => 90,
            'forecast_horizon_days' => 30,
            'lead_time_days' => 14,
            'safety_stock_days' => 7,
        ];
    }
}
