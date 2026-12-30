<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FacilityGroup;
use App\Enums\LocationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LocationStoreRequest;
use App\Http\Requests\Admin\LocationUpdateRequest;
use App\Models\Department;
use App\Models\Location;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class LocationController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', Location::class);

        $locations = Location::query()
            ->with(['department:id,name', 'parent:id,code,name'])
            ->withCount(['assets', 'children'])
            ->orderBy('name')
            ->get();

        return Inertia::render('admin/Locations/Index', [
            'locations' => $locations,
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'parentLocations' => $locations
                ->where('is_active', true)
                ->map(fn (Location $location): array => [
                    'id' => $location->id,
                    'code' => $location->code,
                    'name' => $location->name,
                ])
                ->values(),
            'facilityGroups' => collect(FacilityGroup::cases())->map(fn (FacilityGroup $group) => [
                'value' => $group->value,
                'label' => $group->label(),
            ]),
            'locationTypes' => collect(LocationType::cases())->map(fn (LocationType $type) => [
                'value' => $type->value,
                'label' => $type->label(),
                'facility_groups' => array_map(fn (FacilityGroup $group): string => $group->value, $type->facilityGroups()),
            ]),
        ]);
    }

    public function store(LocationStoreRequest $request): RedirectResponse
    {
        $location = Location::create($request->validated());
        AuditLogService::logCreated($location);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Location added.')]);

        return back();
    }

    public function update(LocationUpdateRequest $request, Location $location): RedirectResponse
    {
        $oldValues = $location->toArray();
        $location->update($request->validated());
        AuditLogService::logUpdated($location, $oldValues);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Location updated.')]);

        return back();
    }

    public function destroy(Location $location): RedirectResponse
    {
        $this->authorize('update', $location);
        $oldValues = $location->toArray();
        $location->update(['is_active' => false]);
        AuditLogService::logUpdated($location, $oldValues, "Location {$location->code} deactivated.");
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Location deactivated. Its history is kept.')]);

        return back();
    }
}
