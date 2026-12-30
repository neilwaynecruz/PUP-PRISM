<?php

namespace App\Services\Reports;

use App\Enums\ProductType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class SlowMovingStockReportService extends AbstractTableReportService
{
    public function build(Request $request): TableReport
    {
        $days = max(30, min(365, $request->integer('days', 90)));
        $cutoff = CarbonImmutable::now()->subDays($days);

        $recentlyIssuedProductIds = StockMovement::query()
            ->where('movement_type', 'issue')
            ->where('performed_at', '>=', $cutoff)
            ->distinct()
            ->pluck('product_id');

        $query = Product::query()
            ->where('type', ProductType::Consumable)
            ->where('is_active', true)
            ->whereHas('stock', fn ($q) => $q->where('on_hand_qty', '>', 0))
            ->when($recentlyIssuedProductIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $recentlyIssuedProductIds))
            ->with(['stock:id,product_id,on_hand_qty', 'category:id,name'])
            ->select(['id', 'sku', 'name', 'category_id'])
            ->orderBy('name');

        $rows = (function () use ($query, $days) {
            foreach ($query->lazy(200) as $product) {
                yield [
                    'sku' => $product->sku,
                    'product_name' => $product->name,
                    'category' => $product->category->name ?? '',
                    'on_hand_qty' => $product->stock->on_hand_qty ?? 0,
                    'issues_in_window' => 0,
                    'window_days' => $days,
                ];
            }
        })();

        return new TableReport(
            title: 'Slow-Moving Stock Report',
            filenameBase: 'slow-moving-stock-report',
            filters: $this->normalizeFilters([
                'Lookback days' => (string) $days,
                'Criteria' => 'Consumables with on-hand stock and zero issues in window',
            ]),
            columns: [
                'sku' => 'SKU',
                'product_name' => 'Product name',
                'category' => 'Category',
                'on_hand_qty' => 'On hand qty',
                'issues_in_window' => 'Issues in window',
                'window_days' => 'Window (days)',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }
}
