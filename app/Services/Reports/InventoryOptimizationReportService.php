<?php

namespace App\Services\Reports;

use App\Enums\ProductType;
use App\Models\Product;
use App\Services\Optimization\InventoryOptimizationService;
use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

class InventoryOptimizationReportService extends AbstractTableReportService
{
    public function __construct(
        private readonly InventoryOptimizationService $optimizationService,
    ) {}

    public function build(Request $request): TableReport
    {
        $today = CarbonImmutable::now()->endOfDay();
        $classFilter = $request->string('classification')->trim()->upper()->toString();

        $abcAnalysis = $this->optimizationService->getAbcAnalysis($today);
        $abcByProductId = collect($abcAnalysis['items'])->keyBy('product_id');

        /** @var Collection<int, Product> $products */
        $products = Product::query()
            ->where('type', ProductType::Consumable)
            ->where('is_active', true)
            ->with(['stock:id,product_id,on_hand_qty', 'forecastProfile'])
            ->orderBy('name')
            ->get();

        $filteredProducts = $classFilter !== ''
            ? $products->filter(function (Product $product) use ($abcByProductId, $classFilter): bool {
                $abcItem = $abcByProductId->get($product->id);

                return ($abcItem['classification'] ?? 'C') === $classFilter;
            })->values()
            : $products;

        $optimizations = $this->optimizationService->getBatchProductOptimizations(
            $filteredProducts,
            $today,
            $abcAnalysis,
        );

        $rows = $filteredProducts
            ->map(function (Product $product) use ($abcByProductId, $optimizations): array {
                $abcItem = $abcByProductId->get($product->id);
                $classification = $abcItem['classification'] ?? 'C';
                $annualConsumption = $abcItem['annual_consumption'] ?? 0;
                $annualValue = $abcItem['annual_value'] ?? 0.0;
                $unitPrice = round((float) ($product->unit_price ?? 0), 2);
                $currentStock = (int) ($product->stock->on_hand_qty ?? 0);

                $profile = $optimizations[$product->id];

                $priorityLabel = match ($classification) {
                    'A' => 'High Priority (A)',
                    'B' => 'Medium Priority (B)',
                    default => 'Standard (C)',
                };

                return [
                    'sku' => $product->sku,
                    'product_name' => $product->name,
                    'unit_price' => '₱'.number_format($unitPrice, 2),
                    'annual_consumption' => $annualConsumption,
                    'annual_value' => '₱'.number_format($annualValue, 2),
                    'abc_class' => $priorityLabel,
                    'current_stock' => $currentStock,
                    'safety_stock' => $profile['safety_stock']['safety_stock'],
                    'reorder_point' => $profile['safety_stock']['reorder_point'],
                    'eoq' => $profile['eoq']['eoq'],
                ];
            })
            ->values()
            ->all();

        $filterPriorityLabel = match ($classFilter) {
            'A' => 'High Priority (A)',
            'B' => 'Medium Priority (B)',
            'C' => 'Standard (C)',
            '' => 'All Priority Groups',
            default => "Group {$classFilter}",
        };

        return new TableReport(
            title: 'Stock Level and Reorder Planning Report',
            filenameBase: 'stock-level-and-reorder-planning-report',
            filters: $this->normalizeFilters([
                'Priority Group' => $filterPriorityLabel,
                'Included Items' => 'Active supplies reviewed by yearly usage, buffer stock, and suggested order size',
            ]),
            columns: [
                'sku' => 'Item Code',
                'product_name' => 'Item Name',
                'unit_price' => 'Unit Price (PHP)',
                'annual_consumption' => 'Yearly Usage',
                'annual_value' => 'Yearly Spend (PHP)',
                'abc_class' => 'Priority Group',
                'current_stock' => 'Stock on Hand',
                'safety_stock' => 'Buffer Stock',
                'reorder_point' => 'Reorder Level',
                'eoq' => 'Suggested Order Size',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }
}
