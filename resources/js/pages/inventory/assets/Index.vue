<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Activity,
    Boxes,
    MapPin,
    PackageSearch,
    RotateCcw,
    ScanText,
    Search,
    SlidersHorizontal,
    Tag,
} from 'lucide-vue-next';
import {
    computed,
    defineAsyncComponent,
    onBeforeUnmount,
    ref,
    shallowRef,
    watch,
} from 'vue';
import type { Component } from 'vue';
import AdminCodeBadge from '@/components/admin/AdminCodeBadge.vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { shouldApplyDebouncedVisit } from '@/lib/inertiaNavigation';
import { statusLabel } from '@/lib/statusLabels';
import { index, show } from '@/routes/inventory/assets';

const QrScannerDialog = defineAsyncComponent(
    () => import('@/components/inventory/QrScannerDialog.vue'),
);

type Location = { id: number; code: string; name: string };
type Asset = {
    id: number;
    tag_code: string;
    serial_number: string | null;
    status: string;
    lifecycle_status: string;
    condition_status: string;
    product: { name: string; sku: string } | null;
    position: { title: string; department: { name: string } | null } | null;
    current_location: Location | null;
};
type PageLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    assets: { data: Asset[]; links: PageLink[]; total: number };
    filters: {
        search: string;
        location_id: number | null;
        lifecycle_status: string;
    };
    locations: Location[];
}>();

defineOptions({
    name: 'InventoryAssetIndexPage',
    layout: { breadcrumbs: [{ title: 'Assets', href: index() }] },
});

const search = ref(props.filters.search ?? '');
const lookupWorkflow = ref<'maintenance' | 'transfer' | ''>('');
const ocrComponent = shallowRef<Component | null>(null);
const ocrOpen = ref(false);
const ocrLoading = ref(false);
const ocrLoadError = ref('');
const ocrTrigger = ref<InstanceType<typeof Button> | null>(null);
let activeOcrTrigger: HTMLElement | null = null;

async function openOcr(event?: MouseEvent): Promise<void> {
    if (ocrLoading.value) {
        return;
    }

    ocrLoading.value = true;
    activeOcrTrigger =
        event?.currentTarget instanceof HTMLElement
            ? event.currentTarget
            : null;
    ocrLoadError.value = '';

    try {
        ocrComponent.value ??= (
            await import('@/components/inventory/AssetOcrDialog.vue')
        ).default;
        ocrOpen.value = true;
    } catch {
        ocrLoadError.value =
            "We couldn't open the text scanner. Check your connection and reload the page, or search for the asset below.";
    } finally {
        ocrLoading.value = false;
    }
}

function restoreOcrFocus(): void {
    (activeOcrTrigger ?? ocrTrigger.value?.$el)?.focus();
}

function searchIdentifier(value: string): void {
    locationId.value = '';
    lifecycleStatus.value = '';
    search.value = value.trim();
}
const locationId = ref(
    props.filters.location_id ? String(props.filters.location_id) : '',
);
const lifecycleStatus = ref(props.filters.lifecycle_status ?? '');

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        locationId.value !== '' ||
        lifecycleStatus.value !== '',
);

function resetFilters(): void {
    search.value = '';
    locationId.value = '';
    lifecycleStatus.value = '';
}

let timer: number | undefined;

function cancelPendingSearch(): void {
    window.clearTimeout(timer);
}

