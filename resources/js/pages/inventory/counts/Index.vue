<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    Calendar,
    ClipboardCheck,
    Compass,
    Info,
    MapPin,
    Plus,
    ScanLine,
    User,
} from 'lucide-vue-next';
import { computed, defineAsyncComponent, ref } from 'vue';
import AdminCodeBadge from '@/components/admin/AdminCodeBadge.vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDisplayDate } from '@/lib/dateFormatting';
import { statusLabel } from '@/lib/statusLabels';
import { index, show, store } from '@/routes/inventory/counts';

const QrScannerDialog = defineAsyncComponent(
    () => import('@/components/inventory/QrScannerDialog.vue'),
);

type Person = { id: number; name: string; email: string };
type Location = { id: number; code: string; name: string };
type Product = { id: number; sku: string; name: string; countable_qty: number };
type Asset = {
    id: number;
    tag_code: string;
    status: string;
    product: { name: string } | null;
    current_location: Location | null;
};
type Session = {
    id: number;
    reference_no: string;
    scope: string;
    counting_date: string;
    status: string;
    lines_count: number;
    counted_lines_count: number;
    discrepancy_lines_count: number;
    location: Location | null;
    creator: { name: string };
    assigned_user: { name: string };
};
type PageLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    sessions: { data: Session[]; links: PageLink[] };
    products: Product[];
    assets: Asset[];
    locations: Location[];
    users: Person[];
}>();

function todayInManila(): string {
    const parts = new Intl.DateTimeFormat('en-US', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        timeZone: 'Asia/Manila',
    }).formatToParts();
    const values = Object.fromEntries(
        parts.map((part) => [part.type, part.value]),
    );

    return `${values.year}-${values.month}-${values.day}`;
}

defineOptions({
    name: 'InventoryCountIndexPage',
    layout: {
        breadcrumbs: [{ title: 'Physical counts', href: index() }],
    },
});

const form = useForm({
    counting_date: todayInManila(),
    scope: '',
    location_id: '',
    assigned_to: '',
    product_ids: [] as number[],
    asset_ids: [] as number[],
    remarks: '',
});
const productSearch = ref('');
const assetSearch = ref('');
const scanFeedback = ref('');

const filteredProducts = computed(() => {
    const query = productSearch.value.trim().toLocaleLowerCase();

    return props.products.filter((product) =>
        query === ''
            ? true
            : `${product.sku} ${product.name}`
                  .toLocaleLowerCase()
                  .includes(query),
    );
});

const filteredAssets = computed(() => {
    const query = assetSearch.value.trim().toLocaleLowerCase();

    return props.assets.filter((asset) => {
        const matchesLocation =
            form.location_id === '' ||
            asset.current_location?.id === Number(form.location_id);
        const matchesSearch =
            query === '' ||
            `${asset.tag_code} ${asset.product?.name ?? ''}`
                .toLocaleLowerCase()
                .includes(query);

        return matchesLocation && matchesSearch;
    });
});

function submit(): void {
    form.post(store().url, { preserveScroll: true });
}

function selectScannedItem(value: string): void {
    const scannedValue = value.trim().toLocaleLowerCase();
    const asset = props.assets.find(
        (candidate) => candidate.tag_code.toLocaleLowerCase() === scannedValue,
    );

    if (asset) {
        if (
            form.location_id !== '' &&
            asset.current_location?.id !== Number(form.location_id)
        ) {
            scanFeedback.value = `${asset.tag_code} is at another location, so it was not selected.`;

            return;
        }

        if (!form.asset_ids.includes(asset.id)) {
            form.asset_ids.push(asset.id);
        }

        scanFeedback.value = `${asset.tag_code} added to this count.`;

        return;
    }

    const product = props.products.find(
        (candidate) => candidate.sku.toLocaleLowerCase() === scannedValue,
    );

    if (product) {
        if (!form.product_ids.includes(product.id)) {
            form.product_ids.push(product.id);
        }

        scanFeedback.value = `${product.sku} added to this count.`;

        return;
    }

    scanFeedback.value = `We couldn't find a supply or asset matching “${value}”.`;
}

function statusClass(value: string): string {
    if (['approved', 'completed'].includes(value)) {
        return 'border-status-success/30 bg-status-success/10 text-status-success';
    }

    if (value === 'cancelled') {
        return 'border-status-danger/30 bg-status-danger/10 text-status-danger';
    }

    if (value === 'submitted') {
        return 'border-status-warning/30 bg-status-warning/10 text-status-warning';
    }

    return 'border-status-info/30 bg-status-info/10 text-status-info';
}
</script>

