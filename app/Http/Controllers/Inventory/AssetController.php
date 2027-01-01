<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\AssetReturnRequest;
use App\Models\Asset;
use App\Models\AssetLifecycleEvent;
use App\Models\AssetMaintenance;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\Position;
use App\Models\User;
use App\Services\Inventory\AssetLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class AssetController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Asset::class);
        $search = $request->string('search')->trim()->toString();
        $locationId = $request->integer('location_id') ?: null;
        $lifecycleStatus = $request->string('lifecycle_status')->trim()->toString();

        $assets = static fn (): LengthAwarePaginator => Asset::query()
            ->with(['product:id,name,sku', 'position:id,title,department_id', 'position.department:id,name', 'currentLocation:id,code,name'])
            ->when($search !== '', fn ($query) => $query->where(
                fn ($query) => $query->whereLike('tag_code', "%{$search}%")
                    ->orWhereLike('serial_number', "%{$search}%")
                    ->orWhereHas('product', fn ($query) => $query->whereLike('name', "%{$search}%")
                        ->orWhereLike('sku', "%{$search}%")
                        ->orWhereLike('variant', "%{$search}%")),
            ))
            ->when($locationId, fn ($query) => $query->where('current_location_id', $locationId))
            ->when($lifecycleStatus !== '', fn ($query) => $query->where('lifecycle_status', $lifecycleStatus))
            ->orderBy('tag_code')
            ->paginate(24)
            ->withQueryString();

        return Inertia::render('inventory/assets/Index', [
            'assets' => $assets,
            'filters' => ['search' => $search, 'location_id' => $locationId, 'lifecycle_status' => $lifecycleStatus],
            'locations' => fn () => Cache::remember(
                Location::OPTIONS_CACHE_KEY,
                now()->addMinutes(5),
                static fn () => Location::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            ),
        ]);
    }

    public function show(Asset $asset): Response
    {
        $this->authorize('view', $asset);

        return Inertia::render('inventory/assets/Show', [
            'asset' => fn (): Asset => $asset->load([
                'product:id,name,sku',
                'position:id,title,code,department_id',
                'position.department:id,name',
                'currentLocation:id,code,name,building,room',
                'maintenances' => fn ($query) => $query->with(['reporter:id,name', 'assignee:id,name'])->latest(),
                'transfers' => fn ($query) => $query->with(['fromLocation:id,code,name', 'toLocation:id,code,name', 'initiator:id,name', 'approver:id,name'])->latest(),
                'lifecycleEvents' => fn ($query) => $query->with(['initiator:id,name', 'approver:id,name'])->latest(),
                'attachments' => fn ($query) => $query->with('uploader:id,name')->latest(),
            ]),
            'locations' => fn () => Cache::remember(
                Location::OPTIONS_CACHE_KEY,
                now()->addMinutes(5),
                static fn () => Location::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            ),
            'positions' => fn () => Cache::remember(
                Position::OPTIONS_CACHE_KEY,
                now()->addMinutes(5),
                static fn () => Position::query()->where('is_active', true)->with('department:id,name')->orderBy('title')->get(['id', 'department_id', 'title', 'code']),
            ),
            'users' => fn () => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'can' => fn (): array => [
                'createMaintenance' => request()->user()->can('create', AssetMaintenance::class),
                'createTransfer' => request()->user()->can('create', AssetTransfer::class),
                'createLifecycle' => request()->user()->can('create', AssetLifecycleEvent::class),
                'returnAsset' => request()->user()->can('returnToStock', $asset),
            ],
        ]);
    }

    public function returnToStock(
        AssetReturnRequest $request,
        Asset $asset,
        AssetLifecycleService $lifecycle,
    ): RedirectResponse {
        $this->authorize('returnToStock', $asset);

        try {
            $lifecycle->returnToStock(
                $request->user(),
                $asset,
                $request->validated(),
                $request->ip(),
            );
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['return' => $exception->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Asset returned to stock.'),
        ]);

        return back();
    }
}
