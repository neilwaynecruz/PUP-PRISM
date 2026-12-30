<script setup lang="ts">
import { Form, Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowRightLeft,
    CheckCircle2,
    CircleAlert,
    Clock3,
    Download,
    FileCheck2,
    Mail,
    MapPin,
    PenLine,
    RotateCcw,
    Search,
    Send,
    ShieldCheck,
    UserPlus,
    UserRound,
    X,
    XCircle,
    Zap,
} from 'lucide-vue-next';
import {
    computed,
    defineAsyncComponent,
    onBeforeUnmount,
    ref,
    shallowRef,
    watch,
} from 'vue';
import type { SignaturePadInstance } from 'vue-signature-pad';
import HandoverController from '@/actions/App/Http/Controllers/Inventory/HandoverController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import OcrAssistButton from '@/components/inventory/OcrAssistButton.vue';
import { Button } from '@/components/ui/button';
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
    receipt as handoverReceipt,
    resend as handoverResend,
    returnMethod as handoverReturn,
} from '@/routes/inventory/handover';

const QrScannerDialog = defineAsyncComponent(
    () => import('@/components/inventory/QrScannerDialog.vue'),
);

const VueSignaturePad = defineAsyncComponent(() =>
    import('vue-signature-pad').then((module) => module.VueSignaturePad),
);

type HandoverMode = 'direct' | 'remote';
type RecipientType = 'account' | 'manual';
type ProofType = 'digital_signature' | 'paper_form' | 'none';
type HandoverStatus = 'pending' | 'verified' | 'returned' | 'cancelled';
type ReturnCondition = 'good' | 'unusable';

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

type ManualRecipientSuggestion = {
    name: string;
    department: string | null;
    position: string | null;
    email: string | null;
};

type RecentRow = {
    id: number;
    status: HandoverStatus;
    handover_mode: HandoverMode;
    proof_type: ProofType;
    proof_label: string;
    tag_code: string | null;
    asset_name: string | null;
    to: UserOption | null;
    is_manual_recipient: boolean;
    recipient_display_name: string;
    recipient_display_email: string | null;
    recipient_display_position: string | null;
    recipient_display_department: string | null;
    initiated_by: string | null;
    from_position: { title: string; department: string | null } | null;
    to_position: { title: string; department: string | null } | null;
    initiated_at: string | null;
    last_sent_at: string | null;
    verified_at: string | null;
    cancelled_at: string | null;
    cancelled_by: string | null;
    cancellation_reason: string | null;
    returned_at: string | null;
    returned_by: string | null;
    return_condition: ReturnCondition | null;
    return_condition_label: string | null;
    return_notes: string | null;
    is_active: boolean;
    can_mark_returned: boolean;
    notes: string | null;
};

type PaginationLink = { url: string | null; label: string; active: boolean };

type CompletedHandoverFlash = {
    id: number;
    tag_code: string;
    recipient: string;
};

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
    manualRecipientSuggestions: ManualRecipientSuggestion[];
    recent: { data: RecentRow[]; links: PaginationLink[]; total: number };
    counts: {
        pending: number;
        active: number;
        returned_this_month: number;
        verified_this_month: number;
        cancelled: number;
    };
}>();

defineOptions({
    name: 'HandoverInitiatePage',
    layout: {
        breadcrumbs: [{ title: 'Handover', href: handoverIndex() }],
    },
});

const page = usePage();

// ── Mode & Recipient State ──
const handoverMode = shallowRef<HandoverMode>('direct');
const recipientType = shallowRef<RecipientType>('account');
const proofType = shallowRef<ProofType>('none');
const sendReceiptEmail = shallowRef(false);

const manualName = shallowRef('');
const manualDepartment = shallowRef('');
const manualPosition = shallowRef('');
const manualEmail = shallowRef('');
const showManualSuggestions = shallowRef(false);

const assetSearch = shallowRef(props.filters.asset_search ?? '');
const recipientSearch = shallowRef(props.filters.recipient_search ?? '');
const historyStatus = shallowRef<'' | HandoverStatus>(
    props.filters.history_status ?? '',
);
const historySearch = shallowRef(props.filters.history_search ?? '');
const selectedRecipientId = shallowRef<number | null>(null);
const selectedRecipientSnapshot = ref<UserOption | null>(null);
const scanFeedback = shallowRef('');
const isLoadingAsset = shallowRef(false);

// ── Signature Pad (Direct Mode) ──
const signaturePad = ref<SignaturePadInstance | null>(null);
const signaturePng = shallowRef('');
const signatureSizeError = shallowRef('');
const signaturePngInput = ref<HTMLInputElement | null>(null);
const maxSignatureBytes = 682700;

// ── Completed Handover Banner ──
const dismissedCompletedId = shallowRef<number | null>(null);
const completedHandover = computed<CompletedHandoverFlash | null>(() => {
    const propsFlash = (page.props as Record<string, unknown>).flash as
        | Record<string, unknown>
        | undefined;
    const directFlash = (page as unknown as { flash?: Record<string, unknown> })
        .flash;
    const candidate = (propsFlash?.completedHandover ??
        directFlash?.completedHandover) as CompletedHandoverFlash | undefined;

    if (!candidate || candidate.id === dismissedCompletedId.value) {
        return null;
    }

    return candidate;
});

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

function recipientUnavailableInMode(user: UserOption): string | null {
    if (handoverMode.value === 'remote') {
        return user.unavailable_reason ?? null;
    }

    if (user.unavailable_reason === 'Position is inactive') {
        return user.unavailable_reason;
    }

    if (
        user.unavailable_reason === 'Already responsible for this asset' &&
        props.selectedAsset?.status === 'Checked_Out'
    ) {
        return user.unavailable_reason;
    }

    return null;
}

const effectiveRecipientEmail = computed<string>(() => {
    if (handoverMode.value === 'direct' && recipientType.value === 'manual') {
        return manualEmail.value.trim();
    }

    return selectedRecipient.value?.email ?? '';
});