<template>
    <Head title="Physical counts" />
    <div class="prism-page">
        <Heading
            variant="small"
            title="Physical counts"
            description="Count the supplies and assets you have and compare them with PRISM records. Approved differences are applied to stock separately."
        />

        <details class="group prism-panel" open>
            <summary
                class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 rounded-xl px-4 py-3 font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:px-6 [&::-webkit-details-marker]:hidden"
            >
                <span class="flex min-w-0 items-center gap-2"
                    ><Plus aria-hidden="true" class="size-4 shrink-0" />New
                    count</span
                >
                <span
                    class="shrink-0 text-xs font-normal whitespace-nowrap text-muted-foreground group-open:hidden"
                    >Open form</span
                >
            </summary>
            <form
                class="prism-panel-body grid grid-cols-1 gap-4 border-t border-border sm:gap-6"
                @submit.prevent="submit"
            >
                <div
                    class="flex items-start gap-2.5 rounded-lg border border-status-info/25 bg-status-info/10 p-3 text-sm text-foreground"
                >
                    <Info
                        aria-hidden="true"
                        class="mt-0.5 size-4 shrink-0 text-status-info"
                    />
                    <span class="min-w-0"
                        >When you start a count, PRISM saves the current stock
                        levels. Your stock will not change until a reviewer
                        approves the differences.</span
                    >
                </div>
                <div
                    class="flex flex-col gap-3 rounded-lg border border-border bg-muted/30 p-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
                >
                    <div class="flex min-w-0 flex-1 items-center gap-3">
                        <div class="prism-icon-box">
                            <ScanLine aria-hidden="true" class="size-4" />
                        </div>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-foreground">
                                Scan a supply or asset
                            </p>
                            <p class="text-xs text-muted-foreground">
                                We'll select the item with the matching product
                                code or asset tag.
                            </p>
                        </div>
                    </div>
                    <QrScannerDialog
                        button-label="Scan QR code"
                        title="Scan a supply or asset"
                        description="Scan the QR code on a PRISM label or asset tag. You can also use the search fields on this form."
                        trigger-test-id="count-scanner-button"
                        @scanned="selectScannedItem"
                    />
                </div>
                <p
                    v-if="scanFeedback"
                    role="status"
                    aria-live="polite"
                    class="rounded-lg border border-border bg-muted/40 px-3 py-2 text-sm font-medium wrap-break-word text-foreground"
                >
                    {{ scanFeedback }}
                </p>
                <div
                    class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
                >
                    <div class="grid min-w-0 grid-cols-1 content-start gap-1.5">
                        <label for="count-date" class="text-sm font-medium"
                            >Count date</label
                        >
                        <div class="relative">
                            <Calendar
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                id="count-date"
                                v-model="form.counting_date"
                                type="date"
                                required
                                class="rounded-lg pl-9"
                            />
                        </div>
                        <InputError :message="form.errors.counting_date" />
                    </div>
                    <div class="grid min-w-0 grid-cols-1 content-start gap-1.5">
                        <label for="count-scope" class="text-sm font-medium"
                            >Count name or area</label
                        >
                        <div class="relative">
                            <Compass
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                id="count-scope"
                                v-model="form.scope"
                                placeholder="Example: Main supply room"
                                required
                                class="rounded-lg pl-9"
                            />
                        </div>
                        <InputError :message="form.errors.scope" />
                    </div>
                    <div class="grid min-w-0 grid-cols-1 content-start gap-1.5">
                        <label for="count-location" class="text-sm font-medium"
                            >Location (optional)</label
                        >
                        <div class="relative">
                            <MapPin
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <select
                                id="count-location"
                                v-model="form.location_id"
                                class="prism-field truncate py-1 pr-8 pl-9"
                            >
                                <option value="">Select a location</option>
                                <option
                                    v-for="location in locations"
                                    :key="location.id"
                                    :value="String(location.id)"
                                >
                                    {{ location.code }} — {{ location.name }}
                                </option>
                            </select>
                        </div>
                        <InputError :message="form.errors.location_id" />
                    </div>
                    <div class="grid min-w-0 grid-cols-1 content-start gap-1.5">
                        <label for="count-assigned" class="text-sm font-medium"
                            >Assigned to</label
                        >
                        <div class="relative">
                            <User
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <select
                                id="count-assigned"
                                v-model="form.assigned_to"
                                class="prism-field truncate py-1 pr-8 pl-9"
                                required
                            >
                                <option value="" disabled>
                                    Select a person
                                </option>
                                <option
                                    v-for="user in users"
                                    :key="user.id"
                                    :value="String(user.id)"
                                >
                                    {{ user.name }}
                                </option>
                            </select>
                        </div>
                        <InputError :message="form.errors.assigned_to" />
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:gap-6">
                    <fieldset
                        class="min-w-0 rounded-lg border border-border p-3 sm:p-4"
                    >
                        <legend class="px-1 text-sm font-semibold">
                            Supplies
                        </legend>
                        <p class="mb-3 text-xs text-muted-foreground">
                            Each batch still in stock is counted separately.
                        </p>
                        <label
                            class="mb-3 grid grid-cols-1 gap-1.5 text-sm font-medium"
                        >
                            Search supplies
                            <Input
                                v-model="productSearch"
                                placeholder="Name or product code"
                                autocomplete="off"
                                class="rounded-lg font-normal"
                            />
                        </label>
                        <div
                            class="max-h-56 space-y-2 overflow-y-auto pr-1 xl:max-h-72"
                        >
                            <label
                                v-for="product in filteredProducts"
                                :key="product.id"
                                class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-border px-3 py-2 text-sm hover:bg-muted/40"
                            >
                                <input
                                    v-model="form.product_ids"
                                    type="checkbox"
                                    :value="product.id"
                                    class="size-4 shrink-0 accent-primary"
                                />
                                <span class="min-w-0 flex-1 wrap-break-word"
                                    ><span class="block font-medium">{{
                                        product.name
                                    }}</span
                                    ><span
                                        class="text-xs text-muted-foreground tabular-nums"
                                        >{{ product.sku }} ·
                                        {{ product.countable_qty }} in
                                        stock</span
                                    ></span
                                >
                            </label>
                            <div
                                v-if="filteredProducts.length === 0"
                                class="py-5 text-center text-sm text-muted-foreground"
                            >
                                <p class="font-medium text-foreground">
                                    {{
                                        products.length
                                            ? 'No matching supplies'
                                            : 'No supplies to count'
                                    }}
                                </p>
                                <p class="mt-1">
                                    {{
                                        products.length
                                            ? 'Try a different search or clear it.'
                                            : 'Supplies appear here once they are in stock.'
                                    }}
                                </p>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset
                        class="min-w-0 rounded-lg border border-border p-3 sm:p-4"
                    >
                        <legend class="px-1 text-sm font-semibold">
                            Assets
                        </legend>
                        <p class="mb-3 text-xs text-muted-foreground">
                            You'll mark each asset you select as present or
                            missing.
                        </p>
                        <label
                            class="mb-3 grid grid-cols-1 gap-1.5 text-sm font-medium"
                        >
                            Search assets
                            <Input
                                v-model="assetSearch"
                                placeholder="Search by name or asset tag"
                                autocomplete="off"
                                class="rounded-lg font-normal"
                            />
                        </label>
                        <div
                            class="max-h-56 space-y-2 overflow-y-auto pr-1 xl:max-h-72"
                        >
                            <label
                                v-for="asset in filteredAssets"
                                :key="asset.id"
                                class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-border px-3 py-2 text-sm hover:bg-muted/40"
                            >
                                <input
                                    v-model="form.asset_ids"
                                    type="checkbox"
                                    :value="asset.id"
                                    class="size-4 shrink-0 accent-primary"
                                />
                                <span class="min-w-0 flex-1 wrap-break-word"
                                    ><span class="block font-medium"
                                        >{{ asset.tag_code }} ·
                                        {{
                                            asset.product?.name ??
                                            'Product unavailable'
                                        }}</span
                                    ><span
                                        class="text-xs text-muted-foreground"
                                        >{{
                                            asset.current_location?.name ??
                                            'No location recorded'
                                        }}</span
                                    ></span
                                >
                            </label>
                            <div
                                v-if="filteredAssets.length === 0"
                                class="py-5 text-center text-sm text-muted-foreground"
                            >
                                <p class="font-medium text-foreground">
                                    {{
                                        assets.length
                                            ? 'No matching assets'
                                            : 'No assets to count'
                                    }}
                                </p>
                                <p class="mt-1">
                                    {{
                                        assets.length
                                            ? 'Try a different search or clear your filters.'
                                            : 'Active assets appear here once they are added.'
                                    }}
                                </p>
                            </div>
                        </div>
                    </fieldset>
                </div>
                <InputError
                    :message="form.errors.product_ids || form.errors.asset_ids"
                />
                <label class="grid grid-cols-1 gap-1.5 text-sm font-medium"
                    >Notes (optional)
                    <textarea
                        v-model="form.remarks"
                        rows="3"
                        placeholder="Instructions for the person counting"
                        class="prism-field font-normal"
                    />
                </label>
                <div class="prism-actions sm:justify-end">
                    <Button type="submit" :disabled="form.processing">{{
                        form.processing ? 'Starting…' : 'Start count'
                    }}</Button>
                </div>
            </form>
        </details>

        <section
            aria-labelledby="count-history-title"
            class="min-w-0 space-y-4"
        >
            <div>
                <h2 id="count-history-title" class="prism-section-title">
                    Count history
                </h2>
                <p class="text-sm text-muted-foreground">
                    Open a count to see its progress and review any differences.
                </p>
            </div>
            <div
                v-if="sessions.data.length"
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3"
            >
                <Link
                    v-for="session in sessions.data"
                    :key="session.id"
                    :href="show(session.id)"
                    class="group prism-panel prism-panel-body flex flex-col justify-between transition duration-200 hover:border-primary/40 hover:shadow-card-hover focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <div class="min-w-0">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <AdminCodeBadge
                                :value="session.reference_no"
                                class="max-w-full wrap-anywhere"
                            />
                            <span
                                class="prism-pill"
                                :class="statusClass(session.status)"
                            >
                                <span
                                    class="size-1.5 rounded-full bg-current"
                                />
                                {{ statusLabel(session.status) }}
                            </span>
                        </div>
                        <h3
                            class="mt-3 truncate font-semibold text-foreground transition-colors group-hover:text-primary"
                            :title="session.scope"
                        >
                            {{ session.scope }}
                        </h3>
                        <p
                            class="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground tabular-nums"
                        >
                            <Calendar
                                aria-hidden="true"
                                class="size-3 shrink-0"
                            />
                            {{ formatDisplayDate(session.counting_date) }}
                        </p>

                        <!-- Progress Bar -->
                        <div class="mt-4 space-y-1.5">
                            <div
                                class="flex flex-wrap justify-between gap-x-2 text-xs text-muted-foreground"
                            >
                                <span>Progress</span>
                                <span
                                    class="font-medium text-foreground tabular-nums"
                                >
                                    {{ session.counted_lines_count }} of
                                    {{ session.lines_count }}
                                    {{
                                        session.lines_count === 1
                                            ? 'item'
                                            : 'items'
                                    }}
                                </span>
                            </div>
                            <div
                                class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-primary transition-all duration-300"
                                    :style="{
                                        width: `${session.lines_count > 0 ? Math.round((session.counted_lines_count / session.lines_count) * 100) : 0}%`,
                                    }"
                                />
                            </div>
                        </div>
                    </div>

                    <dl
                        class="mt-4 grid grid-cols-2 gap-2 border-t border-border pt-3 text-xs"
                    >
                        <div class="min-w-0">
                            <dt class="text-muted-foreground">Differences</dt>
                            <dd
                                class="mt-0.5 font-semibold tabular-nums"
                                :class="
                                    session.discrepancy_lines_count > 0
                                        ? 'text-status-warning'
                                        : 'text-foreground'
                                "
                            >
                                {{ session.discrepancy_lines_count }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-muted-foreground">Location</dt>
                            <dd
                                class="mt-0.5 truncate font-medium text-foreground"
                                :title="session.location?.name"
                            >
                                {{ session.location?.name ?? 'Not specified' }}
                            </dd>
                        </div>
                    </dl>
                </Link>
            </div>
            <div
                v-else
                class="rounded-xl border border-dashed border-border px-4 py-10 text-center sm:p-10"
            >
                <ClipboardCheck
                    aria-hidden="true"
                    class="mx-auto size-9 text-muted-foreground"
                />
                <h3 class="mt-3 font-semibold">No physical counts yet</h3>
                <p class="mt-1 text-sm text-muted-foreground">
                    Start your first count to compare what you have with PRISM
                    records.
                </p>
            </div>
            <AdminPagination :links="sessions.links" />
        </section>
    </div>
</template>
