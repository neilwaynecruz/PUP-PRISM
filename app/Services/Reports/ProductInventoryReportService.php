<?php

namespace App\Services\Reports;

use App\Enums\ProductType;
use App\Models\Category;
use App\Models\Origin;
use App\Models\Supplier;
use App\Models\UnitOfMeasurement;
use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductInventoryReportService extends AbstractTableReportService
{
    public function build(Request $request): TableReport
    {
        $search = $request->string('search')->trim()->toString();
        $type = $request->string('type')->trim()->toString();
        $categoryId = $request->integer('category_id') ?: null;
        $originId = $request->integer('origin_id') ?: null;
        $supplierId = $request->integer('supplier_id') ?: null;
        $unitId = $request->integer('unit_of_measurement_id') ?: null;
        $active = $request->filled('active') ? $request->boolean('active') : null;

        $assetCounts = DB::table('assets')
            ->selectRaw('product_id, COUNT(*) as assets_count')
            ->groupBy('product_id');

        $query = DB::table('products')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('origins', 'origins.id', '=', 'products.origin_id')
            ->leftJoin('unit_of_measurements', 'unit_of_measurements.id', '=', 'products.unit_of_measurement_id')
            ->leftJoin('product_stocks', 'product_stocks.product_id', '=', 'products.id')
            ->leftJoinSub($assetCounts, 'asset_totals', fn ($join) => $join->on('asset_totals.product_id', '=', 'products.id'))
            ->whereNull('products.deleted_at')
            ->when($search !== '', function ($builder) use ($search): void {
                $builder->where(function ($nested) use ($search): void {
                    $nested->whereLike('products.sku', "%{$search}%")
                        ->orWhereLike('products.name', "%{$search}%")
                        ->orWhereLike('products.variant', "%{$search}%")
                        ->orWhereLike('products.brand', "%{$search}%")
                        ->orWhereLike('products.model', "%{$search}%");
                });
            })
            ->when($type !== '', fn ($builder) => $builder->where('products.type', $type))
            ->when($categoryId !== null, fn ($builder) => $builder->where('products.category_id', $categoryId))
            ->when($originId !== null, fn ($builder) => $builder->where('products.origin_id', $originId))
            ->when($supplierId !== null, fn ($builder) => $builder->where('products.supplier_id', $supplierId))
            ->when($unitId !== null, fn ($builder) => $builder->where('products.unit_of_measurement_id', $unitId))
            ->when($active !== null, fn ($builder) => $builder->where('products.is_active', $active))
            ->orderBy('products.name')
            ->select([
                'products.sku',
                'products.name',
                'products.type',
                'products.variant',
                'products.reorder_threshold',
                'products.is_active',
                'categories.name as category_name',
                'origins.name as origin_name',
                'unit_of_measurements.abbreviation as unit_abbreviation',
                'product_stocks.on_hand_qty',
                'asset_totals.assets_count',
            ]);

        $rows = (function () use ($query) {
            foreach ($query->cursor() as $record) {
                $itemType = match ((string) $record->type) {
                    ProductType::Consumable->value => 'Supply',
                    ProductType::Asset->value => 'Equipment / Asset',
                    default => ucfirst((string) $record->type),
                };

                yield [
                    'sku' => (string) $record->sku,
                    'name' => (string) $record->name,
                    'type' => $itemType,
                    'category' => (string) ($record->category_name ?? ''),
                    'variant' => (string) ($record->variant ?? ''),
                    'unit' => (string) ($record->unit_abbreviation ?? ''),
                    'origin' => (string) ($record->origin_name ?? ''),
                    'on_hand_qty' => $record->on_hand_qty ?? '',
                    'assets_count' => (int) ($record->assets_count ?? 0),
                    'reorder_threshold' => $record->reorder_threshold,
                    'status' => (bool) $record->is_active ? 'Active' : 'Inactive',
                ];
            }
        })();

        $typeFilterLabel = match ($type) {
            ProductType::Consumable->value => 'Supplies',
            ProductType::Asset->value => 'Equipment / Assets',
            '' => null,
            default => ucfirst($type),
        };

        return new TableReport(
            title: 'Product Inventory Report',
            filenameBase: 'product-inventory-report',
            filters: $this->normalizeFilters([
                'Search' => $search,
                'Item Type' => $typeFilterLabel,
                'Category' => $categoryId ? Category::query()->whereKey($categoryId)->value('name') : null,
                'Source' => $originId ? Origin::query()->whereKey($originId)->value('name') : null,
                'Supplier' => $supplierId ? Supplier::query()->whereKey($supplierId)->value('name') : null,
                'Unit' => $unitId ? UnitOfMeasurement::query()->whereKey($unitId)->value('name') : null,
                'Status' => $active === null ? null : ($active ? 'Active' : 'Inactive'),
            ]),
            columns: [
                'sku' => 'Item Code',
                'name' => 'Item Name',
                'type' => 'Item Type',
                'category' => 'Category',
                'variant' => 'Size / Specification',
                'unit' => 'Unit',
                'origin' => 'Source',
                'on_hand_qty' => 'Stock on Hand',
                'assets_count' => 'Tracked Units',
                'reorder_threshold' => 'Minimum Stock Level',
                'status' => 'Status',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }
}