const effectiveRecipientName = computed<string>(() => {
    if (handoverMode.value === 'direct' && recipientType.value === 'manual') {
        return manualName.value.trim();
    }

    return selectedRecipient.value?.name ?? '';
});

const filteredManualSuggestions = computed<ManualRecipientSuggestion[]>(() => {
    const query = manualName.value.trim().toLowerCase();

    if (!query) {
        return props.manualRecipientSuggestions.slice(0, 6);
    }

    return props.manualRecipientSuggestions
        .filter(
            (item) =>
                item.name.toLowerCase().includes(query) ||
                (item.department ?? '').toLowerCase().includes(query) ||
                (item.position ?? '').toLowerCase().includes(query),
        )
        .slice(0, 6);
});

const canSubmit = computed<boolean>(() => {
    if (!props.selectedAsset?.eligible) {
        return false;
    }

    if (handoverMode.value === 'remote') {
        return (
            selectedRecipient.value !== null &&
            !recipientUnavailableInMode(selectedRecipient.value)
        );
    }

    if (recipientType.value === 'manual') {
        return manualName.value.trim().length > 0;
    }

    return (
        selectedRecipient.value !== null &&
        !recipientUnavailableInMode(selectedRecipient.value)
    );
});

watch(handoverMode, (mode) => {
    if (mode === 'remote') {
        recipientType.value = 'account';
        clearSignature();

        if (
            selectedRecipient.value &&
            recipientUnavailableInMode(selectedRecipient.value)
        ) {
            clearRecipient();
        }
    }
});

watch(proofType, (next) => {
    if (next !== 'digital_signature') {
        clearSignature();
    }
});

watch(effectiveRecipientEmail, (email) => {
    if (!email) {
        sendReceiptEmail.value = false;
    }
});

function captureSignature(event?: Event): void {
    if (
        handoverMode.value !== 'direct' ||
        proofType.value !== 'digital_signature'
    ) {
        return;
    }

    const pad = signaturePad.value;

    if (!pad) {
        return;
    }

    const { isEmpty, data } = pad.saveSignature();
    signaturePng.value = isEmpty ? '' : data;
    signatureSizeError.value = '';

    if (signaturePngInput.value) {
        signaturePngInput.value.value = signaturePng.value;
    }

    if (signaturePng.value.length > maxSignatureBytes) {
        event?.preventDefault();
        signaturePng.value = '';

        if (signaturePngInput.value) {
            signaturePngInput.value.value = '';
        }

        signatureSizeError.value =
            "We couldn't save this signature because it has too much detail. Please clear it and sign again with fewer strokes.";
    }
}

function clearSignature(): void {
    signaturePad.value?.clearSignature();
    signaturePng.value = '';
    signatureSizeError.value = '';

    if (signaturePngInput.value) {
        signaturePngInput.value.value = '';
    }
}

function applyManualSuggestion(suggestion: ManualRecipientSuggestion): void {
    manualName.value = suggestion.name;
    manualDepartment.value = suggestion.department ?? '';
    manualPosition.value = suggestion.position ?? '';
    manualEmail.value = suggestion.email ?? '';
    showManualSuggestions.value = false;
}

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
    if (recipientUnavailableInMode(user)) {
        return;
    }

    selectedRecipientId.value = user.id;
    selectedRecipientSnapshot.value = user;
}

function clearRecipient(): void {
    selectedRecipientId.value = null;
    selectedRecipientSnapshot.value = null;
}

watch(
    () => props.users,
    () => {
        const current = props.users.find(
            (user) => user.id === selectedRecipientId.value,
        );

        if (current && recipientUnavailableInMode(current)) {
            clearRecipient();
        }
    },
);

function onHandoverCompleted(): void {
    isResettingSearches = true;

    try {
        window.clearTimeout(timers.asset);
        window.clearTimeout(timers.recipient);
        clearRecipient();
        clearSignature();
        assetSearch.value = '';
        recipientSearch.value = '';
        manualName.value = '';
        manualDepartment.value = '';
        manualPosition.value = '';
        manualEmail.value = '';
        sendReceiptEmail.value = false;
        scanFeedback.value = '';
        dismissedCompletedId.value = null;
    } finally {
        isResettingSearches = false;
    }
}

// ── Pending handover actions ──
const cancelTarget = ref<RecentRow | null>(null);
const cancelDialogOpen = shallowRef(false);
const cancelForm = useForm({ cancellation_reason: '' });
const resendingId = shallowRef<number | null>(null);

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

// ── 1-Click Mark Returned action ──
const returnTarget = ref<RecentRow | null>(null);
const returnDialogOpen = shallowRef(false);
const returnForm = useForm<{
    return_condition: ReturnCondition;
    return_notes: string;
}>({
    return_condition: 'good',
    return_notes: '',
});

function openReturnDialog(row: RecentRow): void {
    returnTarget.value = row;
    returnForm.reset();
    returnForm.clearErrors();
    returnForm.return_condition = 'good';
    returnForm.return_notes = '';
    returnDialogOpen.value = true;
}

function confirmReturn(): void {
    if (!returnTarget.value) {
        return;
    }

    returnForm.post(handoverReturn(returnTarget.value.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            returnDialogOpen.value = false;
            returnTarget.value = null;
        },
    });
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
        return 'No position assigned';
    }

    return position.department
        ? `${position.title}, ${position.department}`
        : position.title;
}

function recipientContextLabel(row: RecentRow): string {
    const parts = [
        row.recipient_display_position,
        row.recipient_display_department,
    ].filter(Boolean);

    return parts.join(', ');
}

function formatStatus(value: string | null): string {
    return statusLabel(value) || '—';
}

const statusMeta: Record<
    HandoverStatus,
    { label: string; classes: string; stripe: string }
> = {
    pending: {
        label: 'Waiting for Approval',
        classes:
            'border-status-warning/30 bg-status-warning/10 text-status-warning',
        stripe: 'bg-status-warning',
    },
    verified: {
        label: 'With Recipient',
        classes:
            'border-status-success/30 bg-status-success/10 text-status-success',
        stripe: 'bg-status-success',
    },
    returned: {
        label: 'Returned',
        classes: 'border-primary/25 bg-primary/10 text-primary',
        stripe: 'bg-primary',
    },
    cancelled: {
        label: 'Cancelled',
        classes: 'border-border bg-muted/70 text-muted-foreground',
        stripe: 'bg-muted-foreground/40',
    },
};

