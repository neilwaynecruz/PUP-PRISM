<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Building2, MapPin, Pencil, RotateCcw, Search } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AdminCodeBadge from '@/components/admin/AdminCodeBadge.vue';
import AdminCountBadge from '@/components/admin/AdminCountBadge.vue';
import AdminStatusBadge from '@/components/admin/AdminStatusBadge.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { destroy, index, store, update } from '@/routes/admin/locations';

type Department = { id: number; name: string };
type SelectOption = { value: string; label: string };
type LocationTypeOption = SelectOption & { facility_groups: string[] };
type ParentLocation = { id: number; code: string; name: string };
type Location = {
    id: number;
    code: string;
    name: string;
    building: string | null;
    room: string | null;
    facility_group: string | null;
    location_type: string | null;
    parent_location_id: number | null;
    parent: ParentLocation | null;
    is_bookable: boolean;
    capacity: number | null;
    is_active: boolean;
    assets_count: number;
    department: Department | null;
};

const props = defineProps<{
    locations: Location[];
    departments: Department[];
    parentLocations: ParentLocation[];
    facilityGroups: SelectOption[];
    locationTypes: LocationTypeOption[];
}>();
defineOptions({
    name: 'AdminLocationsIndexPage',
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: index() },
            { title: 'Locations', href: index() },
        ],
    },
});

const searchQuery = ref('');
const departmentFilter = ref('');
const facilityGroupFilter = ref('');
const statusFilter = ref<'all' | 'active' | 'inactive'>('all');

const hasActiveFilters = computed(
    () =>
        searchQuery.value.trim() !== '' ||
        departmentFilter.value !== '' ||
        facilityGroupFilter.value !== '' ||
        statusFilter.value !== 'all',
);

const filteredLocations = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return props.locations.filter((location) => {
        if (statusFilter.value === 'active' && !location.is_active) {
            return false;
        }

        if (statusFilter.value === 'inactive' && location.is_active) {
            return false;
        }

        if (
            facilityGroupFilter.value !== '' &&
            (location.facility_group ?? '') !== facilityGroupFilter.value
        ) {
            return false;
        }

        if (
            departmentFilter.value === 'shared' &&
            location.department !== null
        ) {
            return false;
        }

        if (
            departmentFilter.value !== '' &&
            departmentFilter.value !== 'shared' &&
            String(location.department?.id ?? '') !== departmentFilter.value
        ) {
            return false;
        }

        if (!q) {
            return true;
        }

        return (
            location.code.toLowerCase().includes(q) ||
            location.name.toLowerCase().includes(q) ||
            (location.building ?? '').toLowerCase().includes(q) ||
            (location.room ?? '').toLowerCase().includes(q) ||
            (location.facility_group ?? '').toLowerCase().includes(q) ||
            (location.location_type ?? '').toLowerCase().includes(q) ||
            (location.department?.name ?? '').toLowerCase().includes(q)
        );
    });
});

function clearFilters(): void {
    searchQuery.value = '';
    departmentFilter.value = '';
    facilityGroupFilter.value = '';
    statusFilter.value = 'all';
}

/**
 * Room and facility types allowed under a facility group; every type when unclassified.
 */
function typesForGroup(group: string): LocationTypeOption[] {
    if (group === '') {
        return props.locationTypes;
    }

    return props.locationTypes.filter((option) =>
        option.facility_groups.includes(group),
    );
}

function optionLabel(options: SelectOption[], value: string | null): string {
    return (
        options.find((option) => option.value === value)?.label ??
        'Not specified'
    );
}

const form = useForm({
    department_id: '',
    parent_location_id: '',
    code: '',
    name: '',
    facility_group: '',
    location_type: '',
    building: '',
    room: '',
    is_bookable: false,
    capacity: '',
    is_active: true,
});

