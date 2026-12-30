<?php

namespace App\Services\Reports;

use App\Models\ForecastSnapshot;
use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ForecastSummaryReportService extends AbstractTableReportService
{
    public function build(Request $request): TableReport
    {
        $rankedSnapshots = ForecastSnapshot::query()
            ->select([
                'id',
                'product_id',
                'forecast_date',
                'generated_at',
                'current_on_hand_qty',
                'reorder_point_qty',
                'predicted_daily_consumption',
                'predicted_days_until_stockout',
                'recommended_reorder_qty',
                'confidence_score',
                DB::raw('ROW_NUMBER() OVER (PARTITION BY product_id ORDER BY forecast_date DESC, generated_at DESC, id DESC) as row_num'),
            ]);

        /** @var Collection<int, ForecastSnapshot> $latestSnapshots */
        $latestSnapshots = ForecastSnapshot::query()
            ->fromSub($rankedSnapshots, 'forecast_snapshots')
            ->select([
                'id',
                'product_id',
                'forecast_date',
                'generated_at',
                'current_on_hand_qty',
                'reorder_point_qty',
                'predicted_daily_consumption',
                'predicted_days_until_stockout',
                'recommended_reorder_qty',
                'confidence_score',
            ])
            ->with('product:id,sku,name')
            ->where('row_num', 1)
            ->orderByRaw('CASE WHEN predicted_days_until_stockout IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('predicted_days_until_stockout')
            ->orderBy('id')
            ->get();

        $latestForecastDate = $latestSnapshots->max(
            static fn (ForecastSnapshot $snapshot): string => $snapshot->forecast_date->toDateString()
        );

        $rows = $latestSnapshots
            ->map(static function (ForecastSnapshot $snapshot): array {
                $confidence = $snapshot->confidence_score;
                $confidenceLabel = '';

                if ($confidence !== null) {
                    $pct = $confidence <= 1.0 ? round($confidence * 100) : round($confidence);
                    $confidenceLabel = "{$pct}%";
                }

                $daysLeft = $snapshot->predicted_days_until_stockout;
                $daysLeftLabel = $daysLeft !== null
                    ? ($daysLeft === 1 ? '1 day' : "{$daysLeft} days")
                    : '—';

                return [
                    'forecast_date' => CarbonImmutable::parse((string) $snapshot->forecast_date)->format('M d, Y'),
                    'sku' => $snapshot->product->sku ?? '',
                    'product_name' => $snapshot->product->name ?? '',
                    'current_on_hand_qty' => $snapshot->current_on_hand_qty,
                    'reorder_point_qty' => $snapshot->reorder_point_qty,
                    'predicted_daily_consumption' => round($snapshot->predicted_daily_consumption, 2),
                    'predicted_days_until_stockout' => $daysLeftLabel,
                    'recommended_reorder_qty' => $snapshot->recommended_reorder_qty,
                    'confidence_score' => $confidenceLabel,
                ];
            })
            ->values()
            ->all();

        return new TableReport(
            title: 'Restocking Forecast Report',
            filenameBase: 'restocking-forecast-report',
            filters: $this->normalizeFilters([
                'Forecast Date' => $latestForecastDate !== null
                    ? CarbonImmutable::parse((string) $latestForecastDate)->format('M d, Y')
                    : 'None',
                'Included Items' => 'Latest restocking estimate for each tracked item',
            ]),
            columns: [
                'forecast_date' => 'Forecast Date',
                'sku' => 'Item Code',
                'product_name' => 'Item Name',
                'current_on_hand_qty' => 'Stock on Hand',
                'reorder_point_qty' => 'Reorder Level',
                'predicted_daily_consumption' => 'Average Daily Use',
                'predicted_days_until_stockout' => 'Estimated Days Left',
                'recommended_reorder_qty' => 'Suggested Order Qty',
                'confidence_score' => 'Reliability',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }
}
