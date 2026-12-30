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
                    'window_days' => "{$days} days",
                ];
            }
        })();

        return new TableReport(
            title: 'Unused and Slow-Moving Supplies Report',
            filenameBase: 'unused-and-slow-moving-supplies-report',
            filters: $this->normalizeFilters([
                'Review Period' => "Last {$days} days",
                'Included Items' => 'Active supplies in stock with no releases during this period',
            ]),
            columns: [
                'sku' => 'Item Code',
                'product_name' => 'Item Name',
                'category' => 'Category',
                'on_hand_qty' => 'Stock on Hand',
                'issues_in_window' => 'Times Released',
                'window_days' => 'Review Period',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }
}
