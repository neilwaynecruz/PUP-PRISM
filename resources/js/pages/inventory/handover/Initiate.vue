<script setup lang="ts">
import { Form, Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowRightLeft,
    CheckCircle2,
    CircleAlert,
    Clock3,
    MapPin,
    Search,
    Send,
    ShieldCheck,
    UserRound,
    X,
    XCircle,
} from 'lucide-vue-next';
import {
    computed,
    defineAsyncComponent,
    onBeforeUnmount,
    ref,
    watch,
} from 'vue';
import HandoverController from '@/actions/App/Http/Controllers/Inventory/HandoverController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import OcrAssistButton from '@/components/inventory/OcrAssistButton.vue';
import { Button } from '@/components/ui/button';

const QrScannerDialog = defineAsyncComponent(
    () => import('@/components/inventory/QrScannerDialog.vue'),
);
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { statusLabel } from '@/lib/statusLabels';
import {
    cancel as handoverCancel,
    index as handoverIndex,
    resend as handoverResend,
} from '@/routes/inventory/handover';

type AssetOption = {
    id: number;
    tag_code: string;
    name: string | null;
    status: string | null;
    position: { title: string; department: string | null } | null;
    location: string | null;
    unavailable_reason: string | null;
};

type SelectedAsset = {
    id: number;
    tag_code: string;
    name: string | null;
    category: string | null;
    status: string | null;
    condition: string | null;
    lifecycle: string | null;
    location: { code: string; name: string } | null;
    position: {
        id: number;
        title: string;
        code: string;
        department: string | null;
    } | null;
    accountable_person: string | null;
    accountable_since: string | null;
    position_holders: string[];
    pending_handover: {
        id: number;
        to: string | null;
        initiated_at: string | null;
    } | null;
    eligible: boolean;
    blockers: string[];
};

type UserOption = {
    id: number;
    name: string;
    email: string;
    position: {
        id: number;
        title: string;
        code: string;
        department: string | null;
    } | null;
    unavailable_reason?: string | null;
};

type HandoverStatus = 'pending' | 'verified' | 'cancelled';

type RecentRow = {
    id: number;
    status: HandoverStatus;
    tag_code: string | null;
    asset_name: string | null;
    to: UserOption | null;
    initiated_by: string | null;
    from_position: { title: string; department: string | null } | null;
    to_position: { title: string; department: string | null } | null;
    initiated_at: string | null;
    last_sent_at: string | null;
    verified_at: string | null;
    cancelled_at: string | null;
    cancelled_by: string | null;
    cancellation_reason: string | null;
    notes: string | null;
};

type PaginationLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    filters: {
        asset_search: string;
        asset: string;
        recipient_search: string;
        history_status: '' | HandoverStatus;
        history_search: string;
    };
    assetOptions: AssetOption[];
    selectedAsset: SelectedAsset | null;
    selectedAssetMissing: boolean;
    users: UserOption[];
    recent: { data: RecentRow[]; links: PaginationLink[]; total: number };
    counts: { pending: number; verified_this_month: number; cancelled: number };
}>();

defineOptions({
    name: 'HandoverInitiatePage',
    layout: {
        breadcrumbs: [{ title: 'Handover', href: handoverIndex() }],
    },
});

const assetSearch = ref(props.filters.asset_search ?? '');
const recipientSearch = ref(props.filters.recipient_search ?? '');
const historyStatus = ref<'' | HandoverStatus>(
    props.filters.history_status ?? '',
);
const historySearch = ref(props.filters.history_search ?? '');
const selectedRecipientId = ref<number | null>(null);
const selectedRecipientSnapshot = ref<UserOption | null>(null);
const scanFeedback = ref('');
const isLoadingAsset = ref(false);

const selectedTag = computed(() => props.selectedAsset?.tag_code ?? '');

const selectedRecipient = computed<UserOption | null>(() => {
    if (selectedRecipientId.value === null) {
        return null;
    }

    return (
        props.users.find((user) => user.id === selectedRecipientId.value) ??
        selectedRecipientSnapshot.value
    );
});

const canSubmit = computed(
    () =>
        Boolean(props.selectedAsset?.eligible) &&
        selectedRecipient.value !== null &&
        !selectedRecipient.value.unavailable_reason,
);

function baseQuery(overrides: Record<string, string | undefined> = {}) {
    return {
        asset_search: assetSearch.value || undefined,
        asset: selectedTag.value || undefined,
        recipient_search: recipientSearch.value || undefined,
        history_status: historyStatus.value || undefined,
        history_search: historySearch.value || undefined,
        ...overrides,
    };
}