function submit(): void {
    form.post(store().url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

const editingLocation = ref<Location | null>(null);
const isEditOpen = ref(false);
const editForm = useForm({
    department_id: '',
    parent_location_id: '',
    code: '',
    name: '',
    facility_group: '',
    location_type: '',
    building: '',
    room: '',
    is_bookable: false,
    capacity: '',
    is_active: true,
});

const createTypeOptions = computed(() => typesForGroup(form.facility_group));
const editTypeOptions = computed(() => typesForGroup(editForm.facility_group));

// Changing the facility group clears a room type that does not belong to the new group.
watch(
    () => form.facility_group,
    (group) => {
        if (
            form.location_type !== '' &&
            !typesForGroup(group).some(
                (option) => option.value === form.location_type,
            )
        ) {
            form.location_type = '';
        }
    },
);
watch(
    () => editForm.facility_group,
    (group) => {
        if (
            editForm.location_type !== '' &&
            !typesForGroup(group).some(
                (option) => option.value === editForm.location_type,
            )
        ) {
            editForm.location_type = '';
        }
    },
);

function openEdit(location: Location): void {
    editingLocation.value = location;
    editForm.clearErrors();
    editForm.department_id = location.department?.id
        ? String(location.department.id)
        : '';
    editForm.parent_location_id = location.parent_location_id
        ? String(location.parent_location_id)
        : '';
    editForm.code = location.code;
    editForm.name = location.name;
    editForm.facility_group = location.facility_group ?? '';
    editForm.location_type = location.location_type ?? '';
    editForm.building = location.building ?? '';
    editForm.room = location.room ?? '';
    editForm.is_bookable = location.is_bookable;
    editForm.capacity = location.capacity ? String(location.capacity) : '';
    editForm.is_active = location.is_active;
    isEditOpen.value = true;
}

function submitEdit(): void {
    if (!editingLocation.value) {
        return;
    }

    editForm
        .transform((data) => ({
            ...data,
            department_id: data.department_id
                ? Number(data.department_id)
                : null,
            parent_location_id: data.parent_location_id
                ? Number(data.parent_location_id)
                : null,
            building: data.building.trim() || null,
            room: data.room.trim() || null,
            capacity: data.capacity ? Number(data.capacity) : null,
        }))
        .put(update(editingLocation.value.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                isEditOpen.value = false;
                editingLocation.value = null;
            },
        });
}

const confirmLocationDialog = ref<{
    open: boolean;
    mode: 'reactivate' | 'deactivate' | null;
    location: Location | null;
    title: string;
    description: string;
    confirmLabel: string;
}>({
    open: false,
    mode: null,
    location: null,
    title: '',
    description: '',
    confirmLabel: 'Confirm',
});

function executeLocationStatusUpdate(location: Location): void {
    router.put(
        update(location.id).url,
        {
            department_id: location.department?.id ?? null,
            parent_location_id: location.parent_location_id,
            code: location.code,
            name: location.name,
            facility_group: location.facility_group,
            location_type: location.location_type,
            building: location.building,
            room: location.room,
            is_bookable: location.is_bookable,
            capacity: location.capacity,
            is_active: !location.is_active,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                confirmLocationDialog.value.open = false;
                confirmLocationDialog.value.location = null;
            },
        },
    );
}

function toggle(location: Location): void {
    if (!location.is_active) {
        confirmLocationDialog.value = {
            open: true,
            mode: 'reactivate',
            location,
            title: 'Activate this location?',
            description: `People will be able to select ${location.name} again for new transfers, counts, and bookings.`,
            confirmLabel: 'Activate',
        };

        return;
    }

    executeLocationStatusUpdate(location);
}

function deactivate(location: Location): void {
    confirmLocationDialog.value = {
        open: true,
        mode: 'deactivate',
        location,
        title: 'Deactivate this location?',
        description: `People will no longer be able to select ${location.name} for new transfers, counts, and bookings. Its history is kept, and you can activate it again later.`,
        confirmLabel: 'Deactivate',
    };
}