const historyTabs: { value: '' | HandoverStatus; label: string }[] = [
    { value: '', label: 'All' },
    { value: 'verified', label: 'With Recipient' },
    { value: 'pending', label: 'Waiting for Approval' },
    { value: 'returned', label: 'Returned' },
    { value: 'cancelled', label: 'Cancelled' },
];

const proofOptions: Array<{
    value: ProofType;
    title: string;
    description: string;
    testId: string;
}> = [
    {
        value: 'none',
        title: 'Quick Record (No Signature)',
        description: 'Fastest option for quick counter borrowing.',
        testId: 'handover-proof-none',
    },
    {
        value: 'paper_form',
        title: 'Signed Paper Form (PAR)',
        description:
            'Records that a physical PUP handover form was signed on paper.',
        testId: 'handover-proof-paper',
    },
    {
        value: 'digital_signature',
        title: 'Sign on Screen',
        description: 'Let the recipient sign directly on this screen.',
        testId: 'handover-proof-signature',
    },
];
</script>

<template>
    <Head title="Handover" />

    <div class="prism-page" data-testid="handover-initiate-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Handover"
                description="Release an asset at the counter right away, or send an approval link by email for staff in another office."
            />
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <button
                    type="button"
                    class="prism-pill min-h-11 cursor-pointer border-status-success/30 bg-status-success/10 px-3 whitespace-nowrap text-status-success transition hover:bg-status-success/15 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-9"
                    @click="historyStatus = 'verified'"
                >
                    <CheckCircle2 aria-hidden="true" class="size-3.5" />
                    {{ counts.active }} with recipient
                </button>
                <button
                    type="button"
                    class="prism-pill min-h-11 cursor-pointer border-status-warning/30 bg-status-warning/10 px-3 whitespace-nowrap text-status-warning transition hover:bg-status-warning/15 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-9"
                    @click="historyStatus = 'pending'"
                >
                    <Clock3 aria-hidden="true" class="size-3.5" />
                    {{ counts.pending }} waiting for approval
                </button>
                <button
                    type="button"
                    class="prism-pill min-h-11 cursor-pointer border-primary/25 bg-primary/10 px-3 whitespace-nowrap text-primary transition hover:bg-primary/15 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-9"
                    @click="historyStatus = 'returned'"
                >
                    <RotateCcw aria-hidden="true" class="size-3.5" />
                    {{ counts.returned_this_month }} returned this month
                </button>
            </div>
        </div>

        <!-- Instant Receipt Download Banner after Direct Handover -->
        <div
            v-if="completedHandover"
            class="flex flex-col gap-3 rounded-xl border border-status-success/35 bg-status-success/10 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between"
            role="status"
            data-testid="handover-completed-banner"
        >
            <div class="flex min-w-0 items-start gap-2.5">
                <CheckCircle2
                    aria-hidden="true"
                    class="mt-0.5 size-5 shrink-0 text-status-success"
                />
                <div class="min-w-0 text-sm">
                    <p class="font-semibold text-foreground">
                        Handover recorded for {{ completedHandover.recipient }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Asset
                        <span class="font-mono text-foreground">{{
                            completedHandover.tag_code
                        }}</span>
                        is now marked In use. Your printable receipt PDF is
                        ready.
                    </p>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <Button as-child size="sm" variant="default">
                    <a
                        :href="handoverReceipt(completedHandover.id).url"
                        data-testid="handover-completed-receipt-link"
                    >
                        <Download aria-hidden="true" class="size-4" />
                        Download Receipt PDF
                    </a>
                </Button>
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    class="size-8"
                    aria-label="Dismiss receipt notice"
                    @click="dismissedCompletedId = completedHandover.id"
                >
                    <X aria-hidden="true" class="size-4" />
                </Button>
            </div>
        </div>

        <div
            class="grid grid-cols-1 items-start gap-5 sm:gap-6 xl:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]"
        >
            <div class="grid min-w-0 grid-cols-1 gap-4">
                <!-- Mode Switcher -->
                <div
                    class="prism-panel p-1.5"
                    role="tablist"
                    aria-label="Handover method"
                >
                    <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="handoverMode === 'direct'"
                            data-testid="handover-mode-direct"
                            class="flex min-h-12 cursor-pointer items-start gap-3 rounded-lg px-3.5 py-2.5 text-left transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                handoverMode === 'direct'
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'text-foreground hover:bg-muted/60'
                            "
                            @click="handoverMode = 'direct'"
                        >
                            <Zap
                                aria-hidden="true"
                                class="mt-0.5 size-4 shrink-0"
                            />
                            <span class="min-w-0">
                                <span
                                    class="block text-sm leading-tight font-semibold"
                                    >Direct Handover (Instant)</span
                                >
                                <span
                                    class="mt-0.5 block text-xs leading-snug"
                                    :class="
                                        handoverMode === 'direct'
                                            ? 'text-primary-foreground/85'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    Best for counter release. Updates custody
                                    right away.
                                </span>
                            </span>
                        </button>

                        <button
                            type="button"
                            role="tab"
                            :aria-selected="handoverMode === 'remote'"
                            data-testid="handover-mode-remote"
                            class="flex min-h-12 cursor-pointer items-start gap-3 rounded-lg px-3.5 py-2.5 text-left transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                handoverMode === 'remote'
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'text-foreground hover:bg-muted/60'
                            "
                            @click="handoverMode = 'remote'"
                        >
                            <Mail
                                aria-hidden="true"
                                class="mt-0.5 size-4 shrink-0"
                            />
                            <span class="min-w-0">
                                <span
                                    class="block text-sm leading-tight font-semibold"
                                    >Email Approval (Remote)</span
                                >
                                <span
                                    class="mt-0.5 block text-xs leading-snug"
                                    :class="
                                        handoverMode === 'remote'
                                            ? 'text-primary-foreground/85'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    Send an approval link to a staff member in
                                    another office.
                                </span>
                            </span>
                        </button>
                    </div>
                </div>

                <Form
                    v-bind="HandoverController.store.form()"
                    v-slot="{ errors, processing }"
                    class="grid min-w-0 grid-cols-1 gap-4"
                    @submit="captureSignature($event)"
                    @success="onHandoverCompleted"
                >
                    <input
                        type="hidden"
                        name="handover_mode"
                        :value="handoverMode"
                    />
                    <input
                        type="hidden"
                        name="recipient_type"
                        :value="
                            handoverMode === 'remote'
                                ? 'account'
                                : recipientType
                        "
                    />
                    <input
                        type="hidden"
                        name="proof_type"
                        :value="
                            handoverMode === 'remote'
                                ? 'digital_signature'
                                : proofType
                        "
                    />
                    <input
                        type="hidden"
                        name="asset_tag_code"
                        :value="selectedTag"
                    />
                    <input
                        type="hidden"
                        name="to_user_id"
                        :value="
                            recipientType === 'account' ||
                            handoverMode === 'remote'
                                ? (selectedRecipientId ?? '')
                                : ''
                        "
                    />
                    <input
                        ref="signaturePngInput"
                        type="hidden"
                        name="signature_png"
                        :value="signaturePng"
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
                                    Choose an asset
                                </h2>
                                <p class="mt-0.5 text-sm text-muted-foreground">
                                    Scan its QR code, enter the asset tag, or
                                    search by item name, office, or location.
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
                                                >{{
                                                    selectedAsset.tag_code
                                                }}</span
                                            >
                                            <span
                                                v-if="selectedAsset.category"
                                                class="min-w-0"
                                                >·
                                                {{
                                                    selectedAsset.category
                                                }}</span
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
                                        <dt
                                            class="text-xs text-muted-foreground"
                                        >
                                            Current custody
                                        </dt>
                                        <dd class="font-medium">
                                            {{
                                                positionLabel(
                                                    selectedAsset.position,
                                                )
                                            }}
                                        </dd>
                                        <dd
                                            class="text-xs text-muted-foreground"
                                        >
                                            <template
                                                v-if="
                                                    selectedAsset.accountable_person
                                                "
                                            >
                                                With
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
                                                    selectedAsset
                                                        .position_holders.length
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
                                                Property &amp; Supply Office
                                            </template>
                                        </dd>
                                    </div>
                                    <div class="min-w-0">
                                        <dt
                                            class="text-xs text-muted-foreground"
                                        >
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
                                    <div
                                        class="flex items-start gap-2 font-medium"
                                    >
                                        <XCircle
                                            aria-hidden="true"
                                            class="mt-0.5 size-4 shrink-0"
                                        />
                                        This asset cannot be handed over right
                                        now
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
                                        Approval link sent to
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
                                        }}. Cancel it in the handover history to
                                        start over.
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
                                            placeholder="Search by item name or asset tag"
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
                                            description="Point your camera at the QR code on the asset, or type the asset tag."
                                            trigger-test-id="handover-scan-button"
                                            @scanned="applyScannedTag"
                                        />
                                        <OcrAssistButton
                                            label="Scan text from label"
                                            title="Scan text from label"
                                            description="Check the asset tag or serial number we scanned, then pick the matching asset below."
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
                                        >We couldn't find an asset with the tag
                                        “{{ filters.asset }}”. Check the label
                                        or search by name.</span
                                    >
                                </p>

                                <ul
                                    v-if="assetOptions.length"
                                    class="max-h-72 divide-y divide-border overflow-y-auto rounded-lg border border-border"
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
                                                    :title="
                                                        asset.name ?? undefined
                                                    "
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
                                                    <template
                                                        v-if="asset.location"
                                                    >
                                                        ·
                                                        {{
                                                            asset.location
                                                        }}</template
                                                    >
                                                </div>
                                            </div>
                                            <span
                                                class="prism-pill max-w-full text-left whitespace-nowrap"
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
                                                : 'Active assets ready for handover will appear here.'
                                        }}
                                    </p>
                                </div>
                                <p
                                    v-if="assetOptions.length === 25"
                                    class="text-xs text-muted-foreground"
                                >
                                    Showing the first 25 assets. Enter more
                                    details to narrow your search.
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
                                    Choose recipient
                                </h2>
                                <p class="mt-0.5 text-sm text-muted-foreground">
                                    <template v-if="handoverMode === 'direct'">
                                        Pick an existing PRISM user or type the
                                        borrower's name manually—no account
                                        required.
                                    </template>
                                    <template v-else>
                                        Choose an active staff member with a
                                        PRISM account and an assigned position.
                                    </template>
                                </p>
                            </div>
                        </header>

                        <div class="prism-panel-body grid grid-cols-1 gap-4">
                            <!-- Direct mode recipient source switch -->
                            <div
                                v-if="handoverMode === 'direct'"
                                class="grid grid-cols-1 gap-2 sm:grid-cols-2"
                                role="radiogroup"
                                aria-label="Recipient type"
                            >
                                <button
                                    type="button"
                                    role="radio"
                                    :aria-checked="recipientType === 'account'"
                                    data-testid="handover-recipient-type-account"
                                    class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2 text-left text-sm font-medium transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :class="
                                        recipientType === 'account'
                                            ? 'border-primary bg-primary/10 text-primary'
                                            : 'border-border bg-background text-foreground hover:bg-muted/50'
                                    "
                                    @click="recipientType = 'account'"
                                >
                                    <UserRound
                                        aria-hidden="true"
                                        class="size-4 shrink-0"
                                    />
                                    <span>Existing PRISM Account</span>
                                </button>

                                <button
                                    type="button"
                                    role="radio"
                                    :aria-checked="recipientType === 'manual'"
                                    data-testid="handover-recipient-type-manual"
                                    class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2 text-left text-sm font-medium transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :class="
                                        recipientType === 'manual'
                                            ? 'border-primary bg-primary/10 text-primary'
                                            : 'border-border bg-background text-foreground hover:bg-muted/50'
                                    "
                                    @click="recipientType = 'manual'"
                                >
                                    <UserPlus
                                        aria-hidden="true"
                                        class="size-4 shrink-0"
                                    />
                                    <span>Enter Name Manually</span>
                                </button>
                            </div>

                            <!-- Manual Recipient Inputs (Direct Mode) -->
                            <div
                                v-if="
                                    handoverMode === 'direct' &&
                                    recipientType === 'manual'
                                "
                                class="grid grid-cols-1 gap-3.5"
                            >
                                <div class="relative grid grid-cols-1 gap-1.5">
                                    <Label for="recipient_name"
                                        >Full Name
                                        <span class="text-status-danger"
                                            >*</span
                                        ></Label
                                    >
                                    <Input
                                        id="recipient_name"
                                        v-model="manualName"
                                        name="recipient_name"
                                        type="text"
                                        autocomplete="off"
                                        maxlength="255"
                                        placeholder="e.g., Prof. Maria Elena Santos"
                                        data-testid="handover-manual-name"
                                        @focus="showManualSuggestions = true"
                                    />
                                    <InputError
                                        :message="errors.recipient_name"
                                    />

                                    <!-- Quick auto-suggestions from previous manual entries -->
                                    <div
                                        v-if="
                                            showManualSuggestions &&
                                            filteredManualSuggestions.length
                                        "
                                        class="rounded-lg border border-border bg-card p-2 shadow-sm"
                                        data-testid="handover-manual-suggestions"
                                    >
                                        <div
                                            class="mb-1.5 flex items-center justify-between px-1 text-[11px] font-medium tracking-wide text-muted-foreground uppercase"
                                        >
                                            <span
                                                >Recent manual recipients</span
                                            >
                                            <button
                                                type="button"
                                                class="cursor-pointer text-xs text-muted-foreground normal-case hover:text-foreground"
                                                @click="
                                                    showManualSuggestions = false
                                                "
                                            >
                                                Hide
                                            </button>
                                        </div>
                                        <ul class="divide-y divide-border/70">
                                            <li
                                                v-for="suggestion in filteredManualSuggestions"
                                                :key="suggestion.name"
                                            >
                                                <button
                                                    type="button"
                                                    class="flex min-h-10 w-full cursor-pointer items-center justify-between gap-2 rounded px-2 py-1.5 text-left text-xs transition hover:bg-muted/60"
                                                    @click="
                                                        applyManualSuggestion(
                                                            suggestion,
                                                        )
                                                    "
                                                >
                                                    <span class="min-w-0">
                                                        <span
                                                            class="block font-medium text-foreground"
                                                            >{{
                                                                suggestion.name
                                                            }}</span
                                                        >
                                                        <span
                                                            v-if="
                                                                suggestion.position ||
                                                                suggestion.department
                                                            "
                                                            class="block text-muted-foreground"
                                                        >
                                                            {{
                                                                [
                                                                    suggestion.position,
                                                                    suggestion.department,
                                                                ]
                                                                    .filter(
                                                                        Boolean,
                                                                    )
                                                                    .join(' · ')
                                                            }}
                                                        </span>
                                                    </span>
                                                    <span
                                                        class="shrink-0 text-[11px] font-medium text-primary"
                                                        >Use</span
                                                    >
                                                </button>
                                            </li>
                                        </ul>
                                    </div>
                                </div>

                                <div
                                    class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                                >
                                    <div class="grid grid-cols-1 gap-1.5">
                                        <Label for="recipient_department"
                                            >Office / Department
                                            (optional)</Label
                                        >
                                        <Input
                                            id="recipient_department"
                                            v-model="manualDepartment"
                                            name="recipient_department"
                                            type="text"
                                            maxlength="255"
                                            placeholder="e.g., College of Engineering"
                                            data-testid="handover-manual-department"
                                        />
                                        <InputError
                                            :message="
                                                errors.recipient_department
                                            "
                                        />
                                    </div>
                                    <div class="grid grid-cols-1 gap-1.5">
                                        <Label for="recipient_position"
                                            >Role / Title (optional)</Label
                                        >
                                        <Input
                                            id="recipient_position"
                                            v-model="manualPosition"
                                            name="recipient_position"
                                            type="text"
                                            maxlength="255"
                                            placeholder="e.g., Faculty Member"
                                            data-testid="handover-manual-position"
                                        />
                                        <InputError
                                            :message="errors.recipient_position"
                                        />
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 gap-1.5">
                                    <Label for="recipient_email"
                                        >Email Address (optional)</Label
                                    >
                                    <Input
                                        id="recipient_email"
                                        v-model="manualEmail"
                                        name="recipient_email"
                                        type="email"
                                        maxlength="255"
                                        placeholder="Optional — only needed if sending a receipt copy"
                                        data-testid="handover-manual-email"
                                    />
                                    <InputError
                                        :message="errors.recipient_email"
                                    />
                                </div>
                            </div>

                            <!-- Registered PRISM Account Picker -->
                            <template v-else>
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
                                            <div
                                                class="text-xs text-muted-foreground"
                                            >
                                                {{
                                                    positionLabel(
                                                        selectedRecipient.position,
                                                    )
                                                }}
                                            </div>
                                            <div
                                                class="text-xs text-muted-foreground"
                                            >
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
                                            placeholder="Search by name, email, or office"
                                            class="rounded-lg pl-9"
                                        />
                                    </div>
                                    <ul
                                        v-if="users.length"
                                        class="max-h-64 divide-y divide-border overflow-y-auto rounded-lg border border-border"
                                        aria-label="Matching recipients"
                                        data-testid="handover-recipient-options"
                                    >
                                        <li
                                            v-for="user in users"
                                            :key="user.id"
                                        >
                                            <button
                                                type="button"
                                                class="flex min-h-11 w-full cursor-pointer flex-col gap-1.5 px-3 py-2.5 text-left transition hover:bg-muted/50 focus-visible:bg-muted/60 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60 disabled:hover:bg-transparent sm:flex-row sm:flex-wrap sm:items-start sm:justify-between sm:gap-x-3"
                                                :disabled="
                                                    Boolean(
                                                        recipientUnavailableInMode(
                                                            user,
                                                        ),
                                                    )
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
                                                            positionLabel(
                                                                user.position,
                                                            )
                                                        }}
                                                        · {{ user.email }}
                                                    </div>
                                                </div>
                                                <span
                                                    v-if="
                                                        recipientUnavailableInMode(
                                                            user,
                                                        )
                                                    "
                                                    class="prism-pill max-w-full border-border bg-muted/60 text-left whitespace-nowrap text-muted-foreground"
                                                >
                                                    {{
                                                        recipientUnavailableInMode(
                                                            user,
                                                        )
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
                                                recipientSearch
                                                    ? 'No matching recipients'
                                                    : 'No PRISM accounts found'
                                            }}
                                        </p>
                                        <p class="mt-1">
                                            {{
                                                recipientSearch
                                                    ? 'Try another search or switch to Enter Name Manually.'
                                                    : 'Active staff accounts will appear here.'
                                            }}
                                        </p>
                                    </div>
                                </template>
                            </template>

                            <InputError :message="errors.to_user_id" />
                            <InputError :message="errors.recipient_type" />
                        </div>
                    </section>

                    <!-- Step 3: Proof & Completion -->
                    <section
                        class="prism-panel"
                        aria-labelledby="handover-step-confirm"
                    >
                        <header
                            class="flex items-start gap-3 border-b border-border px-4 py-4 sm:px-6"
                        >
                            <span
                                class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground tabular-nums"
                                >3</span
                            >
                            <div class="min-w-0">
                                <h2
                                    id="handover-step-confirm"
                                    class="prism-section-title"
                                >
                                    {{
                                        handoverMode === 'direct'
                                            ? 'Proof of receipt & complete'
                                            : 'Add notes and send approval link'
                                    }}
                                </h2>
                                <p class="mt-0.5 text-sm text-muted-foreground">
                                    {{
                                        handoverMode === 'direct'
                                            ? 'Choose how you want to record confirmation, then complete the handover immediately.'
                                            : 'The recipient will receive a secure approval link by email to review and sign.'
                                    }}
                                </p>
                            </div>
                        </header>

                        <div class="prism-panel-body grid grid-cols-1 gap-4">
                            <!-- Direct Mode: Proof of Receipt Selector -->
                            <div
                                v-if="handoverMode === 'direct'"
                                class="grid grid-cols-1 gap-2"
                                role="radiogroup"
                                aria-label="Proof of receipt"
                            >
                                <Label>Proof of Receipt</Label>
                                <div class="grid grid-cols-1 gap-2">
                                    <button
                                        v-for="option in proofOptions"
                                        :key="option.value"
                                        type="button"
                                        role="radio"
                                        :aria-checked="
                                            proofType === option.value
                                        "
                                        :data-testid="option.testId"
                                        class="flex min-h-12 cursor-pointer items-start gap-3 rounded-lg border px-3.5 py-2.5 text-left transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        :class="
                                            proofType === option.value
                                                ? 'border-primary bg-primary/8'
                                                : 'border-border bg-background hover:bg-muted/50'
                                        "
                                        @click="proofType = option.value"
                                    >
                                        <span
                                            class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full border"
                                            :class="
                                                proofType === option.value
                                                    ? 'border-primary bg-primary'
                                                    : 'border-muted-foreground/40'
                                            "
                                        >
                                            <span
                                                v-if="
                                                    proofType === option.value
                                                "
                                                class="size-1.5 rounded-full bg-primary-foreground"
                                            />
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span
                                                class="flex items-center gap-1.5 text-sm font-medium text-foreground"
                                            >
                                                <Zap
                                                    v-if="
                                                        option.value === 'none'
                                                    "
                                                    aria-hidden="true"
                                                    class="size-3.5 text-primary"
                                                />
                                                <FileCheck2
                                                    v-else-if="
                                                        option.value ===
                                                        'paper_form'
                                                    "
                                                    aria-hidden="true"
                                                    class="size-3.5 text-primary"
                                                />
                                                <PenLine
                                                    v-else
                                                    aria-hidden="true"
                                                    class="size-3.5 text-primary"
                                                />
                                                {{ option.title }}
                                            </span>
                                            <span
                                                class="mt-0.5 block text-xs text-muted-foreground"
                                            >
                                                {{ option.description }}
                                            </span>
                                        </span>
                                    </button>
                                </div>
                                <InputError :message="errors.proof_type" />
                            </div>

                            <!-- Inline Touchpad Signature Pad (only when Sign on Screen is selected) -->
                            <div
                                v-if="
                                    handoverMode === 'direct' &&
                                    proofType === 'digital_signature'
                                "
                                class="rounded-lg border border-border bg-muted/20 p-3.5"
                            >
                                <div
                                    class="mb-2 flex items-center justify-between gap-2"
                                >
                                    <span
                                        class="text-xs font-medium text-foreground"
                                        >Recipient Signature</span
                                    >
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        class="h-7 px-2 text-xs"
                                        @click="clearSignature"
                                    >
                                        Clear signature
                                    </Button>
                                </div>
                                <div
                                    class="overflow-hidden rounded-lg border border-input bg-white"
                                    data-testid="direct-handover-signature-pad"
                                    @mouseup="captureSignature()"
                                    @touchend="captureSignature()"
                                >
                                    <VueSignaturePad
                                        ref="signaturePad"
                                        width="100%"
                                        height="180px"
                                    />
                                </div>
                                <p class="mt-1.5 text-xs text-muted-foreground">
                                    Ask the recipient to sign above using a
                                    finger, stylus, or mouse.
                                </p>
                                <InputError :message="signatureSizeError" />
                                <InputError :message="errors.signature_png" />
                            </div>

                            <!-- Notes -->
                            <div class="grid grid-cols-1 gap-1.5">
                                <Label for="notes">Notes (optional)</Label>
                                <textarea
                                    id="notes"
                                    name="notes"
                                    rows="2"
                                    maxlength="2000"
                                    placeholder="Example: Includes power adapter, remote control, and carrying bag."
                                    class="prism-field"
                                />
                                <InputError :message="errors.notes" />
                            </div>

                            <!-- Optional Read-Only Email Receipt Copy (Direct Mode) -->
                            <div
                                v-if="
                                    handoverMode === 'direct' &&
                                    effectiveRecipientEmail
                                "
                                class="rounded-lg border border-border bg-muted/30 p-3"
                            >
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 text-sm"
                                >
                                    <input
                                        v-model="sendReceiptEmail"
                                        type="checkbox"
                                        name="send_receipt_email"
                                        value="1"
                                        data-testid="handover-send-receipt-email"
                                        class="mt-0.5 size-4 rounded border-input accent-primary"
                                    />
                                    <span class="min-w-0">
                                        <span
                                            class="block font-medium text-foreground"
                                            >Send a copy of the receipt by
                                            email</span
                                        >
                                        <span
                                            class="mt-0.5 block text-xs text-muted-foreground"
                                        >
                                            Sends a read-only confirmation
                                            receipt to
                                            <span
                                                class="font-medium text-foreground"
                                                >{{
                                                    effectiveRecipientEmail
                                                }}</span
                                            >
                                            (no sign-in needed). Never delays or
                                            blocks completion.
                                        </span>
                                    </span>
                                </label>
                            </div>

                            <!-- Remote Mode Helper Notice -->
                            <div
                                v-if="handoverMode === 'remote'"
                                class="flex items-start gap-2 rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground"
                            >
                                <ShieldCheck
                                    aria-hidden="true"
                                    class="mt-0.5 size-4 shrink-0 text-primary"
                                />
                                <p class="min-w-0">
                                    We will email an approval link to the
                                    recipient. Custody updates only after they
                                    sign in and confirm. While waiting, you can
                                    resend the link or cancel it anytime.
                                </p>
                            </div>

                            <div
                                class="sticky bottom-4 z-10 rounded-xl border border-border bg-background/95 p-3 shadow-elevated backdrop-blur md:static md:border-0 md:bg-transparent md:p-0 md:shadow-none"
                            >
                                <Button
                                    v-if="handoverMode === 'direct'"
                                    type="submit"
                                    :disabled="processing || !canSubmit"
                                    data-testid="complete-direct-handover-button"
                                    class="h-auto w-full font-semibold whitespace-normal"
                                >
                                    <CheckCircle2 aria-hidden="true" />
                                    <span class="min-w-0 wrap-anywhere">{{
                                        processing
                                            ? 'Recording handover…'
                                            : effectiveRecipientName
                                              ? `Complete Handover to ${effectiveRecipientName}`
                                              : 'Complete Handover'
                                    }}</span>
                                </Button>
                                <Button
                                    v-else
                                    type="submit"
                                    :disabled="processing || !canSubmit"
                                    data-test="send-verification-button"
                                    data-testid="send-verification-button"
                                    class="h-auto w-full font-semibold whitespace-normal"
                                >
                                    <Send aria-hidden="true" />
                                    <span class="min-w-0 wrap-anywhere">{{
                                        processing
                                            ? 'Sending approval link…'
                                            : selectedRecipient
                                              ? `Send Approval Link to ${selectedRecipient.name}`
                                              : 'Send Approval Link'
                                    }}</span>
                                </Button>
                                <p
                                    v-if="!canSubmit && !processing"
                                    class="mt-2 text-center text-xs text-muted-foreground"
                                >
                                    {{
                                        !selectedAsset
                                            ? 'Choose an asset to continue.'
                                            : !selectedAsset.eligible
                                              ? 'Choose an asset that is ready for handover.'
                                              : handoverMode === 'direct' &&
                                                  recipientType === 'manual'
                                                ? 'Enter the recipient’s full name to continue.'
                                                : 'Choose a recipient to continue.'
                                    }}
                                </p>
                            </div>
                        </div>
                    </section>
                </Form>
            </div>

            <!-- History Column -->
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
                            placeholder="Search by item, tag, recipient, or office"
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
                                            'Property Office'
                                        }}
                                        →
                                        <span
                                            class="font-medium text-foreground"
                                            >{{
                                                row.recipient_display_name
                                            }}</span
                                        >
                                        <template
                                            v-if="recipientContextLabel(row)"
                                        >
                                            ({{
                                                recipientContextLabel(row)
                                            }})</template
                                        >
                                    </span>
                                </div>
                                <div
                                    class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px]"
                                >
                                    <span
                                        class="inline-flex items-center rounded-md border border-border bg-muted/40 px-1.5 py-0.5 whitespace-nowrap text-muted-foreground"
                                    >
                                        {{ row.proof_label }}
                                    </span>
                                    <span
                                        v-if="row.is_manual_recipient"
                                        class="inline-flex items-center rounded-md border border-border bg-muted/40 px-1.5 py-0.5 whitespace-nowrap text-muted-foreground"
                                    >
                                        Manual entry
                                    </span>
                                </div>
                            </div>
                            <span
                                class="prism-pill shrink-0 whitespace-nowrap"
                                :class="statusMeta[row.status].classes"
                            >
                                {{ statusMeta[row.status].label }}
                            </span>
                        </div>

                        <div
                            class="mt-2 space-y-0.5 text-xs wrap-break-word text-muted-foreground tabular-nums"
                        >
                            <div>
                                {{
                                    row.handover_mode === 'direct'
                                        ? 'Recorded'
                                        : 'Sent'
                                }}
                                {{ formatDateTime(row.initiated_at) }}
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
                                    {{
                                        formatDateTime(row.last_sent_at)
                                    }}</template
                                >
                            </div>
                            <div
                                v-if="row.status === 'verified'"
                                class="text-status-success"
                            >
                                Completed {{ formatDateTime(row.verified_at) }}
                            </div>
                            <div
                                v-if="row.status === 'returned'"
                                class="text-primary"
                            >
                                Returned {{ formatDateTime(row.returned_at) }}
                                <template v-if="row.returned_by">
                                    · Received by
                                    {{ row.returned_by }}</template
                                >
                                <template v-if="row.return_condition_label">
                                    · {{ row.return_condition_label }}</template
                                >
                                <div
                                    v-if="row.return_notes"
                                    class="text-muted-foreground"
                                >
                                    Return note: “{{ row.return_notes }}”
                                </div>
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

                        <!-- Row Actions -->
                        <div class="prism-actions mt-3">
                            <template v-if="row.status === 'pending'">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    :disabled="resendingId === row.id"
                                    data-testid="handover-resend-button"
                                    @click="resendLink(row)"
                                >
                                    <Send aria-hidden="true" />
                                    Resend approval link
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
                            </template>

                            <template
                                v-else-if="
                                    row.status === 'verified' ||
                                    row.status === 'returned'
                                "
                            >
                                <Button
                                    v-if="row.can_mark_returned"
                                    type="button"
                                    variant="default"
                                    size="sm"
                                    data-testid="handover-mark-returned-button"
                                    @click="openReturnDialog(row)"
                                >
                                    <RotateCcw aria-hidden="true" />
                                    Mark Returned
                                </Button>
                                <Button as-child variant="outline" size="sm">
                                    <a
                                        :href="handoverReceipt(row.id).url"
                                        data-testid="handover-receipt-pdf-button"
                                    >
                                        <Download aria-hidden="true" />
                                        Receipt PDF
                                    </a>
                                </Button>
                            </template>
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
                                : 'Complete your first handover to track custody and returns here.'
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

        <!-- Mark Returned Dialog -->
        <Dialog v-model:open="returnDialogOpen">
            <DialogContent
                class="sm:max-w-md"
                data-testid="handover-return-dialog"
            >
                <DialogHeader>
                    <DialogTitle>Mark asset as returned</DialogTitle>
                    <DialogDescription class="wrap-break-word">
                        Confirm that
                        <span class="font-medium text-foreground">{{
                            returnTarget?.asset_name
                        }}</span>
                        (<span class="font-mono">{{
                            returnTarget?.tag_code
                        }}</span
                        >) has been returned by
                        <span class="font-medium text-foreground">{{
                            returnTarget?.recipient_display_name
                        }}</span
                        >.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid grid-cols-1 gap-4">
                    <div
                        class="grid grid-cols-1 gap-2"
                        role="radiogroup"
                        aria-label="Returned condition"
                    >
                        <Label required>Returned Condition</Label>
                        <button
                            type="button"
                            role="radio"
                            :aria-checked="
                                returnForm.return_condition === 'good'
                            "
                            data-testid="return-condition-good"
                            class="flex min-h-12 cursor-pointer items-start gap-3 rounded-lg border px-3 py-2.5 text-left transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                returnForm.return_condition === 'good'
                                    ? 'border-status-success bg-status-success/10'
                                    : 'border-border hover:bg-muted/50'
                            "
                            @click="returnForm.return_condition = 'good'"
                        >
                            <CheckCircle2
                                aria-hidden="true"
                                class="mt-0.5 size-4 shrink-0 text-status-success"
                            />
                            <span class="min-w-0">
                                <span
                                    class="block text-sm font-medium text-foreground"
                                    >Available (Good Condition)</span
                                >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Restores the item to Available so it can be
                                    borrowed or booked again.</span
                                >
                            </span>
                        </button>

                        <button
                            type="button"
                            role="radio"
                            :aria-checked="
                                returnForm.return_condition === 'unusable'
                            "
                            data-testid="return-condition-unusable"
                            class="flex min-h-12 cursor-pointer items-start gap-3 rounded-lg border px-3 py-2.5 text-left transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                returnForm.return_condition === 'unusable'
                                    ? 'border-status-danger bg-status-danger/10'
                                    : 'border-border hover:bg-muted/50'
                            "
                            @click="returnForm.return_condition = 'unusable'"
                        >
                            <CircleAlert
                                aria-hidden="true"
                                class="mt-0.5 size-4 shrink-0 text-status-danger"
                            />
                            <span class="min-w-0">
                                <span
                                    class="block text-sm font-medium text-foreground"
                                    >Unusable (Needs Repair)</span
                                >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Flags the item as Unusable so it is held
                                    for inspection or repair.</span
                                >
                            </span>
                        </button>
                        <InputError
                            :message="returnForm.errors.return_condition"
                        />
                    </div>

                    <div class="grid grid-cols-1 gap-1.5">
                        <Label for="return-notes"
                            >Return Notes (optional)</Label
                        >
                        <textarea
                            id="return-notes"
                            v-model="returnForm.return_notes"
                            rows="3"
                            maxlength="1000"
                            placeholder="Example: Returned complete with charger, or Missing HDMI cable."
                            data-testid="return-notes-input"
                            class="prism-field"
                        />
                        <InputError :message="returnForm.errors.return_notes" />
                    </div>
                </div>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="ghost">Cancel</Button>
                    </DialogClose>
                    <Button
                        type="button"
                        :disabled="returnForm.processing"
                        data-testid="handover-return-confirm"
                        @click="confirmReturn"
                    >
                        <RotateCcw aria-hidden="true" />
                        {{
                            returnForm.processing
                                ? 'Saving return…'
                                : 'Confirm Return'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Cancel Pending Handover Dialog -->
        <Dialog v-model:open="cancelDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Cancel this handover?</DialogTitle>
                    <DialogDescription class="wrap-break-word">
                        {{ cancelTarget?.asset_name }} ({{
                            cancelTarget?.tag_code
                        }}) will stay with its current office, and the approval
                        link sent to
                        {{
                            cancelTarget?.recipient_display_name ??
                            'the recipient'
                        }}
                        will stop working. This is recorded in the activity log.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid grid-cols-1 gap-1.5">
                    <Label for="cancellation-reason" required>Reason</Label>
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