function visit(
    query: Record<string, string | undefined>,
    only: string[],
    extra: Record<string, unknown> = {},
): void {
    router.get(handoverIndex().url, query, {
        only: [...only, 'filters'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
        ...extra,
    });
}

const timers: Record<string, number | undefined> = {};
let isResettingSearches = false;

function debounce(key: string, callback: () => void): void {
    window.clearTimeout(timers[key]);
    timers[key] = window.setTimeout(callback, 250);
}

watch(
    assetSearch,
    () => {
        if (!isResettingSearches) {
            debounce('asset', () => visit(baseQuery(), ['assetOptions']));
        }
    },
    { flush: 'sync' },
);
watch(
    recipientSearch,
    () => {
        if (!isResettingSearches) {
            debounce('recipient', () => visit(baseQuery(), ['users']));
        }
    },
    { flush: 'sync' },
);
watch(historySearch, () =>
    debounce('history', () =>
        visit(baseQuery({ history_page: undefined }), ['recent']),
    ),
);
watch(historyStatus, () =>
    visit(baseQuery({ history_page: undefined }), ['recent']),
);

onBeforeUnmount(() => {
    Object.values(timers).forEach((timer) => window.clearTimeout(timer));
});

function selectAsset(tagCode: string): void {
    const tag = tagCode.trim();

    if (!tag) {
        return;
    }

    // A pending debounced search would otherwise cancel this visit.
    window.clearTimeout(timers.asset);

    visit(
        baseQuery({ asset: tag }),
        ['selectedAsset', 'selectedAssetMissing', 'users'],
        {
            onStart: () => (isLoadingAsset.value = true),
            onFinish: () => (isLoadingAsset.value = false),
        },
    );
}

function clearAsset(): void {
    scanFeedback.value = '';
    visit(baseQuery({ asset: undefined }), [
        'selectedAsset',
        'selectedAssetMissing',
        'users',
    ]);
}

/**
 * Enter in the asset box selects an exact tag match, so typed or
 * keyboard-wedge scanner input works without touching the list.
 */
function submitAssetSearch(): void {
    const typed = assetSearch.value.trim();

    if (!typed) {
        return;
    }

    const exact = props.assetOptions.find(
        (asset) => asset.tag_code.toLowerCase() === typed.toLowerCase(),
    );

    selectAsset(
        exact?.tag_code ??
            (props.assetOptions.length === 1
                ? props.assetOptions[0].tag_code
                : typed),
    );
}

function applyScannedTag(tagCode: string): void {
    scanFeedback.value = `Scanned ${tagCode.trim()}.`;
    selectAsset(tagCode);
}

function chooseRecipient(user: UserOption): void {
    if (user.unavailable_reason) {
        return;
    }

    selectedRecipientId.value = user.id;
    selectedRecipientSnapshot.value = user;
}

function clearRecipient(): void {
    selectedRecipientId.value = null;
    selectedRecipientSnapshot.value = null;
}

// A recipient who holds the newly selected asset's position is no longer valid.
watch(
    () => props.users,
    () => {
        const current = props.users.find(
            (user) => user.id === selectedRecipientId.value,
        );

        if (current?.unavailable_reason) {
            clearRecipient();
        }
    },
);

function onHandoverSent(): void {
    isResettingSearches = true;

    try {
        window.clearTimeout(timers.asset);
        window.clearTimeout(timers.recipient);
        clearRecipient();
        assetSearch.value = '';
        recipientSearch.value = '';
        scanFeedback.value = '';
    } finally {
        isResettingSearches = false;
    }
}

// ── Pending handover actions ──
const cancelTarget = ref<RecentRow | null>(null);
const cancelDialogOpen = ref(false);
const cancelForm = useForm({ cancellation_reason: '' });
const resendingId = ref<number | null>(null);

function openCancel(row: RecentRow): void {
    cancelTarget.value = row;
    cancelForm.reset();
    cancelForm.clearErrors();
    cancelDialogOpen.value = true;
}

function confirmCancel(): void {
    if (!cancelTarget.value) {
        return;
    }

    cancelForm.post(handoverCancel(cancelTarget.value.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            cancelDialogOpen.value = false;
            cancelTarget.value = null;
        },
    });
}

function resendLink(row: RecentRow): void {
    router.post(
        handoverResend(row.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (resendingId.value = row.id),
            onFinish: () => (resendingId.value = null),
        },
    );
}

// ── Formatting ──
function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

function positionLabel(
    position: { title: string; department: string | null } | null,
): string {
    if (!position) {
        return 'No position';
    }

    return position.department
        ? `${position.title}, ${position.department}`
        : position.title;
}