function executeConfirmedLocationAction(): void {
    const location = confirmLocationDialog.value.location;
    const mode = confirmLocationDialog.value.mode;

    if (!location || !mode) {
        return;
    }

    if (mode === 'reactivate') {
        executeLocationStatusUpdate(location);

        return;
    }

    router.delete(destroy(location.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            confirmLocationDialog.value.open = false;
            confirmLocationDialog.value.location = null;
        },
    });
}
</script>

<template>
    <Head title="Locations" />
    <div
        class="prism-page @container/locations"
        data-testid="admin-locations-index-page"
    >
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Locations"
                description="Manage the buildings, rooms, offices, and storage areas on campus where assets are kept or used."
            />
            <div
                class="flex w-fit shrink-0 items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-1.5 text-xs whitespace-nowrap text-muted-foreground tabular-nums shadow-2xs"
            >
                <MapPin aria-hidden="true" class="size-3.5 text-primary" />
                <span>Showing</span>
                <strong class="font-semibold text-foreground">{{
                    filteredLocations.length
                }}</strong>
                <span>of {{ locations.length }}</span>
            </div>
        </div>

        <form
            class="prism-panel prism-panel-body grid grid-cols-1 gap-4 @min-[28rem]/locations:grid-cols-2 @min-[56rem]/locations:grid-cols-4"
            @submit.prevent="submit"
        >
            <h2 class="prism-section-title col-span-full">Add a location</h2>
            <label
                class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                >Location code<input
                    v-model="form.code"
                    name="location_code"
                    autocomplete="off"
                    required
                    placeholder="For example, MAIN-STOCK"
                    class="prism-field font-normal" /><InputError
                    :message="form.errors.code"
            /></label>
            <label
                class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                >Name<input
                    v-model="form.name"
                    name="location_name"
                    autocomplete="off"
                    required
                    placeholder="For example, Main supply room"
                    class="prism-field font-normal" /><InputError
                    :message="form.errors.name"
            /></label>
            <label
                class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                >Building (optional)<input
                    v-model="form.building"
                    name="location_building"
                    autocomplete="off"
                    placeholder="For example, Main building"
                    class="prism-field font-normal" /><InputError
                    :message="form.errors.building"
            /></label>
            <label
                class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                >Room (optional)<input
                    v-model="form.room"
                    name="location_room"
                    autocomplete="off"
                    placeholder="For example, Room 101"
                    class="prism-field font-normal" /><InputError
                    :message="form.errors.room"
            /></label>
            <label
                class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                >Facility group (optional)<select
                    v-model="form.facility_group"
                    name="location_facility_group"
                    class="prism-field font-normal"
                >
                    <option value="">Select a facility group</option>
                    <option
                        v-for="option in facilityGroups"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option></select
                ><InputError :message="form.errors.facility_group"
            /></label>
            <label
                class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                >Location type (optional)<select
                    v-model="form.location_type"
                    name="location_type"
                    class="prism-field font-normal"
                >
                    <option value="">Select a location type</option>
                    <option
                        v-for="option in createTypeOptions"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option></select
                ><InputError :message="form.errors.location_type"
            /></label>
            <label
                class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                >Located inside (optional)<select
                    v-model="form.parent_location_id"
                    name="location_parent"
                    class="prism-field font-normal"
                >
                    <option value="">None</option>
                    <option
                        v-for="location in parentLocations"
                        :key="location.id"
                        :value="String(location.id)"
                    >
                        {{ location.code }} — {{ location.name }}
                    </option></select
                ><InputError :message="form.errors.parent_location_id"
            /></label>
            <label
                class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                >Department (optional)<select
                    v-model="form.department_id"
                    name="location_department"
                    autocomplete="off"
                    class="prism-field font-normal"
                >
                    <option value="">Shared or none</option>
                    <option
                        v-for="department in departments"
                        :key="department.id"
                        :value="String(department.id)"
                    >
                        {{ department.name }}
                    </option></select
                ><InputError :message="form.errors.department_id"
            /></label>
            <label
                class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                >Capacity (optional)<input
                    v-model="form.capacity"
                    name="location_capacity"
                    type="number"
                    min="1"
                    inputmode="numeric"
                    placeholder="Number of people"
                    class="prism-field font-normal" /><InputError
                    :message="form.errors.capacity"
            /></label>
            <label
                class="flex min-h-11 cursor-pointer items-center gap-2.5 self-end rounded-lg border border-border bg-muted/30 px-3 py-2 text-sm font-medium sm:min-h-9"
                ><input
                    v-model="form.is_bookable"
                    type="checkbox"
                    class="size-4 shrink-0 accent-primary"
                />Available for booking</label
            >
            <div class="col-span-full flex flex-col sm:flex-row sm:justify-end">
                <Button type="submit" :disabled="form.processing">{{
                    form.processing ? 'Saving…' : 'Add location'
                }}</Button>
            </div>
        </form>

        <!-- Search and filter bar -->
        <div
            class="prism-panel grid grid-cols-1 gap-3 p-4 @min-[28rem]/locations:grid-cols-2 @min-[64rem]/locations:grid-cols-[minmax(18rem,1.5fr)_repeat(3,minmax(0,1fr))]"
        >
            <div
                class="relative min-w-0 @min-[28rem]/locations:col-span-2 @min-[64rem]/locations:col-span-1"
            >
                <Search
                    aria-hidden="true"
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="searchQuery"
                    name="locations_search"
                    aria-label="Search locations"
                    autocomplete="off"
                    placeholder="Search by code, name, or building"
                    class="pl-9"
                />
            </div>
            <select
                v-model="departmentFilter"
                name="locations_department_filter"
                aria-label="Filter by department"
                class="prism-field"
            >
                <option value="">All departments</option>
                <option value="shared">Shared locations only</option>
                <option
                    v-for="department in departments"
                    :key="department.id"
                    :value="String(department.id)"
                >
                    {{ department.name }}
                </option>
            </select>
            <select
                v-model="facilityGroupFilter"
                name="locations_facility_group_filter"
                aria-label="Filter by facility group"
                class="prism-field"
            >
                <option value="">All facility groups</option>
                <option
                    v-for="group in facilityGroups"
                    :key="group.value"
                    :value="group.value"
                >
                    {{ group.label }}
                </option>
            </select>
            <select
                v-model="statusFilter"
                name="locations_status_filter"
                aria-label="Filter locations by status"
                class="prism-field"
            >
                <option value="all">All statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
            <Button
                v-if="hasActiveFilters"
                type="button"
                variant="ghost"
                class="sm:justify-self-start @min-[64rem]/locations:col-span-full @min-[64rem]/locations:justify-self-end"
                @click="clearFilters"
            >
                <RotateCcw aria-hidden="true" class="size-4" />
                Clear filters
            </Button>
        </div>

        <div
            v-if="filteredLocations.length"
            class="grid grid-cols-1 gap-4 @min-[40rem]/locations:grid-cols-2 @min-[62rem]/locations:grid-cols-3"
        >
            <article
                v-for="location in filteredLocations"
                :key="location.id"
                class="prism-panel flex flex-col justify-between p-4 transition-colors hover:border-primary/35 sm:p-5"
            >
                <div class="min-w-0">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-start gap-3">
                            <span
                                class="prism-icon-box hidden border-primary/15 bg-primary/10 sm:flex"
                                ><Building2 aria-hidden="true" class="size-5"
                            /></span>
                            <div class="min-w-0 space-y-1">
                                <AdminCodeBadge :value="location.code" />
                                <h2
                                    class="font-semibold wrap-break-word text-foreground"
                                >
                                    {{ location.name }}
                                </h2>
                            </div>
                        </div>
                        <AdminStatusBadge :active="location.is_active" />
                    </div>
                    <dl
                        class="mt-4 grid grid-cols-2 gap-3 text-sm wrap-break-word [&>div]:min-w-0"
                    >
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Building and room
                            </dt>
                            <dd class="mt-0.5 font-medium text-foreground">
                                {{
                                    [location.building, location.room]
                                        .filter(Boolean)
                                        .join(' · ') || 'Not specified'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Assets
                            </dt>
                            <dd class="mt-0.5">
                                <AdminCountBadge
                                    :value="location.assets_count"
                                />
                            </dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="text-xs text-muted-foreground">
                                Department
                            </dt>
                            <dd class="mt-0.5 text-foreground">
                                {{
                                    location.department?.name ??
                                    'Shared location'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Group and type
                            </dt>
                            <dd class="mt-0.5 text-foreground">
                                {{
                                    [
                                        location.facility_group
                                            ? optionLabel(
                                                  facilityGroups,
                                                  location.facility_group,
                                              )
                                            : '',
                                        location.location_type
                                            ? optionLabel(
                                                  locationTypes,
                                                  location.location_type,
                                              )
                                            : '',
                                    ]
                                        .filter(Boolean)
                                        .join(' · ') || 'Not specified'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Booking
                            </dt>
                            <dd class="mt-0.5 text-foreground tabular-nums">
                                {{
                                    location.is_bookable
                                        ? `Available${location.capacity ? ` · Capacity: ${location.capacity}` : ''}`
                                        : 'Not available'
                                }}
                            </dd>
                        </div>
                    </dl>
                </div>
                <div
                    class="mt-4 grid grid-cols-2 gap-2 border-t border-border pt-4 sm:flex sm:flex-wrap sm:items-center sm:justify-end"
                >
                    <Button
                        type="button"
                        variant="outline"
                        @click="openEdit(location)"
                        ><Pencil
                            aria-hidden="true"
                            class="size-4"
                        />Edit</Button
                    >
                    <Button
                        v-if="!location.is_active"
                        variant="outline"
                        @click="toggle(location)"
                        >Activate</Button
                    >
                    <Button
                        v-else
                        variant="destructive"
                        @click="deactivate(location)"
                        >Deactivate</Button
                    >
                </div>
            </article>
        </div>
        <div
            v-else
            class="rounded-xl border border-dashed border-border px-4 py-10 text-center"
        >
            <MapPin
                aria-hidden="true"
                class="mx-auto size-9 text-muted-foreground"
            />
            <h2 class="prism-section-title mt-3">
                {{
                    hasActiveFilters
                        ? 'No matching locations'
                        : 'No locations yet'
                }}
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                {{
                    hasActiveFilters
                        ? 'Try a different search or clear your filters.'
                        : 'Use the form above to add your first location.'
                }}
            </p>
        </div>

        <Dialog v-model:open="isEditOpen">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Edit location</DialogTitle>
                    <DialogDescription
                        >Update the details of this location. Existing asset and
                        transfer records stay linked to it.</DialogDescription
                    >
                </DialogHeader>
                <form
                    class="grid min-w-0 grid-cols-1 gap-4"
                    @submit.prevent="submitEdit"
                >
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label
                            class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                            >Location code<input
                                v-model="editForm.code"
                                name="edit_location_code"
                                autocomplete="off"
                                required
                                class="prism-field font-normal" /><InputError
                                :message="editForm.errors.code" /></label
                        ><label
                            class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                            >Name<input
                                v-model="editForm.name"
                                name="edit_location_name"
                                autocomplete="off"
                                required
                                class="prism-field font-normal" /><InputError
                                :message="editForm.errors.name"
                        /></label>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label
                            class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                            >Building (optional)<input
                                v-model="editForm.building"
                                name="edit_location_building"
                                autocomplete="off"
                                class="prism-field font-normal" /><InputError
                                :message="editForm.errors.building" /></label
                        ><label
                            class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                            >Room (optional)<input
                                v-model="editForm.room"
                                name="edit_location_room"
                                autocomplete="off"
                                class="prism-field font-normal" /><InputError
                                :message="editForm.errors.room"
                        /></label>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label
                            class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                            >Facility group (optional)<select
                                v-model="editForm.facility_group"
                                name="edit_location_facility_group"
                                class="prism-field font-normal"
                            >
                                <option value="">
                                    Select a facility group
                                </option>
                                <option
                                    v-for="option in facilityGroups"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </option></select
                            ><InputError
                                :message="
                                    editForm.errors.facility_group
                                " /></label
                        ><label
                            class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                            >Location type (optional)<select
                                v-model="editForm.location_type"
                                name="edit_location_type"
                                class="prism-field font-normal"
                            >
                                <option value="">Select a location type</option>
                                <option
                                    v-for="option in editTypeOptions"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </option></select
                            ><InputError
                                :message="editForm.errors.location_type"
                        /></label>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label
                            class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                            >Located inside (optional)<select
                                v-model="editForm.parent_location_id"
                                name="edit_location_parent"
                                class="prism-field font-normal"
                            >
                                <option value="">None</option>
                                <option
                                    v-for="parent in parentLocations.filter(
                                        (candidate) =>
                                            candidate.id !==
                                            editingLocation?.id,
                                    )"
                                    :key="parent.id"
                                    :value="String(parent.id)"
                                >
                                    {{ parent.code }} — {{ parent.name }}
                                </option></select
                            ><InputError
                                :message="
                                    editForm.errors.parent_location_id
                                " /></label
                        ><label
                            class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                            >Capacity (optional)<input
                                v-model="editForm.capacity"
                                name="edit_location_capacity"
                                type="number"
                                min="1"
                                inputmode="numeric"
                                placeholder="Number of people"
                                class="prism-field font-normal" /><InputError
                                :message="editForm.errors.capacity"
                        /></label>
                    </div>
                    <label
                        class="grid min-w-0 content-start gap-1.5 text-sm font-medium"
                        >Department (optional)<select
                            v-model="editForm.department_id"
                            name="edit_location_department"
                            class="prism-field font-normal"
                        >
                            <option value="">Shared or none</option>
                            <option
                                v-for="department in departments"
                                :key="department.id"
                                :value="String(department.id)"
                            >
                                {{ department.name }}
                            </option></select
                        ><InputError :message="editForm.errors.department_id"
                    /></label>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label
                            class="flex min-h-11 cursor-pointer items-center gap-2.5 self-end rounded-lg border border-border bg-muted/30 px-3 py-2 text-sm font-medium sm:min-h-9"
                            ><input
                                v-model="editForm.is_active"
                                type="checkbox"
                                class="size-4 shrink-0 accent-primary"
                            />Active</label
                        ><label
                            class="flex min-h-11 cursor-pointer items-center gap-2.5 self-end rounded-lg border border-border bg-muted/30 px-3 py-2 text-sm font-medium sm:min-h-9"
                            ><input
                                v-model="editForm.is_bookable"
                                type="checkbox"
                                class="size-4 shrink-0 accent-primary"
                            />Available for booking</label
                        >
                    </div>
                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="isEditOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="editForm.processing">{{
                            editForm.processing ? 'Saving…' : 'Save changes'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="confirmLocationDialog.open">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ confirmLocationDialog.title }}</DialogTitle>
                    <DialogDescription class="wrap-break-word">{{
                        confirmLocationDialog.description
                    }}</DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="confirmLocationDialog.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="button"
                        data-testid="confirm-location-action-button"
                        :variant="
                            confirmLocationDialog.mode === 'deactivate'
                                ? 'destructive'
                                : 'default'
                        "
                        @click="executeConfirmedLocationAction"
                        >{{ confirmLocationDialog.confirmLabel }}</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
