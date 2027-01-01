<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\BulkTrashActionRequest;
use App\Http\Requests\Inventory\ProductStoreRequest;
use App\Http\Requests\Inventory\ProductUpdateRequest;
use App\Http\Resources\ProductCollection;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\ForecastSnapshot;
use App\Models\Origin;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\UnitOfMeasurement;
use App\Services\AuditLogService;
use App\Services\Forecasting\DemandForecaster;
use App\Services\Forecasting\ForecastPresenter;
use App\Services\Inventory\BulkTrashService;
use App\Services\Optimization\InventoryOptimizationCache;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Product::class);
        $search = $request->string('search')->trim()->toString();
        $type = $request->string('type')->trim()->toString();
        $categoryId = $request->integer('category_id') ?: null;
        $originId = $request->integer('origin_id') ?: null;
        $supplierId = $request->integer('supplier_id') ?: null;
        $unitId = $request->integer('unit_of_measurement_id') ?: null;
        $active = $request->has('active') ? $request->boolean('active') : null;

        $products = static fn (): LengthAwarePaginator => Product::query()
            ->with([
                'category:id,name',
                'origin:id,name',
                'supplier:id,name',
                'unitOfMeasurement:id,name,abbreviation',
                'stock:id,product_id,on_hand_qty',
            ])
            ->withCount('assets')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->whereLike('sku', "%{$search}%")
                        ->orWhereLike('name', "%{$search}%")
                        ->orWhereLike('variant', "%{$search}%")
                        ->orWhereLike('brand', "%{$search}%")
                        ->orWhereLike('model', "%{$search}%");
                });
            })
            ->when($type !== '', fn ($query) => $query->where('type', $type))
            ->when($categoryId !== null, fn ($query) => $query->where('category_id', $categoryId))
            ->when($originId !== null, fn ($query) => $query->where('origin_id', $originId))
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->when($unitId !== null, fn ($query) => $query->where('unit_of_measurement_id', $unitId))
            ->when($active !== null, fn ($query) => $query->where('is_active', $active))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('inventory/products/Index', [
            'filters' => [
                'search' => $search,
                'type' => $type,
                'category_id' => $categoryId,
                'origin_id' => $originId,
                'supplier_id' => $supplierId,
                'unit_of_measurement_id' => $unitId,
                'active' => $active,
            ],
            'products' => fn (): array => (new ProductCollection($products()))->toArray($request),
            'categories' => fn (): array => $this->categoryOptions(),
            'origins' => fn (): array => $this->originOptions(),
            'suppliers' => fn (): array => $this->supplierOptions(),
            'unitsOfMeasurement' => fn (): array => $this->unitOptions(),
            'exportUrls' => [
                'csv' => route('inventory.reports.products', [
                    'format' => 'csv',
                    ...$request->only(['search', 'type', 'category_id', 'origin_id', 'supplier_id', 'unit_of_measurement_id', 'active']),
                ], absolute: false),
                'pdf' => route('inventory.reports.products', [
                    'format' => 'pdf',
                    ...$request->only(['search', 'type', 'category_id', 'origin_id', 'supplier_id', 'unit_of_measurement_id', 'active']),
                ], absolute: false),
            ],
            'can' => [
                'create' => $request->user()?->can('create', Product::class) ?? false,
                'bulkUpdate' => $request->user()?->hasAnyRole(['Admin', 'Supply Head']) ?? false,
            ],
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Product::class);

        $query = Str::squish($request->string('query')->toString());
        $sku = $request->string('sku')->trim()->toString();
        $type = $request->string('type')->trim()->toString();
        $categoryId = $request->integer('category_id') ?: null;
        $onlyInStock = $request->boolean('in_stock_only');
        $limit = min(50, max(1, $request->integer('limit', 20)));
        $page = max(1, $request->integer('page', 1));

        $products = Product::query()
            ->with(['category:id,name', 'unitOfMeasurement:id,name,abbreviation', 'stock:id,product_id,on_hand_qty'])
            ->when($sku !== '', fn ($q) => $q->whereLike('sku', $sku))
            ->when($query !== '', function ($q) use ($query) {
                foreach (explode(' ', $query) as $term) {
                    $q->where(function ($sub) use ($term) {
                        $sub->whereLike('sku', "%{$term}%")
                            ->orWhereLike('name', "%{$term}%")
                            ->orWhereLike('variant', "%{$term}%")
                            ->orWhereLike('brand', "%{$term}%")
                            ->orWhereLike('model', "%{$term}%");
                    });
                }
            })
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($categoryId !== null, fn ($q) => $q->where('category_id', $categoryId))
            ->when($onlyInStock, function ($q) {
                $q->whereHas('stock', fn ($sq) => $sq->where('on_hand_qty', '>', 0));
            })
            ->where('is_active', true)
            ->orderBy('name')
            ->paginate($limit, [
                'id',
                'sku',
                'name',
                'type',
                'category_id',
                'unit_of_measurement_id',
                'variant',
                'brand',
                'model',
                'color',
                'size',
                'reorder_threshold',
                'unit_price',
                'is_active',
            ], 'page', $page);

        return response()->json([
            'products' => $products->getCollection()->map(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'type' => $p->type->value,
                'category_id' => $p->category_id,
                'category' => $p->category?->name,
                'variant' => $p->variant,
                'brand' => $p->brand,
                'model' => $p->model,
                'color' => $p->color,
                'size' => $p->size,
                'unit' => $p->unitOfMeasurement?->abbreviation,
                'on_hand_qty' => $p->stock->on_hand_qty ?? 0,
                'reorder_threshold' => $p->reorder_threshold,
                'unit_price' => $p->unit_price !== null ? (float) $p->unit_price : null,
                'is_active' => $p->is_active,
            ]),
            'pagination' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
            ],
            'category_options' => $this->categoryOptions(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Product::class);

        return Inertia::render('inventory/products/Create', [
            'categories' => $this->categoryOptions(),
            'origins' => $this->originOptions(),
            'suppliers' => $this->supplierOptions(),
            'unitsOfMeasurement' => $this->unitOptions(),
        ]);
    }

    public function store(ProductStoreRequest $request): RedirectResponse
    {
        $this->authorize('create', Product::class);

        $validated = $request->validated();

        $product = DB::transaction(function () use ($validated): Product {
            $product = Product::create([
                'sku' => $validated['sku'],
                'name' => $validated['name'],
                'category_id' => $validated['category_id'] ?? null,
                'origin_id' => $validated['origin_id'] ?? null,
                'supplier_id' => $validated['supplier_id'] ?? null,
                'unit_of_measurement_id' => $validated['unit_of_measurement_id'] ?? null,
                'variant' => $validated['variant'] ?? null,
                'brand' => $validated['brand'] ?? null,
                'model' => $validated['model'] ?? null,
                'color' => $validated['color'] ?? null,
                'size' => $validated['size'] ?? null,
                'specifications' => $validated['specifications'] ?? null,
                'type' => $validated['type'],
                'reorder_threshold' => $validated['reorder_threshold'] ?? 0,
                'lead_time_days' => $validated['lead_time_days'] ?? null,
                'unit_price' => $validated['unit_price'] ?? null,
                'is_active' => $validated['is_active'],
                'is_bookable' => $validated['is_bookable'] ?? false,
            ]);

            if ($product->type === ProductType::Consumable) {
                ProductStock::create([
                    'product_id' => $product->id,
                    'on_hand_qty' => 0,
                ]);
            }

            return $product;
        });

        AuditLogService::logCreated($product);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product added.')]);

        return to_route('inventory.products.index');
    }

    public function show(Request $request, DemandForecaster $forecaster, ForecastPresenter $presenter, int $productId): Response|SymfonyResponse
    {
        $product = Product::query()->withTrashed()
            ->with([
                'category:id,name',
                'origin:id,name',
                'supplier:id,name',
                'unitOfMeasurement:id,name,abbreviation',
                'stock:id,product_id,on_hand_qty',
            ])
            ->withCount('assets')
            ->find($productId);

        if (! $product instanceof Product) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('We couldn\'t find this product. It may have been deleted permanently.')]);

            return Inertia::location(route('inventory.products.index'));
        }

        $this->authorize('view', $product);

        return Inertia::render('inventory/products/Show', [
            'product' => fn (): array => (new ProductResource($product))->resolve(),
            'forecast' => fn (): ?array => $this->productForecast($product, $forecaster, $presenter),
            'stockMovements' => fn (): array => $this->recentStockMovements($product),
            'can' => fn (): array => [
                'edit' => $request->user()?->can('update', $product) ?? false,
                'printLabel' => $request->user()?->hasAnyRole(['Admin', 'Supply Head']) ?? false,
            ],
            'isDeleted' => $product->trashed(),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function recentStockMovements(Product $product): array
    {
        /** @var Collection<int, StockMovement> $stockMovementModels */
        $stockMovementModels = StockMovement::query()
            ->where('product_id', $product->id)
            ->with([
                'performedBy:id,name',
                'stockLot:id,reference_no,received_at',
                'requisition:id',
                'asset:id,tag_code',
                'accountablePosition:id,title,department_id',
                'accountablePosition.department:id,name',
            ])
            ->orderByDesc('performed_at')
            ->limit(20)
            ->get();

        return $stockMovementModels
            ->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'movement_type' => $m->movement_type,
                'qty_delta' => $m->qty_delta,
                'qty_before' => $m->qty_before,
                'qty_after' => $m->qty_after,
                'performed_by' => $m->performedBy->name ?? 'System',
                'performed_at' => $m->performed_at->toIso8601String(),
                'notes' => $m->notes,
                'reference' => $m->requisition_id !== null
                    ? "Request #{$m->requisition_id}"
                    : ($m->stockLot?->reference_no !== null
                        ? "Receiving {$m->stockLot->reference_no}"
                        : ($m->asset?->tag_code !== null ? "Asset {$m->asset->tag_code}" : null)),
                'source' => $m->movement_type === 'receive'
                    ? 'Receiving'
                    : ($m->movement_type === 'issue'
                        ? 'Requisition issuance'
                        : ($m->movement_type === 'transfer' ? 'Asset handover' : 'Inventory update')),
                'accountable_position' => $m->accountablePosition
                    ? trim(
                        $m->accountablePosition->title
                        .($m->accountablePosition->relationLoaded('department') && $m->accountablePosition->department?->name
                            ? ", {$m->accountablePosition->department->name}"
                            : '')
                    )
                    : null,
            ])
            ->all();
    }

    /** @return array<string, mixed>|null */
    private function productForecast(Product $product, DemandForecaster $forecaster, ForecastPresenter $presenter): ?array
    {
        if ($product->type !== ProductType::Consumable) {
            return null;
        }

        $latestSnapshot = ForecastSnapshot::query()
            ->where('product_id', $product->id)
            ->latest('forecast_date')
            ->latest('generated_at')
            ->first();

        if ($latestSnapshot instanceof ForecastSnapshot && $presenter->isSnapshotFromToday($latestSnapshot)) {
            return $presenter->fromSnapshot($latestSnapshot);
        }

        $product->load('forecastProfile:id,product_id,method,lookback_days,forecast_horizon_days,lead_time_days,safety_stock_days,smoothing_factor,trend_factor,is_active');

        return $presenter->fromResult($forecaster->forecast($product, $product->forecastProfile), 'live');
    }

    public function edit(Request $request, int $product): Response|SymfonyResponse
    {
        $product = Product::withTrashed()->find($product);

        if (! $product) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('We couldn\'t find this product. It may have been deleted permanently.')]);

            return Inertia::location(route('inventory.products.index'));
        }

        $this->authorize('update', $product);

        if ($product->trashed()) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('This product is in the trash. Restore it before editing.')]);

            return Inertia::location(route('inventory.products.trash'));
        }

        return Inertia::render('inventory/products/Edit', [
            'productVersion' => $product->editVersion(),
            'product' => fn (): array => (new ProductResource($product->load([
                'category:id,name',
                'origin:id,name',
                'supplier:id,name',
                'unitOfMeasurement:id,name,abbreviation',
                'stock:id,product_id,on_hand_qty',
            ])))->resolve(),
            'categories' => fn (): array => $this->categoryOptions($product->category_id),
            'origins' => fn (): array => $this->originOptions($product->origin_id),
            'suppliers' => fn (): array => $this->supplierOptions(),
            'unitsOfMeasurement' => fn (): array => $this->unitOptions($product->unit_of_measurement_id),
            'can' => fn (): array => [
                'delete' => $request->user()?->can('delete', $product) ?? false,
            ],
        ]);
    }

    public function update(ProductUpdateRequest $request, Product $product): RedirectResponse
    {
        $this->authorize('update', $product);

        DB::transaction(function () use ($request, $product): void {
            $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $this->authorize('update', $lockedProduct);

            if ($request->validated('edit_version') !== $lockedProduct->editVersion()) {
                throw ValidationException::withMessages([
                    'edit_version' => __('This product changed in another session. Review the latest record before saving again.'),
                ]);
            }

            $oldValues = $lockedProduct->toArray();
            $lockedProduct->update($request->safe()->except('edit_version'));
            AuditLogService::logUpdated($lockedProduct, $oldValues);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product updated.')]);

        return to_route('inventory.products.edit', $product);
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        try {
            $product->deleted_by = $request->user()?->id;
            $product->deletion_reason = $request->string('deletion_reason')->trim()->toString() ?: null;
            $product->save();
            $product->delete();

            AuditLogService::logDeleted($product);
        } catch (QueryException $e) {
            report($e);

            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('You cannot delete this product because other records use it.'),
            ]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product moved to trash.')]);

        return to_route('inventory.products.index');
    }

    public function trash(Request $request): Response
    {
        $this->authorize('trash', Product::class);

        $search = $request->string('search')->trim()->toString();
        $dateFrom = $request->string('date_from')->trim()->toString();
        $dateTo = $request->string('date_to')->trim()->toString();
        $deletedBy = $request->integer('deleted_by');

        $products = Product::query()
            ->onlyTrashed()
            ->with([
                'category:id,name',
                'origin:id,name',
                'stock:id,product_id,on_hand_qty',
                'deletedBy:id,name,email',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereLike('sku', "%{$search}%")
                        ->orWhereLike('name', "%{$search}%");
                });
            })
            ->when($dateFrom, fn ($q) => $q->whereDate('deleted_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('deleted_at', '<=', $dateTo))
            ->when($deletedBy, fn ($q) => $q->where('deleted_by', $deletedBy))
            ->orderByDesc('deleted_at')
            ->paginate(15)
            ->withQueryString();

        $deleters = Product::query()
            ->onlyTrashed()
            ->whereNotNull('deleted_by')
            ->distinct()
            ->join('users', 'products.deleted_by', '=', 'users.id')
            ->select('users.id', 'users.name')
            ->orderBy('users.name')
            ->get();

        return Inertia::render('inventory/products/Trash', [
            'products' => (new ProductCollection($products))->toArray($request),
            'filters' => [
                'search' => $search,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'deleted_by' => $deletedBy,
            ],
            'deleters' => $deleters,
        ]);
    }

    public function restore(int $product): RedirectResponse
    {
        /** @var Product $product */
        $product = Product::query()->withTrashed()->findOrFail($product);

        $this->authorize('restore', $product);

        $product->restore();

        AuditLogService::logRestored($product);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product restored.')]);

        return back();
    }

    public function forceDelete(int $product): RedirectResponse
    {
        /** @var Product $product */
        $product = Product::query()->withTrashed()->findOrFail($product);

        $this->authorize('forceDelete', $product);

        try {
            AuditLogService::logForceDeleted($product);
            $product->forceDelete();

            Inertia::flash('toast', ['type' => 'success', 'message' => __('Product deleted permanently.')]);
        } catch (QueryException $e) {
            report($e);

            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('You cannot delete this product permanently because other records use it.'),
            ]);
        }

        return back();
    }

    public function bulkRestore(BulkTrashActionRequest $request, BulkTrashService $bulkTrash): RedirectResponse
    {
        $this->authorize('trash', Product::class);

        $restored = $bulkTrash->bulkRestore(
            modelClass: Product::class,
            ids: $request->ids(),
            actor: $request->user(),
            labelResolver: fn (Product $product): string => $product->name ?: $product->sku ?: ($product->id ? "#{$product->id}" : ''),
            afterRestore: fn () => app(InventoryOptimizationCache::class)->invalidate(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => trans_choice(
                '{1} :count product restored.|[0,*] :count products restored.',
                $restored,
                ['count' => $restored],
            ),
        ]);

        return back();
    }

    public function bulkForceDelete(BulkTrashActionRequest $request, BulkTrashService $bulkTrash): RedirectResponse
    {
        $this->authorize('trash', Product::class);

        $outcome = $bulkTrash->bulkForceDelete(
            modelClass: Product::class,
            ids: $request->ids(),
            actor: $request->user(),
            afterForceDelete: fn () => app(InventoryOptimizationCache::class)->invalidate(),
        );

        $deleted = $outcome['deleted'];
        $errors = $outcome['skipped'];

        $message = trans_choice(
            '{1} :count product deleted permanently.|[0,*] :count products deleted permanently.',
            $deleted,
            ['count' => $deleted],
        );
        if ($errors > 0) {
            $message .= " {$errors} could not be deleted because other records use them.";
        }

        Inertia::flash('toast', [
            'type' => $errors > 0 ? 'warning' : 'success',
            'message' => __($message),
        ]);

        return back();
    }

    public function bulkActivate(Request $request): RedirectResponse
    {
        abort_unless(
            $request->user()?->hasAnyRole(['Admin', 'Supply Head']),
            403,
            __('You are not authorized to activate products.'),
        );

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', 'exists:products,id'],
        ]);

        $products = Product::query()
            ->whereIn('id', $validated['ids'])
            ->get();

        [$updated, $skipped] = $this->applyBulkProductAttributeUpdate(
            $products,
            ['is_active' => true],
            static fn (Product $product): bool => (bool) $product->is_active,
            static fn (Product $product): string => "Product {$product->sku} activated.",
        );

        $message = trans_choice(
            '{1} :count product activated.|[0,*] :count products activated.',
            $updated,
            ['count' => $updated],
        );

        if ($skipped > 0) {
            $message .= " {$skipped} already active.";
        }

        Inertia::flash('toast', [
            'type' => $skipped > 0 ? 'warning' : 'success',
            'message' => __($message),
        ]);

        return back();
    }

    public function bulkDeactivate(Request $request): RedirectResponse
    {
        abort_unless(
            $request->user()?->hasAnyRole(['Admin', 'Supply Head']),
            403,
            __('You are not authorized to deactivate products.'),
        );

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', 'exists:products,id'],
        ]);

        $products = Product::query()
            ->whereIn('id', $validated['ids'])
            ->get();

        [$updated, $skipped] = $this->applyBulkProductAttributeUpdate(
            $products,
            ['is_active' => false],
            static fn (Product $product): bool => ! $product->is_active,
            static fn (Product $product): string => "Product {$product->sku} deactivated.",
        );

        $message = trans_choice(
            '{1} :count product deactivated.|[0,*] :count products deactivated.',
            $updated,
            ['count' => $updated],
        );

        if ($skipped > 0) {
            $message .= " {$skipped} already inactive.";
        }

        Inertia::flash('toast', [
            'type' => $skipped > 0 ? 'warning' : 'success',
            'message' => __($message),
        ]);

        return back();
    }

    public function bulkChangeCategory(Request $request): RedirectResponse
    {
        abort_unless(
            $request->user()?->hasAnyRole(['Admin', 'Supply Head']),
            403,
            __('You are not authorized to update product categories.'),
        );

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', 'exists:products,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
        ]);

        $products = Product::query()
            ->whereIn('id', $validated['ids'])
            ->get();

        $categoryId = (int) $validated['category_id'];
        $categoryName = Category::query()->whereKey($categoryId)->value('name') ?? __('Selected category');

        [$updated, $skipped] = $this->applyBulkProductAttributeUpdate(
            $products,
            ['category_id' => $categoryId],
            static fn (Product $product): bool => (int) $product->category_id === $categoryId,
            static fn (Product $product): string => "Product {$product->sku} moved to category {$categoryName}.",
        );

        $message = trans_choice(
            '{1} :count product moved to :category.|[0,*] :count products moved to :category.',
            $updated,
            ['count' => $updated, 'category' => $categoryName],
        );

        if ($skipped > 0) {
            $message .= " {$skipped} already in that category.";
        }

        Inertia::flash('toast', [
            'type' => $skipped > 0 ? 'warning' : 'success',
            'message' => __($message),
        ]);

        return back();
    }

    /**
     * Authorize, batch-update, audit, and invalidate caches for a homogeneous product bulk action.
     *
     * @param  Collection<int, Product>  $products
     * @param  array<string, mixed>  $attributes
     * @param  callable(Product): bool  $shouldSkip
     * @param  callable(Product): string  $descriptionResolver
     * @return array{0: int, 1: int}
     */
    private function applyBulkProductAttributeUpdate(
        Collection $products,
        array $attributes,
        callable $shouldSkip,
        callable $descriptionResolver,
    ): array {
        $targetIds = [];
        $auditEntries = [];
        $skipped = 0;

        foreach ($products as $product) {
            $this->authorize('update', $product);

            if ($shouldSkip($product)) {
                $skipped++;

                continue;
            }

            $oldValues = $product->toArray();
            $product->forceFill($attributes);
            $targetIds[] = $product->id;
            $auditEntries[] = [
                'action' => 'update',
                'description' => $descriptionResolver($product),
                'model' => $product,
                'old_values' => $oldValues,
                'new_values' => $product->toArray(),
            ];
        }

        if ($targetIds !== []) {
            DB::transaction(function () use ($targetIds, $attributes, $auditEntries): void {
                Product::query()
                    ->whereIn('id', $targetIds)
                    ->update([
                        ...$attributes,
                        'updated_at' => now(),
                    ]);

                AuditLogService::logBatch($auditEntries);
            });

            app(InventoryOptimizationCache::class)->invalidate();
        }

        return [count($targetIds), $skipped];
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function categoryOptions(?int $includeId = null): array
    {
        $options = $this->rememberOptionList(
            Category::OPTIONS_CACHE_KEY,
            function (): array {
                /** @var Collection<int, Category> $categories */
                $categories = Category::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name']);

                return $categories
                    ->map(fn (Category $category) => [
                        'id' => $category->id,
                        'name' => $category->name,
                    ])
                    ->values()
                    ->all();
            },
        );

        return $this->appendInactiveReferenceOption($options, Category::class, $includeId);
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function originOptions(?int $includeId = null): array
    {
        $options = $this->rememberOptionList(
            Origin::OPTIONS_CACHE_KEY,
            function (): array {
                /** @var Collection<int, Origin> $origins */
                $origins = Origin::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name']);

                return $origins
                    ->map(fn (Origin $origin) => [
                        'id' => $origin->id,
                        'name' => $origin->name,
                    ])
                    ->values()
                    ->all();
            },
        );

        return $this->appendInactiveReferenceOption($options, Origin::class, $includeId);
    }

    /**
     * @param  array<int, array{id: int, name: string}>  $options
     * @param  class-string  $modelClass
     * @return array<int, array{id: int, name: string}>
     */
    private function appendInactiveReferenceOption(array $options, string $modelClass, ?int $includeId): array
    {
        if ($includeId === null || collect($options)->contains('id', $includeId)) {
            return $options;
        }

        $record = $modelClass::query()->find($includeId);

        if ($record === null) {
            return $options;
        }

        $options[] = [
            'id' => (int) $record->id,
            'name' => $record->name.' [Inactive]',
        ];

        return $options;
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function supplierOptions(): array
    {
        return $this->rememberOptionList(
            Supplier::OPTIONS_CACHE_KEY,
            function (): array {
                /** @var Collection<int, Supplier> $suppliers */
                $suppliers = Supplier::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name']);

                return $suppliers
                    ->map(fn (Supplier $supplier) => [
                        'id' => $supplier->id,
                        'name' => $supplier->name,
                    ])
                    ->values()
                    ->all();
            },
        );
    }

    /**
     * @return array<int, array{id: int, name: string, abbreviation: string}>
     */
    private function unitOptions(?int $includeId = null): array
    {
        if ($includeId === null) {
            return Cache::remember(
                UnitOfMeasurement::OPTIONS_CACHE_KEY,
                now()->addMinutes(5),
                static function (): array {
                    /** @var Collection<int, UnitOfMeasurement> $units */
                    $units = UnitOfMeasurement::query()
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->get(['id', 'name', 'abbreviation']);

                    return $units
                        ->map(fn (UnitOfMeasurement $unit) => [
                            'id' => $unit->id,
                            'name' => $unit->name,
                            'abbreviation' => $unit->abbreviation,
                        ])
                        ->values()
                        ->all();
                },
            );
        }

        $query = UnitOfMeasurement::query()
            ->where(function ($query) use ($includeId): void {
                $query->where('is_active', true)
                    ->orWhere('id', $includeId);
            })
            ->orderBy('name');

        /** @var Collection<int, UnitOfMeasurement> $units */
        $units = $query->get(['id', 'name', 'abbreviation']);

        return $units
            ->map(fn (UnitOfMeasurement $unit) => [
                'id' => $unit->id,
                'name' => $unit->name,
                'abbreviation' => $unit->abbreviation,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  callable(): array<int, array{id: int, name: string}>  $resolver
     * @return array<int, array{id: int, name: string}>
     */
    private function rememberOptionList(string $cacheKey, callable $resolver): array
    {
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $this->normalizeOptionList($cached);
        }

        if ($cached instanceof Collection) {
            return $this->normalizeOptionList($cached->all());
        }

        if ($cached !== null) {
            Cache::forget($cacheKey);
        }

        /** @var array<int, array{id: int, name: string}> $fresh */
        $fresh = Cache::remember($cacheKey, now()->addDay(), $resolver);

        return $this->normalizeOptionList($fresh);
    }

    /**
     * @param  array<int, mixed>  $options
     * @return array<int, array{id: int, name: string}>
     */
    private function normalizeOptionList(array $options): array
    {
        return array_values(array_map(
            fn (mixed $option) => [
                'id' => (int) data_get($option, 'id'),
                'name' => (string) data_get($option, 'name'),
            ],
            $options,
        ));
    }
}