function formatStatus(value: string | null): string {
    return statusLabel(value) || '—';
}

const statusMeta: Record<
    HandoverStatus,
    { label: string; classes: string; stripe: string }
> = {
    pending: {
        label: statusLabel('pending'),
        classes:
            'border-status-warning/30 bg-status-warning/10 text-status-warning',
        stripe: 'bg-status-warning',
    },
    verified: {
        label: statusLabel('verified'),
        classes:
            'border-status-success/30 bg-status-success/10 text-status-success',
        stripe: 'bg-status-success',
    },
    cancelled: {
        label: statusLabel('cancelled'),
        classes: 'border-border bg-muted/70 text-muted-foreground',
        stripe: 'bg-muted-foreground/40',
    },
};

const historyTabs: { value: '' | HandoverStatus; label: string }[] = [
    { value: '', label: 'All statuses' },
    { value: 'pending', label: statusLabel('pending') },
    { value: 'verified', label: statusLabel('verified') },
    { value: 'cancelled', label: statusLabel('cancelled') },
];
</script>

<template>
    <Head title="Handover" />

    <div class="prism-page" data-testid="handover-initiate-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Handover"
                description="Transfer responsibility for an asset to another person. Records change only after the recipient signs to confirm."
            />
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <button
                    type="button"
                    class="prism-pill min-h-11 cursor-pointer border-status-warning/30 bg-status-warning/10 px-3 text-status-warning transition hover:bg-status-warning/15 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-9"
                    @click="historyStatus = 'pending'"
                >
                    <Clock3 aria-hidden="true" class="size-3.5" />
                    {{ counts.pending }} pending
                </button>
                <span
                    class="prism-pill min-h-11 border-status-success/30 bg-status-success/10 px-3 text-status-success sm:min-h-9"
                >
                    <CheckCircle2 aria-hidden="true" class="size-3.5" />
                    {{ counts.verified_this_month }} verified this month
                </span>
            </div>
        </div>

        <div
            class="grid grid-cols-1 items-start gap-5 sm:gap-6 xl:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]"
        >
            <Form
                v-bind="HandoverController.store.form()"
                v-slot="{ errors, processing }"
                class="grid min-w-0 grid-cols-1 gap-4"
                @success="onHandoverSent"
            >
                <input
                    type="hidden"
                    name="asset_tag_code"
                    :value="selectedTag"
                />
                <input
                    type="hidden"
                    name="to_user_id"
                    :value="selectedRecipientId ?? ''"
                />

                <!-- Step 1: Asset -->
                <section
                    class="prism-panel"
                    aria-labelledby="handover-step-asset"
                >
                    <header
                        class="flex items-start gap-3 border-b border-border px-4 py-4 sm:px-6"
                    >
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground tabular-nums"
                            >1</span
                        >
                        <div class="min-w-0">
                            <h2
                                id="handover-step-asset"
                                class="prism-section-title"
                            >
                                Select an asset
                            </h2>
                            <p class="mt-0.5 text-sm text-muted-foreground">
                                Scan its label, enter the asset tag, or search
                                by name, position, or location.
                            </p>
                        </div>
                    </header>

                    <div class="prism-panel-body grid grid-cols-1 gap-4">
                        <div
                            v-if="selectedAsset"
                            class="min-w-0 rounded-lg border p-3 wrap-break-word sm:p-4"
                            :class="
                                selectedAsset.eligible
                                    ? 'border-status-success/30 bg-status-success/5'
                                    : 'border-status-danger/30 bg-status-danger/5'
                            "
                            data-testid="handover-selected-asset"
                        >
                            <div
                                class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                            >
                                <div class="min-w-0">
                                    <div class="text-base font-semibold">
                                        {{
                                            selectedAsset.name ??
                                            'Unnamed asset'
                                        }}
                                    </div>
                                    <div
                                        class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-muted-foreground"
                                    >
                                        <span
                                            class="min-w-0 font-mono font-medium wrap-anywhere text-foreground"
                                            >{{ selectedAsset.tag_code }}</span
                                        >
                                        <span
                                            v-if="selectedAsset.category"
                                            class="min-w-0"
                                            >·
                                            {{ selectedAsset.category }}</span
                                        >
                                        <span
                                            >·
                                            {{
                                                formatStatus(
                                                    selectedAsset.status,
                                                )
                                            }}</span
                                        >
                                        <span v-if="selectedAsset.condition"
                                            >· Condition:
                                            {{
                                                formatStatus(
                                                    selectedAsset.condition,
                                                )
                                            }}</span
                                        >
                                    </div>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="shrink-0"
                                    @click="clearAsset"
                                >
                                    <X aria-hidden="true" />
                                    Change
                                </Button>
                            </div>

                            <dl
                                class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2"
                            >
                                <div class="min-w-0">
                                    <dt class="text-xs text-muted-foreground">
                                        Assigned to
                                    </dt>
                                    <dd class="font-medium">
                                        {{
                                            positionLabel(
                                                selectedAsset.position,
                                            )
                                        }}
                                    </dd>
                                    <dd class="text-xs text-muted-foreground">
                                        <template
                                            v-if="
                                                selectedAsset.accountable_person
                                            "
                                        >
                                            {{
                                                selectedAsset.accountable_person
                                            }}
                                            since
                                            {{
                                                formatDateTime(
                                                    selectedAsset.accountable_since,
                                                )
                                            }}
                                        </template>
                                        <template
                                            v-else-if="
                                                selectedAsset.position_holders
                                                    .length
                                            "
                                        >
                                            Held by
                                            {{
                                                selectedAsset.position_holders.join(
                                                    ', ',
                                                )
                                            }}
                                        </template>
                                        <template v-else>
                                            No person responsible on record
                                        </template>
                                    </dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="text-xs text-muted-foreground">
                                        Location
                                    </dt>
                                    <dd
                                        class="flex items-start gap-1 font-medium"
                                    >
                                        <MapPin
                                            aria-hidden="true"
                                            class="mt-0.5 size-3.5 shrink-0 text-muted-foreground"
                                        />
                                        <span class="min-w-0">{{
                                            selectedAsset.location?.name ??
                                            'Not recorded'
                                        }}</span>
                                    </dd>
                                </div>
                            </dl>

                            <div
                                v-if="selectedAsset.eligible"
                                class="mt-4 flex items-center gap-2 text-sm font-medium text-status-success"
                            >
                                <CheckCircle2
                                    aria-hidden="true"
                                    class="size-4 shrink-0"
                                />
                                Ready for handover
                            </div>
                            <div
                                v-else
                                class="mt-4 rounded-lg border border-status-danger/30 bg-status-danger/5 px-3 py-2 text-sm text-status-danger"
                                role="alert"
                            >
                                <div class="flex items-start gap-2 font-medium">
                                    <XCircle
                                        aria-hidden="true"
                                        class="mt-0.5 size-4 shrink-0"
                                    />
                                    You can't hand over this asset right now
                                </div>
                                <ul class="mt-1 list-disc pl-6 text-xs">
                                    <li
                                        v-for="blocker in selectedAsset.blockers"
                                        :key="blocker"
                                    >
                                        {{ blocker }}
                                    </li>
                                </ul>
                                <p
                                    v-if="selectedAsset.pending_handover"
                                    class="mt-1 text-xs"
                                >
                                    Sent to
                                    {{
                                        selectedAsset.pending_handover.to ??
                                        'a recipient'
                                    }}
                                    on
                                    {{
                                        formatDateTime(
                                            selectedAsset.pending_handover
                                                .initiated_at,
                                        )
                                    }}. To start over, cancel it in the handover
                                    history.
                                </p>
                            </div>
                        </div>

                        <template v-else>
                            <div class="flex min-w-0 flex-col gap-2">
                                <div class="relative min-w-0">
                                    <Search
                                        aria-hidden="true"
                                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                    />
                                    <Input
                                        id="asset_search"
                                        v-model="assetSearch"
                                        type="search"
                                        autocomplete="off"
                                        aria-label="Search assets"
                                        data-testid="handover-asset-tag-input"
                                        placeholder="Search by name or asset tag"
                                        class="rounded-lg pl-9"
                                        @keydown.enter.prevent="
                                            submitAssetSearch
                                        "
                                    />
                                </div>
                                <div
                                    class="prism-actions max-sm:[&_button]:w-full"
                                >
                                    <QrScannerDialog
                                        button-label="Scan QR code"
                                        title="Scan QR code"
                                        description="Point your camera at the QR code on the asset, or enter the asset tag yourself."
                                        trigger-test-id="handover-scan-button"
                                        @scanned="applyScannedTag"
                                    />
                                    <OcrAssistButton
                                        label="Scan text from label"
                                        title="Scan text from label"
                                        description="Check the asset tag or serial number we scanned, then search for matching assets. You'll still select the asset yourself."
                                        @reviewed="assetSearch = $event"
                                    />
                                </div>
                            </div>

                            <p
                                v-if="scanFeedback"
                                class="text-xs wrap-break-word text-muted-foreground"
                                aria-live="polite"
                            >
                                {{ scanFeedback }}
                            </p>
                            <p
                                v-if="selectedAssetMissing"
                                class="flex items-start gap-1.5 text-sm font-medium text-status-danger"
                                role="alert"
                            >
                                <CircleAlert
                                    aria-hidden="true"
                                    class="mt-0.5 size-4 shrink-0"
                                />
                                <span class="min-w-0 wrap-break-word"
                                    >We couldn't find an asset with the tag “{{
                                        filters.asset
                                    }}”. Check the label or search by
                                    name.</span
                                >
                            </p>

                            <ul
                                v-if="assetOptions.length"
                                class="max-h-80 divide-y divide-border overflow-y-auto rounded-lg border border-border"
                                aria-label="Matching assets"
                                data-testid="handover-asset-options"
                            >
                                <li
                                    v-for="asset in assetOptions"
                                    :key="asset.id"
                                >
                                    <button
                                        type="button"
                                        class="flex min-h-11 w-full cursor-pointer flex-col gap-1.5 px-3 py-2.5 text-left transition hover:bg-muted/50 focus-visible:bg-muted/60 focus-visible:outline-none disabled:cursor-wait sm:flex-row sm:flex-wrap sm:items-start sm:justify-between sm:gap-x-3"
                                        :disabled="isLoadingAsset"
                                        :data-tag="asset.tag_code"
                                        @click="selectAsset(asset.tag_code)"
                                    >
                                        <div
                                            class="w-full min-w-0 sm:w-auto sm:min-w-48 sm:flex-1"
                                        >
                                            <div
                                                class="truncate text-sm font-medium"
                                                :title="asset.name ?? undefined"
                                            >
                                                {{
                                                    asset.name ??
                                                    'Unnamed asset'
                                                }}
                                            </div>
                                            <div
                                                class="truncate text-xs text-muted-foreground"
                                                :title="
                                                    [
                                                        asset.tag_code,
                                                        positionLabel(
                                                            asset.position,
                                                        ),
                                                        asset.location,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')
                                                "
                                            >
                                                <span class="font-mono">{{
                                                    asset.tag_code
                                                }}</span>
                                                ·
                                                {{
                                                    positionLabel(
                                                        asset.position,
                                                    )
                                                }}
                                                <template v-if="asset.location">
                                                    ·
                                                    {{
                                                        asset.location
                                                    }}</template
                                                >
                                            </div>
                                        </div>
                                        <span
                                            class="prism-pill max-w-full text-left whitespace-normal"
                                            :class="
                                                asset.unavailable_reason
                                                    ? 'border-border bg-muted/60 text-muted-foreground'
                                                    : 'border-status-success/30 bg-status-success/10 text-status-success'
                                            "
                                        >
                                            {{
                                                asset.unavailable_reason ??
                                                'Available'
                                            }}
                                        </span>
                                    </button>
                                </li>
                            </ul>
                            <div
                                v-else
                                class="rounded-lg border border-dashed border-border px-3 py-6 text-center text-sm text-muted-foreground"
                            >
                                <p class="font-medium text-foreground">
                                    {{
                                        assetSearch
                                            ? 'No matching assets'
                                            : 'No assets available'
                                    }}
                                </p>
                                <p class="mt-1">
                                    {{
                                        assetSearch
                                            ? 'Try a different search or clear it.'
                                            : 'Active assets you can hand over will appear here.'
                                    }}
                                </p>
                            </div>
                            <p
                                v-if="assetOptions.length === 25"
                                class="text-xs text-muted-foreground"
                            >
                                Showing the first 25 assets. Enter more details
                                to narrow your search.
                            </p>
                        </template>
                        <InputError :message="errors.asset_tag_code" />
                    </div>
                </section>

                <!-- Step 2: Recipient -->
                <section
                    class="prism-panel"
                    aria-labelledby="handover-step-recipient"
                >
                    <header
                        class="flex items-start gap-3 border-b border-border px-4 py-4 sm:px-6"
                    >
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground tabular-nums"
                            >2</span
                        >
                        <div class="min-w-0">
                            <h2
                                id="handover-step-recipient"
                                class="prism-section-title"
                            >
                                Select a recipient
                            </h2>
                            <p class="mt-0.5 text-sm text-muted-foreground">
                                Only active staff with an assigned position can
                                take responsibility for an asset.
                            </p>
                        </div>
                    </header>

                    <div class="prism-panel-body grid grid-cols-1 gap-4">
                        <div
                            v-if="selectedRecipient"
                            class="flex min-w-0 flex-col gap-3 rounded-lg border border-primary/30 bg-primary/5 p-3 sm:flex-row sm:items-start sm:justify-between sm:p-4"
                            data-testid="handover-selected-recipient"
                        >
                            <div class="flex min-w-0 items-start gap-3">
                                <div class="prism-icon-box">
                                    <UserRound
                                        aria-hidden="true"
                                        class="size-4"
                                    />
                                </div>
                                <div class="min-w-0 wrap-anywhere">
                                    <div class="font-medium">
                                        {{ selectedRecipient.name }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{
                                            positionLabel(
                                                selectedRecipient.position,
                                            )
                                        }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ selectedRecipient.email }}
                                    </div>
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="shrink-0"
                                @click="clearRecipient"
                            >
                                <X aria-hidden="true" />
                                Change
                            </Button>
                        </div>

                        <template v-else>
                            <div class="relative min-w-0">
                                <Search
                                    aria-hidden="true"
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="recipient_search"
                                    v-model="recipientSearch"
                                    type="search"
                                    autocomplete="off"
                                    aria-label="Search recipients"
                                    data-testid="handover-recipient-search-input"
                                    placeholder="Search by name, email, or position"
                                    class="rounded-lg pl-9"
                                />
                            </div>
                            <ul
                                v-if="users.length"
                                class="max-h-72 divide-y divide-border overflow-y-auto rounded-lg border border-border"
                                aria-label="Matching recipients"
                                data-testid="handover-recipient-options"
                            >
                                <li v-for="user in users" :key="user.id">
                                    <button
                                        type="button"
                                        class="flex min-h-11 w-full cursor-pointer flex-col gap-1.5 px-3 py-2.5 text-left transition hover:bg-muted/50 focus-visible:bg-muted/60 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60 disabled:hover:bg-transparent sm:flex-row sm:flex-wrap sm:items-start sm:justify-between sm:gap-x-3"
                                        :disabled="
                                            Boolean(user.unavailable_reason)
                                        "
                                        :data-user-id="user.id"
                                        @click="chooseRecipient(user)"
                                    >
                                        <div
                                            class="w-full min-w-0 sm:w-auto sm:min-w-48 sm:flex-1"
                                        >
                                            <div
                                                class="truncate text-sm font-medium"
                                                :title="user.name"
                                            >
                                                {{ user.name }}
                                            </div>
                                            <div
                                                class="truncate text-xs text-muted-foreground"
                                                :title="`${positionLabel(user.position)} · ${user.email}`"
                                            >
                                                {{
                                                    positionLabel(user.position)
                                                }}
                                                · {{ user.email }}
                                            </div>
                                        </div>
                                        <span
                                            v-if="user.unavailable_reason"
                                            class="prism-pill max-w-full border-border bg-muted/60 text-left whitespace-normal text-muted-foreground"
                                        >
                                            {{ user.unavailable_reason }}
                                        </span>
                                    </button>
                                </li>
                            </ul>
                            <div
                                v-else
                                class="rounded-lg border border-dashed border-border px-3 py-6 text-center text-sm text-muted-foreground"
                            >
                                <p class="font-medium text-foreground">
                                    {{
                                        recipientSearch
                                            ? 'No matching recipients'
                                            : 'No recipients available'
                                    }}
                                </p>
                                <p class="mt-1">
                                    {{
                                        recipientSearch
                                            ? 'Try a different search or clear it.'
                                            : 'Active staff will appear here once they are added.'
                                    }}
                                </p>
                            </div>
                        </template>
                        <InputError :message="errors.to_user_id" />
                    </div>
                </section>

                <!-- Step 3: Confirm -->
                <section
                    class="prism-panel"
                    aria-labelledby="handover-step-confirm"
                >
                    <header
                        class="flex items-center gap-3 border-b border-border px-4 py-4 sm:px-6"
                    >
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground tabular-nums"
                            >3</span
                        >
                        <h2
                            id="handover-step-confirm"
                            class="prism-section-title min-w-0"
                        >
                            Add notes and send
                        </h2>
                    </header>
                    <div class="prism-panel-body grid grid-cols-1 gap-4">
                        <div class="grid grid-cols-1 gap-1.5">
                            <Label for="notes">Notes (optional)</Label>
                            <textarea
                                id="notes"
                                name="notes"
                                rows="2"
                                maxlength="2000"
                                placeholder="Example: Includes charger and carrying case."
                                class="prism-field"
                            />
                            <InputError :message="errors.notes" />
                        </div>

                        <div
                            class="flex items-start gap-2 rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground"
                        >
                            <ShieldCheck
                                aria-hidden="true"
                                class="mt-0.5 size-4 shrink-0 text-primary"
                            />
                            <p class="min-w-0">
                                The recipient gets a secure link by email.
                                Responsibility moves to their position only
                                after they sign. While the handover is pending,
                                you can resend the link or cancel it.
                            </p>
                        </div>

                        <div
                            class="sticky bottom-4 z-10 rounded-xl border border-border bg-background/95 p-3 shadow-elevated backdrop-blur md:static md:border-0 md:bg-transparent md:p-0 md:shadow-none"
                        >
                            <Button
                                type="submit"
                                :disabled="processing || !canSubmit"
                                data-test="send-verification-button"
                                data-testid="send-verification-button"
                                class="h-auto w-full font-semibold whitespace-normal"
                            >
                                <Send aria-hidden="true" />
                                <span class="min-w-0 wrap-anywhere">{{
                                    processing
                                        ? 'Sending…'
                                        : selectedRecipient
                                          ? `Send handover to ${selectedRecipient.name}`
                                          : 'Send handover'
                                }}</span>
                            </Button>
                            <p
                                v-if="!canSubmit && !processing"
                                class="mt-2 text-center text-xs text-muted-foreground"
                            >
                                {{
                                    !selectedAsset
                                        ? 'Select an asset to continue.'
                                        : !selectedAsset.eligible
                                          ? 'Select an asset that is ready for handover.'
                                          : 'Select a recipient to continue.'
                                }}
                            </p>
                        </div>
                    </div>
                </section>
            </Form>

            <!-- History -->
            <section
                class="prism-panel xl:sticky xl:top-4 xl:flex xl:max-h-[calc(100dvh-2rem)] xl:flex-col"
                aria-labelledby="handover-history"
                data-testid="handover-history"
            >
                <header
                    class="shrink-0 border-b border-border px-4 pt-4 sm:px-6 sm:pt-6"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1"
                    >
                        <h2 id="handover-history" class="prism-section-title">
                            Handover history
                        </h2>
                        <span
                            class="shrink-0 text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                            >{{ recent.total }} total</span
                        >
                    </div>
                    <div class="relative mt-3">
                        <Search
                            aria-hidden="true"
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="historySearch"
                            type="search"
                            aria-label="Search handovers"
                            placeholder="Search by asset, asset tag, or recipient"
                            class="rounded-lg pl-9"
                        />
                    </div>
                    <div class="mt-2 flex flex-wrap gap-x-1" role="tablist">
                        <button
                            v-for="tab in historyTabs"
                            :key="tab.value || 'all'"
                            type="button"
                            role="tab"
                            :aria-selected="historyStatus === tab.value"
                            class="-mb-px min-h-11 shrink-0 cursor-pointer border-b-2 px-2.5 py-2 text-xs font-medium whitespace-nowrap transition-colors sm:min-h-9"
                            :class="
                                historyStatus === tab.value
                                    ? 'border-primary text-primary'
                                    : 'border-transparent text-muted-foreground hover:text-foreground'
                            "
                            @click="historyStatus = tab.value"
                        >
                            {{ tab.label }}
                        </button>
                    </div>
                </header>

                <ul
                    v-if="recent.data.length"
                    class="divide-y divide-border xl:min-h-0 xl:overflow-y-auto"
                >
                    <li
                        v-for="row in recent.data"
                        :key="row.id"
                        class="relative px-4 py-4 sm:px-6"
                        data-testid="handover-history-row"
                    >
                        <span
                            class="absolute inset-y-0 left-0 w-1"
                            :class="statusMeta[row.status].stripe"
                        />
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div
                                    class="truncate text-sm font-medium"
                                    :title="
                                        [row.asset_name, row.tag_code]
                                            .filter(Boolean)
                                            .join(' ')
                                    "
                                >
                                    {{ row.asset_name ?? 'Unknown asset' }}
                                    <span
                                        class="font-mono text-xs text-muted-foreground"
                                        >{{ row.tag_code }}</span
                                    >
                                </div>
                                <div
                                    class="mt-0.5 flex items-start gap-1 text-xs text-muted-foreground"
                                >
                                    <ArrowRightLeft
                                        aria-hidden="true"
                                        class="mt-0.5 size-3 shrink-0"
                                    />
                                    <span class="min-w-0 wrap-break-word">
                                        {{
                                            row.from_position?.title ??
                                            'Unassigned'
                                        }}
                                        →
                                        <span
                                            class="font-medium text-foreground"
                                            >{{ row.to?.name ?? '—' }}</span
                                        >
                                        <template v-if="row.to_position">
                                            ({{
                                                positionLabel(row.to_position)
                                            }})</template
                                        >
                                    </span>
                                </div>
                            </div>
                            <span
                                class="prism-pill"
                                :class="statusMeta[row.status].classes"
                            >
                                {{ statusMeta[row.status].label }}
                            </span>
                        </div>

                        <div
                            class="mt-2 text-xs wrap-break-word text-muted-foreground tabular-nums"
                        >
                            Sent {{ formatDateTime(row.initiated_at) }}
                            <template v-if="row.initiated_by">
                                by {{ row.initiated_by }}</template
                            >
                            <template
                                v-if="
                                    row.status === 'pending' &&
                                    row.last_sent_at &&
                                    row.last_sent_at !== row.initiated_at
                                "
                            >
                                · Resent
                                {{ formatDateTime(row.last_sent_at) }}</template
                            >
                            <div
                                v-if="row.status === 'verified'"
                                class="text-status-success"
                            >
                                Verified {{ formatDateTime(row.verified_at) }}
                            </div>
                            <div v-if="row.status === 'cancelled'">
                                Cancelled {{ formatDateTime(row.cancelled_at) }}
                                <template v-if="row.cancelled_by">
                                    by {{ row.cancelled_by }}</template
                                >
                                <template v-if="row.cancellation_reason">
                                    — “{{ row.cancellation_reason }}”</template
                                >
                            </div>
                        </div>

                        <div
                            v-if="row.status === 'pending'"
                            class="prism-actions mt-3"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                :disabled="resendingId === row.id"
                                data-testid="handover-resend-button"
                                @click="resendLink(row)"
                            >
                                <Send aria-hidden="true" />
                                Resend link
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="text-status-danger hover:bg-status-danger/10 hover:text-status-danger dark:hover:bg-status-danger/10"
                                data-testid="handover-cancel-button"
                                @click="openCancel(row)"
                            >
                                Cancel handover
                            </Button>
                        </div>
                    </li>
                </ul>
                <div
                    v-else
                    class="flex flex-col items-center gap-2 px-4 py-12 text-center sm:px-6"
                >
                    <ArrowRightLeft
                        aria-hidden="true"
                        class="size-7 text-muted-foreground"
                    />
                    <p class="text-sm font-medium">
                        {{
                            historyStatus || historySearch
                                ? 'No matching handovers'
                                : 'No handovers yet'
                        }}
                    </p>
                    <p class="max-w-xs text-sm text-muted-foreground">
                        {{
                            historyStatus || historySearch
                                ? 'Try a different search or clear your filters.'
                                : 'Send your first handover to follow its progress here.'
                        }}
                    </p>
                </div>

                <nav
                    v-if="recent.links.length > 3"
                    class="flex shrink-0 flex-wrap justify-center gap-1 border-t border-border p-3"
                    aria-label="Handover history pages"
                >
                    <template v-for="(link, i) in recent.links" :key="i">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            :only="['recent', 'filters']"
                            preserve-scroll
                            preserve-state
                            class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg px-2 text-xs tabular-nums sm:min-h-8 sm:min-w-8"
                            :class="
                                link.active
                                    ? 'bg-primary/10 font-semibold text-primary'
                                    : 'text-muted-foreground hover:bg-muted'
                            "
                        >
                            <span v-html="link.label" />
                        </Link>
                        <span
                            v-else
                            class="inline-flex min-h-11 min-w-11 items-center justify-center px-2 text-xs text-muted-foreground opacity-60 sm:min-h-8 sm:min-w-8"
                            v-html="link.label"
                        />
                    </template>
                </nav>
            </section>
        </div>

        <Dialog v-model:open="cancelDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Cancel this handover?</DialogTitle>
                    <DialogDescription class="wrap-break-word">
                        {{ cancelTarget?.asset_name }} ({{
                            cancelTarget?.tag_code
                        }}) will stay with its current position, and the link
                        sent to
                        {{ cancelTarget?.to?.name ?? 'the recipient' }} will
                        stop working. This is recorded in the activity log.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid grid-cols-1 gap-1.5">
                    <Label for="cancellation-reason">Reason</Label>
                    <textarea
                        id="cancellation-reason"
                        v-model="cancelForm.cancellation_reason"
                        rows="3"
                        maxlength="500"
                        placeholder="Example: Sent to the wrong person."
                        class="prism-field"
                    />
                    <InputError
                        :message="cancelForm.errors.cancellation_reason"
                    />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="ghost"
                            >Keep handover</Button
                        >
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="
                            cancelForm.processing ||
                            cancelForm.cancellation_reason.trim().length < 3
                        "
                        data-testid="handover-cancel-confirm"
                        @click="confirmCancel"
                    >
                        {{
                            cancelForm.processing
                                ? 'Cancelling…'
                                : 'Cancel handover'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