watch([search, locationId, lifecycleStatus], () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(() => {
        if (!shouldApplyDebouncedVisit('/inventory/assets')) {
            return;
        }

        router.get(
            index().url,
            {
                search: search.value || undefined,
                location_id: locationId.value || undefined,
                lifecycle_status: lifecycleStatus.value || undefined,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }, 250);
});

onBeforeUnmount(() => window.clearTimeout(timer));

function lifecycleTone(value: string): string {
    if (['active', 'serviceable', 'Available'].includes(value)) {
        return 'border-status-success/25 bg-status-success/10 text-status-success';
    }

    if (['retired', 'Unserviceable'].includes(value)) {
        return 'border-status-warning/25 bg-status-warning/10 text-status-warning';
    }

    return 'border-status-danger/25 bg-status-danger/10 text-status-danger';
}

function statusTone(value: string): string {
    if (
        ['serviceable', 'available', 'active', 'operational'].includes(
            value.toLowerCase(),
        )
    ) {
        return 'border-status-success/25 bg-status-success/10 text-status-success';
    }

    if (['in_use', 'assigned', 'checked_out'].includes(value.toLowerCase())) {
        return 'border-status-info/25 bg-status-info/10 text-status-info';
    }

    if (
        ['maintenance', 'under_repair', 'unserviceable'].includes(
            value.toLowerCase(),
        )
    ) {
        return 'border-status-warning/25 bg-status-warning/10 text-status-warning';
    }

    return 'border-border bg-muted/60 text-muted-foreground';
}
</script>

<template>
    <Head title="Assets" />
    <div class="prism-page" data-testid="assets-index-page">
        <!-- Header -->
        <div class="prism-page-header">
            <div class="min-w-0 space-y-3">
                <Heading
                    variant="small"
                    title="Assets"
                    description="Find campus property and see where it is, who is responsible for it, and its maintenance history."
                />
                <div
                    class="prism-pill border-border bg-muted/40 text-muted-foreground"
                >
                    <Boxes aria-hidden="true" class="size-3.5 text-primary" />
                    <span>Total assets:</span>
                    <strong
                        class="font-semibold text-foreground tabular-nums"
                        >{{ assets.total }}</strong
                    >
                </div>
            </div>

            <div class="prism-actions">
                <Button
                    ref="ocrTrigger"
                    variant="outline"
                    class="h-auto whitespace-normal"
                    :disabled="ocrLoading"
                    :aria-busy="ocrLoading"
                    @click="
                        lookupWorkflow = '';
                        openOcr($event);
                    "
                    ><ScanText aria-hidden="true" class="size-4" />{{
                        ocrLoading ? 'Opening scanner…' : 'Scan text from label'
                    }}</Button
                >
                <QrScannerDialog
                    button-label="Scan QR code"
                    title="Scan QR code"
                    @scanned="searchIdentifier"
                />
                <Button
                    type="button"
                    variant="outline"
                    class="h-auto whitespace-normal"
                    :disabled="ocrLoading"
                    :aria-busy="ocrLoading"
                    @click="
                        lookupWorkflow = 'maintenance';
                        openOcr($event);
                    "
                    >Scan tag for maintenance</Button
                >
                <Button
                    type="button"
                    variant="outline"
                    class="h-auto whitespace-normal"
                    :disabled="ocrLoading"
                    :aria-busy="ocrLoading"
                    @click="
                        lookupWorkflow = 'transfer';
                        openOcr($event);
                    "
                    >Scan tag for transfer</Button
                >
            </div>
        </div>

        <p
            v-if="ocrLoadError"
            role="alert"
            class="rounded-lg border border-destructive/30 bg-card p-3 text-sm text-destructive"
        >
            {{ ocrLoadError }}
        </p>

        <!-- Filter Bar -->
        <p
            v-if="lookupWorkflow"
            role="status"
            class="rounded-lg border border-border bg-card p-3 text-sm text-muted-foreground"
        >
            Select the correct asset below to go to its
            {{
                lookupWorkflow === 'maintenance'
                    ? 'maintenance and repairs'
                    : 'location transfers'
            }}. Nothing changes until you submit a request.
        </p>
        <div class="prism-panel prism-panel-body">
            <div
                class="mb-4 flex min-h-11 flex-wrap items-center justify-between gap-2 sm:min-h-8"
            >
                <div
                    class="flex min-w-0 items-center gap-2 text-sm font-semibold text-foreground"
                >
                    <SlidersHorizontal
                        aria-hidden="true"
                        class="size-4 shrink-0 text-primary"
                    />
                    <span>Search and filters</span>
                    <span
                        v-if="hasActiveFilters"
                        class="prism-pill border-primary/20 bg-primary/10 text-primary"
                    >
                        Active
                    </span>
                </div>

                <Button
                    v-if="hasActiveFilters"
                    variant="ghost"
                    size="sm"
                    class="text-muted-foreground hover:text-foreground"
                    @click="resetFilters"
                >
                    <RotateCcw aria-hidden="true" class="size-3.5" />
                    Clear filters
                </Button>
            </div>

            <fieldset
                class="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]"
            >
                <legend class="sr-only">Filter assets</legend>
                <div class="grid min-w-0 gap-1.5 sm:col-span-2 lg:col-span-1">
                    <label
                        for="asset-search"
                        class="text-sm font-medium text-foreground"
                    >
                        Search assets
                    </label>
                    <div class="relative">
                        <Search
                            aria-hidden="true"
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="asset-search"
                            v-model="search"
                            placeholder="Search by asset tag, serial number, or product"
                            autocomplete="off"
                            class="rounded-lg pl-9"
                        />
                    </div>
                </div>

                <div class="grid min-w-0 gap-1.5">
                    <label
                        for="asset-location"
                        class="text-sm font-medium text-foreground"
                    >
                        Location
                    </label>
                    <div class="relative">
                        <MapPin
                            aria-hidden="true"
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <select
                            id="asset-location"
                            v-model="locationId"
                            class="prism-field truncate pl-9"
                        >
                            <option value="">All locations</option>
                            <option
                                v-for="location in locations"
                                :key="location.id"
                                :value="String(location.id)"
                            >
                                {{ location.code }} — {{ location.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <div class="grid min-w-0 gap-1.5">
                    <label
                        for="asset-lifecycle"
                        class="text-sm font-medium text-foreground"
                    >
                        Service status
                    </label>
                    <div class="relative">
                        <Activity
                            aria-hidden="true"
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <select
                            id="asset-lifecycle"
                            v-model="lifecycleStatus"
                            class="prism-field truncate pl-9"
                        >
                            <option value="">All statuses</option>
                            <option value="active">Active</option>
                            <option value="retired">Retired</option>
                            <option value="disposed">Disposed</option>
                        </select>
                    </div>
                </div>
            </fieldset>
        </div>

        <!-- Asset Cards Grid -->
        <div
            v-if="assets.data.length"
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3"
        >
            <Link
                v-for="asset in assets.data"
                :key="asset.id"
                :href="
                    lookupWorkflow
                        ? `${show.url(asset.id)}#${lookupWorkflow === 'maintenance' ? 'maintenance-title' : 'transfer-title'}`
                        : show(asset.id)
                "
                @click="cancelPendingSearch"
                class="group prism-panel flex flex-col justify-between p-4 transition duration-200 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-card-hover focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:hover:translate-y-0 sm:p-5"
            >
                <div class="min-w-0">
                    <!-- Top row: Asset tag and service status -->
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <AdminCodeBadge
                            :value="asset.tag_code"
                            class="max-w-full text-left break-all"
                        />
                        <span
                            class="prism-pill"
                            :class="lifecycleTone(asset.lifecycle_status)"
                        >
                            <span class="size-1.5 rounded-full bg-current" />
                            {{ statusLabel(asset.lifecycle_status) }}
                        </span>
                    </div>

                    <!-- Product identity -->
                    <div class="mt-3">
                        <h2
                            class="line-clamp-2 text-sm font-semibold wrap-break-word text-foreground transition-colors group-hover:text-primary"
                            :title="asset.product?.name"
                        >
                            {{ asset.product?.name ?? 'Product unavailable' }}
                        </h2>
                        <p
                            v-if="asset.product"
                            class="mt-1 flex items-center gap-1 font-mono text-xs text-muted-foreground"
                        >
                            <Tag aria-hidden="true" class="size-3 shrink-0" />
                            <span class="sr-only">Product code:</span>
                            <span class="min-w-0 break-all">{{
                                asset.product.sku
                            }}</span>
                        </p>
                        <p
                            v-if="asset.serial_number"
                            class="mt-1 text-xs wrap-break-word text-muted-foreground"
                        >
                            Serial number:
                            <span class="font-mono">{{
                                asset.serial_number
                            }}</span>
                        </p>
                    </div>

                    <!-- Location and assignment -->
                    <div
                        class="mt-4 flex items-start gap-2.5 rounded-lg border border-border bg-muted/30 p-3 text-xs text-foreground"
                    >
                        <MapPin
                            aria-hidden="true"
                            class="mt-0.5 size-3.5 shrink-0 text-primary"
                        />
                        <div class="min-w-0 flex-1">
                            <strong
                                class="block truncate font-medium text-foreground"
                                :title="asset.current_location?.name"
                            >
                                {{
                                    asset.current_location?.name ??
                                    'No location recorded'
                                }}
                            </strong>
                            <span
                                v-if="asset.position"
                                class="mt-0.5 block truncate text-muted-foreground"
                                :title="asset.position.title"
                            >
                                Assigned to: {{ asset.position.title }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Footer status tags -->
                <div
                    class="mt-4 flex flex-wrap items-center gap-1.5 border-t border-border pt-3"
                >
                    <span class="prism-pill" :class="statusTone(asset.status)">
                        {{ statusLabel(asset.status) }}
                    </span>
                    <span
                        v-if="
                            statusLabel(asset.condition_status) !==
                            statusLabel(asset.status)
                        "
                        class="prism-pill border-border bg-muted/40 text-muted-foreground"
                    >
                        {{ statusLabel(asset.condition_status) }}
                    </span>
                </div>
            </Link>
        </div>

        <!-- Empty state -->
        <div
            v-else
            class="prism-panel flex flex-col items-center justify-center border-dashed px-4 py-10 text-center sm:px-6 sm:py-12"
        >
            <div class="prism-icon-box">
                <PackageSearch aria-hidden="true" class="size-5" />
            </div>
            <h2 class="prism-section-title mt-4">
                {{ hasActiveFilters ? 'No matching assets' : 'No assets yet' }}
            </h2>
            <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                {{
                    hasActiveFilters
                        ? 'Try a different search or clear your filters.'
                        : 'Assets appear here after they are recorded in Receiving.'
                }}
            </p>
            <Button
                v-if="hasActiveFilters"
                variant="outline"
                class="mt-4 w-full sm:w-auto"
                @click="resetFilters"
            >
                <RotateCcw aria-hidden="true" class="size-4" />
                Clear filters
            </Button>
        </div>

        <AdminPagination :links="assets.links" />
        <component
            :is="ocrComponent"
            v-if="ocrComponent"
            v-model:open="ocrOpen"
            @search="searchIdentifier"
            @closed="restoreOcrFocus"
        />
    </div>
</template>
