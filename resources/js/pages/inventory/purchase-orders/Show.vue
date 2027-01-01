<script setup lang="ts">
import { Form, Head, Link, useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    Building2,
    CheckCheck,
    CheckCircle2,
    ExternalLink,
    FileSpreadsheet,
    Minus,
    PackageCheck,
    Plus,
    RotateCcw,
    Search,
    Send,
    Truck,
    UserCheck,
    XCircle,
} from 'lucide-vue-next';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import PurchaseOrderController from '@/actions/App/Http/Controllers/Inventory/PurchaseOrderController';
import SupplierController from '@/actions/App/Http/Controllers/Inventory/SupplierController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';

const QrScannerDialog = defineAsyncComponent(
    () => import('@/components/inventory/QrScannerDialog.vue'),
);
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDisplayDate, manilaCalendarDate } from '@/lib/dateFormatting';
import { statusLabel } from '@/lib/statusLabels';
import {
    index as purchaseOrdersIndex,
    show as purchaseOrdersShow,
} from '@/routes/inventory/purchase-orders';
import { index as receivingIndex } from '@/routes/inventory/receiving';

type PurchaseOrderLineItem = {
    id: number;
    product_id: number;
    product?: {
        id: number;
        sku: string;
        name: string;
        type?: string | null;
        variant?: string | null;
        unit?: string | null;
        category?: string | null;
        on_hand_qty?: number | null;
    } | null;
    qty_ordered: number;
    qty_received: number;
    qty_remaining: number;
    unit_price: number;
    subtotal: number;
    progress_pct: number;
};

type PurchaseOrderPayload = {
    id: number;
    po_number: string;
    status: string;
    status_label?: string;
    subtotal: number;
    tax: number;
    total_amount: number;
    expected_delivery_at?: string | null;
    sent_at?: string | null;
    received_at?: string | null;
    notes?: string | null;
    progress_pct: number;
    supplier?: {
        id: number;
        name: string;
        contact_person?: string | null;
        email?: string | null;
        phone?: string | null;
        payment_terms?: string | null;
        lead_time_days?: number | null;
    } | null;
    requester?: {
        name: string;
        email: string;
    } | null;
    approver?: {
        name: string;
        email: string;
    } | null;
    lines: PurchaseOrderLineItem[];
};

const props = defineProps<{
    purchaseOrder: PurchaseOrderPayload;
    can: {
        send: boolean;
        receive: boolean;
        cancel: boolean;
    };
}>();

defineOptions({
    name: 'InventoryPurchaseOrderShowPage',
    layout: {
        breadcrumbs: [
            { title: 'Purchase orders', href: purchaseOrdersIndex() },
            { title: 'Details', href: purchaseOrdersShow(0) },
        ],
    },
});

type ReceiveLineFormState = {
    purchase_order_line_id: number;
    product_type: string;
    qty_remaining: number;
    qty_received: string;
    reference_no: string;
    received_at: string;
    expires_at: string;
    tag_codes_text: string;
    notes: string;
};

const receiveForm = useForm<{
    lines: ReceiveLineFormState[];
    idempotency_key: string;
}>({
    lines: props.purchaseOrder.lines.map((line) => ({
        purchase_order_line_id: line.id,
        product_type: line.product?.type ?? 'consumable',
        qty_remaining: line.qty_remaining,
        qty_received: '',
        reference_no: '',
        received_at: '',
        expires_at: '',
        tag_codes_text: '',
        notes: '',
    })),
    idempotency_key: '',
});

watch(
    () => props.purchaseOrder.lines,
    (latestLines) => {
        const remainingById = new Map(
            latestLines.map((line) => [line.id, line.qty_remaining]),
        );

        for (const formLine of receiveForm.lines) {
            const latestRemaining = remainingById.get(
                formLine.purchase_order_line_id,
            );

            if (latestRemaining !== undefined) {
                formLine.qty_remaining = latestRemaining;
            }
        }
    },
);

const receiveSearchQuery = ref('');
const sharedReferenceNo = ref('');
const sharedReceivedAt = ref(manilaCalendarDate());
const receiveFeedback = ref<{
    type: 'info' | 'warning' | 'success';
    text: string;
} | null>(null);

function showReceiveFeedback(
    text: string,
    type: 'info' | 'warning' | 'success' = 'info',
): void {
    receiveFeedback.value = { type, text };
    setTimeout(() => {
        if (receiveFeedback.value?.text === text) {
            receiveFeedback.value = null;
        }
    }, 4500);
}

const receiveErrors = computed(
    () => receiveForm.errors as Record<string, string | undefined>,
);

const totalOrderedUnits = computed(() =>
    props.purchaseOrder.lines.reduce((sum, l) => sum + l.qty_ordered, 0),
);

const totalReceivedUnits = computed(() =>
    props.purchaseOrder.lines.reduce((sum, l) => sum + l.qty_received, 0),
);

const totalRemainingUnits = computed(() =>
    props.purchaseOrder.lines.reduce((sum, l) => sum + l.qty_remaining, 0),
);

const filteredReceiveIndices = computed<number[]>(() => {
    const q = receiveSearchQuery.value.trim().toLowerCase();

    return props.purchaseOrder.lines
        .map((line, index) => ({ line, index }))
        .filter(({ line }) => {
            if (!q) {
                return true;
            }

            const sku = line.product?.sku?.toLowerCase() ?? '';
            const name = line.product?.name?.toLowerCase() ?? '';

            return sku.includes(q) || name.includes(q);
        })
        .map(({ index }) => index);
});

const pendingReceiptSummary = computed(() => {
    let activeLines = 0;
    let totalReceivingNow = 0;

    receiveForm.lines.forEach((line) => {
        if (line.product_type === 'asset') {
            const tags = parseTagCodes(line.tag_codes_text);

            if (tags.length > 0) {
                activeLines += 1;
                totalReceivingNow += tags.length;
            }
        } else {
            const qty = Number(line.qty_received || 0);

            if (qty > 0) {
                activeLines += 1;
                totalReceivingNow += qty;
            }
        }
    });

    return { activeLines, totalReceivingNow };
});

function createIdempotencyKey(): string {
    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
    ) {
        return crypto.randomUUID();
    }

    return `po-${props.purchaseOrder.id}-${Date.now()}`;
}

function parseTagCodes(value: string): string[] {
    return value
        .split(/\r?\n|,/)
        .map((entry) => entry.trim())
        .filter(Boolean);
}

function appendLineAssetTag(index: number, rawCode: string): void {
    const lineState = receiveForm.lines[index];

    if (!lineState) {
        return;
    }

    const cleaned = rawCode.trim();

    if (!cleaned) {
        return;
    }

    const currentTags = parseTagCodes(lineState.tag_codes_text);

    if (currentTags.includes(cleaned)) {
        showReceiveFeedback(
            `Asset tag "${cleaned}" is already entered for this item.`,
            'warning',
        );

        return;
    }

    if (currentTags.length >= lineState.qty_remaining) {
        showReceiveFeedback(
            `You have already entered all remaining asset tags for this item (${lineState.qty_remaining}).`,
            'warning',
        );

        return;
    }

    lineState.tag_codes_text = [...currentTags, cleaned].join('\n');
    showReceiveFeedback(`Asset tag "${cleaned}" added.`, 'success');
}

function fillLineRemaining(index: number): void {
    const lineState = receiveForm.lines[index];

    if (
        !lineState ||
        lineState.product_type === 'asset' ||
        lineState.qty_remaining < 1
    ) {
        return;
    }

    lineState.qty_received = String(lineState.qty_remaining);
}

function adjustReceiveQty(index: number, delta: number): void {
    const lineState = receiveForm.lines[index];

    if (
        !lineState ||
        lineState.product_type === 'asset' ||
        lineState.qty_remaining < 1
    ) {
        return;
    }

    const current = Math.max(0, Number(lineState.qty_received) || 0);
    const next = Math.min(
        lineState.qty_remaining,
        Math.max(0, current + delta),
    );
    lineState.qty_received = next > 0 ? String(next) : '';
}

function fillAllRemainingQuantities(): void {
    let updatedCount = 0;
    receiveForm.lines.forEach((line) => {
        if (line.product_type !== 'asset' && line.qty_remaining > 0) {
            line.qty_received = String(line.qty_remaining);
            updatedCount += 1;
        }
    });

    if (updatedCount > 0) {
        showReceiveFeedback(
            `Remaining quantities filled in for ${updatedCount} ${updatedCount === 1 ? 'supply item' : 'supply items'}.`,
            'success',
        );
    } else {
        showReceiveFeedback(
            'There are no remaining supplies to fill in. For assets, enter one asset tag each.',
            'info',
        );
    }
}

function clearAllReceivingQuantities(): void {
    receiveForm.lines.forEach((line) => {
        line.qty_received = '';
        line.tag_codes_text = '';
    });
    showReceiveFeedback('Quantities and asset tags cleared.', 'info');
}

function applySharedMetadataToAll(): void {
    receiveForm.lines.forEach((line) => {
        if (line.qty_remaining > 0) {
            if (sharedReferenceNo.value.trim() !== '') {
                line.reference_no = sharedReferenceNo.value.trim();
            }

            if (sharedReceivedAt.value !== '') {
                line.received_at = sharedReceivedAt.value;
            }
        }
    });
    showReceiveFeedback(
        'Reference number and date received applied to all remaining items.',
        'success',
    );
}

function handleProductScanOrQuickMatch(rawCode: string): void {
    const cleaned = rawCode.trim();

    if (!cleaned) {
        return;
    }

    const matchedIndex = props.purchaseOrder.lines.findIndex(
        (line) =>
            line.product?.sku?.toLowerCase() === cleaned.toLowerCase() ||
            line.product?.name?.toLowerCase() === cleaned.toLowerCase(),
    );

    if (matchedIndex === -1) {
        showReceiveFeedback(
            `"${cleaned}" doesn't match any item on this purchase order. Enter the exact product code or name.`,
            'warning',
        );

        return;
    }

    const poLine = props.purchaseOrder.lines[matchedIndex];
    const formLine = receiveForm.lines[matchedIndex];

    if (poLine.qty_remaining <= 0) {
        showReceiveFeedback(
            `${poLine.product?.sku} has already been fully received (${poLine.qty_received} of ${poLine.qty_ordered}).`,
            'warning',
        );

        return;
    }

    if (formLine.product_type === 'asset') {
        receiveSearchQuery.value = poLine.product?.sku ?? '';
        showReceiveFeedback(
            `Found ${poLine.product?.sku}. Enter or scan its asset tags below.`,
            'info',
        );

        return;
    }

    const currentQty = Math.max(0, Number(formLine.qty_received) || 0);

    if (currentQty >= poLine.qty_remaining) {
        showReceiveFeedback(
            `${poLine.product?.sku} is already at the maximum remaining quantity (${poLine.qty_remaining}).`,
            'warning',
        );

        return;
    }

    const nextQty = currentQty + 1;
    formLine.qty_received = String(nextQty);
    showReceiveFeedback(
        `${poLine.product?.name} (${poLine.product?.sku}) updated. You are receiving ${nextQty} of ${poLine.qty_remaining}.`,
        'success',
    );
}

function submitReceipt(): void {
    receiveForm.clearErrors();

    const lines = receiveForm.lines
        .map((line) => {
            const tagCodes = parseTagCodes(line.tag_codes_text);
            const qtyReceived =
                line.product_type === 'asset'
                    ? tagCodes.length
                    : Number(line.qty_received || 0);

            if (line.qty_remaining <= 0) {
                return null;
            }

            if (line.product_type === 'asset' && tagCodes.length === 0) {
                return null;
            }

            if (line.product_type !== 'asset' && qtyReceived <= 0) {
                return null;
            }

            return {
                purchase_order_line_id: line.purchase_order_line_id,
                qty_received: qtyReceived > 0 ? qtyReceived : null,
                reference_no:
                    line.reference_no.trim() !== ''
                        ? line.reference_no.trim()
                        : sharedReferenceNo.value.trim() !== ''
                          ? sharedReferenceNo.value.trim()
                          : null,
                received_at: line.received_at || sharedReceivedAt.value || null,
                expires_at:
                    line.product_type === 'consumable'
                        ? line.expires_at || null
                        : null,
                tag_codes: line.product_type === 'asset' ? tagCodes : null,
                notes: line.notes.trim() !== '' ? line.notes.trim() : null,
            };
        })
        .filter((entry): entry is NonNullable<typeof entry> => entry !== null);

    if (lines.length === 0) {
        receiveForm.setError(
            'lines',
            'Enter at least one quantity or asset tag before you continue.',
        );

        return;
    }

    const idempotencyKey = createIdempotencyKey();
    receiveForm.idempotency_key = idempotencyKey;

    receiveForm
        .transform(() => ({
            lines,
            idempotency_key: idempotencyKey,
        }))
        .post(PurchaseOrderController.receive(props.purchaseOrder.id).url, {
            preserveScroll: true,
        });
}

function statusVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'received') {
        return 'default';
    }

    if (status === 'sent' || status === 'partial') {
        return 'secondary';
    }

    if (status === 'cancelled') {
        return 'destructive';
    }

    return 'outline';
}

function formatDate(value?: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString();
}

function formatMoney(value: number): string {
    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        minimumFractionDigits: 2,
    }).format(value || 0);
}

const lifecycleSteps = computed(() => {
    const status = props.purchaseOrder.status;

    return [
        {
            key: 'draft',
            label: 'Draft',
            done: true,
            active: status === 'draft',
        },
        {
            key: 'sent',
            label: 'Sent',
            done: ['sent', 'partial', 'received'].includes(status),
            active: status === 'sent',
        },
        {
            key: 'partial',
            label: 'Partially received',
            done: ['partial', 'received'].includes(status),
            active: status === 'partial',
        },
        {
            key: 'received',
            label: 'Received',
            done: status === 'received',
            active: status === 'received',
        },
    ];
});
</script>

<template>
    <div class="prism-page">
        <Head :title="purchaseOrder.po_number" />

        <div class="prism-page-header">
            <div class="flex min-w-0 flex-wrap items-start gap-3">
                <Heading
                    variant="small"
                    :title="purchaseOrder.po_number"
                    description="Review this purchase order and track its delivery."
                    class="min-w-0 wrap-break-word"
                /><Badge
                    :variant="statusVariant(purchaseOrder.status)"
                    class="sm:mt-2"
                    >{{ statusLabel(purchaseOrder.status) }}</Badge
                >
            </div>
            <div class="prism-actions">
                <Form
                    v-if="can.send && purchaseOrder.status === 'draft'"
                    v-bind="PurchaseOrderController.send.form(purchaseOrder.id)"
                    v-slot="{ processing }"
                >
                    <Button
                        type="submit"
                        :disabled="processing"
                        class="w-full sm:w-auto"
                    >
                        <Send class="size-4" />
                        {{ processing ? 'Sending…' : 'Send to supplier' }}
                    </Button>
                </Form>

                <Button
                    v-if="
                        can.receive &&
                        ['sent', 'partial'].includes(purchaseOrder.status)
                    "
                    as-child
                    variant="default"
                    class="tabular-nums"
                >
                    <a href="#po-receive-section">
                        <PackageCheck class="size-4" />
                        Receive items ({{ totalRemainingUnits }} left)
                    </a>
                </Button>

                <Button
                    v-if="
                        can.receive &&
                        ['sent', 'partial'].includes(purchaseOrder.status)
                    "
                    as-child
                    variant="secondary"
                >
                    <Link
                        :href="`${receivingIndex().url}?purchase_order_id=${purchaseOrder.id}`"
                    >
                        <Truck class="size-4" />
                        Open in Receiving
                    </Link>
                </Button>

                <Button as-child variant="outline">
                    <Link :href="purchaseOrdersIndex()">
                        <ArrowLeft class="size-4" />
                        Back to purchase orders
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Order progress -->
        <div class="prism-panel prism-panel-body">
            <div
                v-if="purchaseOrder.status === 'cancelled'"
                class="flex items-start gap-2 rounded-lg border border-status-danger/30 bg-status-danger/10 px-4 py-3 text-sm font-medium text-status-danger"
            >
                <XCircle class="mt-0.5 size-4 shrink-0" />
                <span>
                    This purchase order was cancelled. You can no longer receive
                    items for it.
                </span>
            </div>

            <div
                v-else
                class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_320px] xl:items-center"
            >
                <div
                    class="grid grid-cols-1 gap-2 min-[420px]:grid-cols-2 lg:grid-cols-4"
                >
                    <div
                        v-for="(step, idx) in lifecycleSteps"
                        :key="step.key"
                        class="flex min-w-0 items-center gap-2 rounded-lg border px-3 py-2 text-sm"
                        :aria-current="step.active ? 'step' : undefined"
                        :class="
                            step.active
                                ? 'border-primary/40 bg-primary/10 font-semibold text-primary'
                                : step.done
                                  ? 'border-status-success/30 bg-status-success/5 font-medium text-status-success'
                                  : 'border-border bg-muted/20 text-muted-foreground'
                        "
                    >
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums"
                            :class="
                                step.active
                                    ? 'bg-primary text-primary-foreground'
                                    : step.done
                                      ? 'bg-status-success text-card'
                                      : 'bg-muted text-muted-foreground'
                            "
                        >
                            {{ idx + 1 }}
                        </span>
                        <span class="min-w-0 leading-snug">{{
                            step.label
                        }}</span>
                    </div>
                </div>

                <div
                    class="min-w-0 rounded-lg border border-border bg-muted/20 px-4 py-3"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm"
                    >
                        <span class="font-medium text-muted-foreground"
                            >Receiving progress</span
                        >
                        <span
                            class="font-mono text-xs font-semibold tabular-nums"
                            >{{ totalReceivedUnits }} of
                            {{ totalOrderedUnits }} ({{
                                purchaseOrder.progress_pct
                            }}%)</span
                        >
                    </div>
                    <div
                        class="mt-2 h-2 w-full overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            class="h-full rounded-full bg-primary transition-all duration-300"
                            :style="{
                                width: `${Math.min(100, Math.max(0, purchaseOrder.progress_pct))}%`,
                            }"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- Overview Cards Grid (Supplier, Schedule/Audit, Financials) -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-3">
            <!-- Card 1: Supplier Information -->
            <section class="prism-panel prism-panel-body">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3"
                >
                    <div class="flex items-center gap-2">
                        <Building2 class="size-4 shrink-0 text-primary" />
                        <h2 class="prism-section-title">Supplier</h2>
                    </div>
                    <Link
                        v-if="purchaseOrder.supplier"
                        :href="
                            SupplierController.show(purchaseOrder.supplier.id)
                        "
                        class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary hover:underline sm:-my-1.5 sm:min-h-8"
                    >
                        <span>View details</span
                        ><ExternalLink class="size-3.5" />
                    </Link>
                </div>

                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Name</dt>
                        <dd
                            class="min-w-0 text-right font-semibold wrap-break-word text-foreground"
                        >
                            {{ purchaseOrder.supplier?.name ?? '—' }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">
                            Contact person
                        </dt>
                        <dd
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                        >
                            {{ purchaseOrder.supplier?.contact_person ?? '—' }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Email</dt>
                        <dd
                            class="min-w-0 truncate font-medium text-foreground"
                            :title="purchaseOrder.supplier?.email ?? undefined"
                        >
                            {{ purchaseOrder.supplier?.email ?? '—' }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Phone</dt>
                        <dd
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                        >
                            {{ purchaseOrder.supplier?.phone ?? '—' }}
                        </dd>
                    </div>
                </dl>
            </section>

            <!-- Card 2: Order Timeline & Personnel -->
            <section class="prism-panel prism-panel-body">
                <div
                    class="flex items-center gap-2 border-b border-border pb-3"
                >
                    <UserCheck class="size-4 shrink-0 text-primary" />
                    <h2 class="prism-section-title">Approval and dates</h2>
                </div>

                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">
                            Requested by
                        </dt>
                        <dd
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                        >
                            {{ purchaseOrder.requester?.name ?? '—' }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">
                            Approved by
                        </dt>
                        <dd
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                        >
                            {{ purchaseOrder.approver?.name ?? '—' }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">
                            Expected delivery
                        </dt>
                        <dd
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                        >
                            {{
                                formatDisplayDate(
                                    purchaseOrder.expected_delivery_at,
                                )
                            }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">
                            Date sent
                        </dt>
                        <dd
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                        >
                            {{ formatDate(purchaseOrder.sent_at) }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">
                            Date received
                        </dt>
                        <dd
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                        >
                            {{ formatDate(purchaseOrder.received_at) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <!-- Card 3: Financial Breakdown -->
            <section
                class="prism-panel prism-panel-body lg:col-span-2 xl:col-span-1"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3"
                >
                    <div class="flex items-center gap-2">
                        <FileSpreadsheet class="size-4 shrink-0 text-primary" />
                        <h2 class="prism-section-title">Cost summary</h2>
                    </div>
                    <Badge variant="outline"
                        >{{ purchaseOrder.lines.length }}
                        {{
                            purchaseOrder.lines.length === 1 ? 'item' : 'items'
                        }}
                    </Badge>
                </div>

                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Subtotal</dt>
                        <dd
                            class="text-right font-mono font-medium text-foreground tabular-nums"
                        >
                            {{ formatMoney(purchaseOrder.subtotal) }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">
                            Tax or shipping
                        </dt>
                        <dd
                            class="text-right font-mono font-medium text-foreground tabular-nums"
                        >
                            {{ formatMoney(purchaseOrder.tax) }}
                        </dd>
                    </div>
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3"
                    >
                        <dt class="text-sm font-semibold text-foreground">
                            Total
                        </dt>
                        <dd
                            class="font-mono text-base font-bold text-primary tabular-nums"
                        >
                            {{ formatMoney(purchaseOrder.total_amount) }}
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="purchaseOrder.notes"
                    class="mt-4 rounded-lg border border-border bg-muted/25 p-3 text-sm text-muted-foreground"
                >
                    <span class="font-semibold text-foreground">Notes</span>
                    <p class="mt-1 wrap-break-word whitespace-pre-line">
                        {{ purchaseOrder.notes }}
                    </p>
                </div>
            </section>
        </div>

        <!-- Ordered Line Items Section -->
        <section class="prism-panel prism-panel-body">
            <div
                class="flex flex-col gap-3 border-b border-border pb-4 lg:flex-row lg:items-center lg:justify-between"
            >
                <div class="min-w-0">
                    <h2 class="prism-section-title">Items</h2>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        See what was ordered, what has arrived, and what is
                        still expected.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Badge variant="outline">
                        Ordered: {{ totalOrderedUnits }}
                    </Badge>
                    <Badge variant="secondary">
                        Received: {{ totalReceivedUnits }}
                    </Badge>
                    <Badge
                        :variant="
                            totalRemainingUnits > 0 ? 'outline' : 'default'
                        "
                    >
                        Remaining: {{ totalRemainingUnits }}
                    </Badge>
                </div>
            </div>

            <!-- Desktop Table -->
            <div
                class="prism-table-scroll mt-4 hidden rounded-lg border border-border md:block"
            >
                <table class="w-full min-w-[860px] text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-border [&>th]:px-3 [&>th]:py-3"
                        >
                            <th>Product</th>
                            <th class="text-center">Type</th>
                            <th class="text-right">Ordered</th>
                            <th class="text-right">Received</th>
                            <th class="text-right">Remaining</th>
                            <th class="text-right">Unit price</th>
                            <th class="text-right">Subtotal</th>
                            <th class="text-right">Progress</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="line in purchaseOrder.lines"
                            :key="line.id"
                            class="hover:bg-muted/20 [&>td]:px-3 [&>td]:py-3.5"
                        >
                            <td class="min-w-48">
                                <div
                                    class="font-medium wrap-break-word text-foreground"
                                >
                                    {{
                                        line.product?.name ??
                                        `Product #${line.product_id}`
                                    }}
                                </div>
                                <div
                                    class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                                >
                                    <span class="font-mono">{{
                                        line.product?.sku ?? 'No product code'
                                    }}</span>
                                    <span v-if="line.product?.variant">
                                        • {{ line.product.variant }}
                                    </span>
                                    <span v-if="line.product?.category">
                                        • {{ line.product.category }}
                                    </span>
                                    <span v-if="line.product?.unit">
                                        • Unit: {{ line.product.unit }}
                                    </span>
                                    <span
                                        v-if="
                                            line.product?.on_hand_qty !==
                                                null &&
                                            line.product?.on_hand_qty !==
                                                undefined
                                        "
                                    >
                                        • In stock:
                                        <strong
                                            class="text-foreground tabular-nums"
                                            >{{
                                                line.product.on_hand_qty
                                            }}</strong
                                        >
                                    </span>
                                </div>
                            </td>
                            <td class="text-center">
                                <Badge variant="outline"
                                    >{{
                                        statusLabel(
                                            line.product?.type ?? 'consumable',
                                        )
                                    }}
                                </Badge>
                            </td>
                            <td
                                class="text-right font-mono font-medium whitespace-nowrap tabular-nums"
                            >
                                {{ line.qty_ordered }}
                            </td>
                            <td
                                class="text-right font-mono whitespace-nowrap text-status-success tabular-nums"
                            >
                                {{ line.qty_received }}
                            </td>
                            <td
                                class="text-right font-mono whitespace-nowrap tabular-nums"
                            >
                                <Badge
                                    :variant="
                                        line.qty_remaining === 0
                                            ? 'default'
                                            : 'secondary'
                                    "
                                >
                                    {{ line.qty_remaining }}
                                </Badge>
                            </td>
                            <td
                                class="text-right font-mono text-xs whitespace-nowrap tabular-nums"
                            >
                                {{ formatMoney(line.unit_price) }}
                            </td>
                            <td
                                class="text-right font-mono font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{ formatMoney(line.subtotal) }}
                            </td>
                            <td class="text-right">
                                <div
                                    class="ml-auto flex w-28 flex-col items-end gap-1"
                                >
                                    <span
                                        class="font-mono text-xs font-medium tabular-nums"
                                        >{{ line.progress_pct }}%</span
                                    >
                                    <div
                                        class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                                    >
                                        <div
                                            class="h-full rounded-full bg-primary"
                                            :style="{
                                                width: `${Math.min(100, line.progress_pct)}%`,
                                            }"
                                        />
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Cards -->
            <div class="mt-4 space-y-3 md:hidden">
                <div
                    v-for="line in purchaseOrder.lines"
                    :key="line.id"
                    class="min-w-0 rounded-lg border border-border bg-background p-3 sm:p-4"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0 wrap-break-word">
                            <div
                                class="font-medium wrap-break-word text-foreground"
                            >
                                {{
                                    line.product?.name ??
                                    `Product #${line.product_id}`
                                }}
                            </div>
                            <div
                                class="mt-0.5 font-mono text-xs text-muted-foreground"
                            >
                                {{ line.product?.sku ?? 'No product code' }}
                            </div>
                            <div
                                v-if="
                                    line.product?.variant || line.product?.unit
                                "
                                class="text-xs text-muted-foreground"
                            >
                                {{ line.product?.variant ?? ''
                                }}{{
                                    line.product?.variant && line.product?.unit
                                        ? ' · '
                                        : ''
                                }}{{
                                    line.product?.unit
                                        ? `Unit: ${line.product.unit}`
                                        : ''
                                }}
                            </div>
                        </div>
                        <Badge variant="outline"
                            >{{
                                statusLabel(line.product?.type ?? 'consumable')
                            }}
                        </Badge>
                    </div>

                    <div
                        class="mt-3 grid grid-cols-3 gap-1 rounded-lg bg-muted/40 px-1 py-2.5 text-center text-xs wrap-break-word tabular-nums"
                    >
                        <div>
                            <div class="text-muted-foreground">Ordered</div>
                            <div class="font-mono font-semibold">
                                {{ line.qty_ordered }}
                            </div>
                        </div>
                        <div>
                            <div class="text-muted-foreground">Received</div>
                            <div
                                class="font-mono font-semibold text-status-success"
                            >
                                {{ line.qty_received }}
                            </div>
                        </div>
                        <div>
                            <div class="text-muted-foreground">Remaining</div>
                            <div class="font-mono font-semibold">
                                {{ line.qty_remaining }}
                            </div>
                        </div>
                    </div>

                    <div
                        class="mt-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs text-muted-foreground tabular-nums"
                    >
                        <span>{{ formatMoney(line.unit_price) }} per unit</span>
                        <span class="font-mono font-semibold text-foreground"
                            >Subtotal: {{ formatMoney(line.subtotal) }}</span
                        >
                    </div>
                </div>
            </div>
        </section>

        <!-- Interactive Receiving Workspace on PO Details Page -->
        <section
            v-if="
                can.receive &&
                ['sent', 'partial'].includes(purchaseOrder.status)
            "
            id="po-receive-section"
            class="prism-panel prism-panel-body scroll-mt-20 border-primary/25"
        >
            <form
                class="grid min-w-0 grid-cols-1 gap-5"
                @submit.prevent="submitReceipt"
            >
                <div
                    class="flex flex-col gap-4 border-b border-border pb-4 xl:flex-row xl:items-center xl:justify-between"
                >
                    <div class="flex min-w-0 items-start gap-3">
                        <div class="prism-icon-box">
                            <PackageCheck class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <h2 class="prism-section-title">Receive items</h2>
                            <p class="mt-0.5 text-sm text-muted-foreground">
                                Enter what the supplier delivered. You can
                                receive all or only some of the items.
                            </p>
                        </div>
                    </div>

                    <div class="prism-actions xl:shrink-0">
                        <QrScannerDialog
                            button-label="Scan QR code"
                            button-size="sm"
                            title="Scan product QR code"
                            description="Scan a product label to find the item on this order and add 1 to its quantity."
                            :continuous="true"
                            :close-on-scan="false"
                            @scanned="handleProductScanOrQuickMatch"
                        />
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            class="sm:min-h-11"
                            @click="fillAllRemainingQuantities"
                        >
                            <CheckCheck class="size-4" />
                            Fill all remaining
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="sm:min-h-11"
                            @click="clearAllReceivingQuantities"
                        >
                            <RotateCcw class="size-4" />Clear entries
                        </Button>
                    </div>
                </div>

                <!-- Search / Quick SKU Match & Shared Delivery Reference Bar -->
                <div
                    class="grid grid-cols-1 gap-4 rounded-lg border border-border bg-muted/20 p-3 sm:p-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]"
                >
                    <div class="grid min-w-0 grid-cols-1 content-start gap-1.5">
                        <Label for="po-receive-search" class="font-medium"
                            >Search items
                        </Label>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <div class="relative min-w-0 sm:flex-1">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="po-receive-search"
                                    v-model="receiveSearchQuery"
                                    type="search"
                                    placeholder="Name or product code"
                                    aria-describedby="po-receive-search-help"
                                    class="pl-9"
                                    @keydown.enter.prevent="
                                        handleProductScanOrQuickMatch(
                                            receiveSearchQuery,
                                        )
                                    "
                                />
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                @click="
                                    handleProductScanOrQuickMatch(
                                        receiveSearchQuery,
                                    )
                                "
                            >
                                Find and add 1</Button
                            >
                        </div>
                        <p
                            id="po-receive-search-help"
                            class="text-xs text-muted-foreground"
                        >
                            Enter an exact product code or name and press Enter
                            to add 1 to its quantity.
                        </p>
                    </div>

                    <div
                        class="grid min-w-0 grid-cols-1 content-start gap-3 sm:grid-cols-[minmax(0,1fr)_170px] sm:items-end sm:gap-2 lg:grid-cols-[minmax(0,1fr)_170px_auto]"
                    >
                        <div class="grid min-w-0 grid-cols-1 gap-1.5">
                            <Label
                                for="shared-po-reference"
                                class="font-medium"
                            >
                                Shared reference number
                            </Label>
                            <Input
                                id="shared-po-reference"
                                v-model="sharedReferenceNo"
                                placeholder="e.g. DR-2026-0041"
                                aria-describedby="shared-po-help"
                            />
                        </div>
                        <div class="grid min-w-0 grid-cols-1 gap-1.5">
                            <Label for="shared-po-date" class="font-medium">
                                Shared date received
                            </Label>
                            <Input
                                id="shared-po-date"
                                v-model="sharedReceivedAt"
                                type="date"
                                aria-describedby="shared-po-help"
                            />
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            class="sm:col-span-2 lg:col-span-1"
                            @click="applySharedMetadataToAll"
                        >
                            Apply to all items
                        </Button>
                        <p
                            id="shared-po-help"
                            class="-mt-1 text-xs text-muted-foreground sm:col-span-full sm:mt-0"
                        >
                            Items without their own reference number or date
                            will use these.
                        </p>
                    </div>
                </div>

                <!-- Feedback Alert -->
                <div
                    v-if="receiveFeedback"
                    role="status"
                    aria-live="polite"
                    class="flex items-start gap-2 rounded-lg border px-3 py-2 text-sm font-medium"
                    :class="{
                        'border-status-success/30 bg-status-success/10 text-status-success':
                            receiveFeedback.type === 'success',
                        'border-status-warning/30 bg-status-warning/10 text-status-warning':
                            receiveFeedback.type === 'warning',
                        'border-primary/30 bg-primary/10 text-primary':
                            receiveFeedback.type === 'info',
                    }"
                >
                    <AlertCircle
                        v-if="receiveFeedback.type === 'warning'"
                        class="mt-0.5 size-4 shrink-0"
                    /><CheckCircle2
                        v-else
                        class="mt-0.5 size-4 shrink-0"
                    /><span class="min-w-0 wrap-break-word">{{
                        receiveFeedback.text
                    }}</span>
                </div>

                <InputError :message="receiveErrors.lines" />

                <!-- Per-Line Receiving Cards -->
                <div class="space-y-3">
                    <div
                        v-if="filteredReceiveIndices.length === 0"
                        class="rounded-lg border border-dashed border-border px-4 py-8 text-center text-sm"
                    >
                        <p class="font-semibold text-foreground">
                            No matching items
                        </p>
                        <p class="mt-1 text-muted-foreground">
                            Try a different search or clear it to see all items.
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            class="mt-4"
                            @click="receiveSearchQuery = ''"
                            >Clear search</Button
                        >
                    </div>
                    <div
                        v-for="index in filteredReceiveIndices"
                        :key="purchaseOrder.lines[index].id"
                        class="min-w-0 rounded-lg border p-3 transition-colors sm:p-4"
                        :class="
                            purchaseOrder.lines[index].qty_remaining === 0
                                ? 'border-border bg-muted/30'
                                : Number(
                                        receiveForm.lines[index].qty_received ||
                                            0,
                                    ) > 0 ||
                                    parseTagCodes(
                                        receiveForm.lines[index].tag_codes_text,
                                    ).length > 0
                                  ? 'border-primary/40 bg-primary/[0.02] shadow-2xs'
                                  : 'border-border bg-background'
                        "
                    >
                        <div
                            class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between"
                        >
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="min-w-0 font-semibold wrap-break-word"
                                        >{{
                                            purchaseOrder.lines[index].product
                                                ?.name ??
                                            `Product #${purchaseOrder.lines[index].product_id}`
                                        }}</span
                                    >
                                    <Badge
                                        variant="outline"
                                        class="max-w-full font-mono"
                                        title="Product code"
                                    >
                                        {{
                                            purchaseOrder.lines[index].product
                                                ?.sku ?? 'No product code'
                                        }}
                                    </Badge>
                                    <Badge variant="secondary"
                                        >{{
                                            statusLabel(
                                                receiveForm.lines[index]
                                                    .product_type,
                                            )
                                        }}
                                    </Badge>
                                </div>
                            </div>

                            <div
                                class="flex flex-wrap items-center gap-2 text-xs tabular-nums"
                            >
                                <span class="text-muted-foreground">
                                    Ordered:
                                    <strong class="text-foreground">{{
                                        purchaseOrder.lines[index].qty_ordered
                                    }}</strong>
                                </span>
                                <span class="text-muted-foreground">•</span>
                                <span class="text-muted-foreground">
                                    Already received:
                                    <strong class="text-status-success">{{
                                        purchaseOrder.lines[index].qty_received
                                    }}</strong>
                                </span>
                                <span class="text-muted-foreground">•</span>
                                <Badge
                                    :variant="
                                        purchaseOrder.lines[index]
                                            .qty_remaining === 0
                                            ? 'default'
                                            : 'outline'
                                    "
                                >
                                    Remaining:
                                    {{
                                        purchaseOrder.lines[index].qty_remaining
                                    }}
                                </Badge>
                            </div>
                        </div>

                        <div
                            v-if="
                                purchaseOrder.lines[index].qty_remaining === 0
                            "
                            class="mt-2 flex items-center gap-1.5 text-xs font-medium text-status-success"
                        >
                            <CheckCircle2 class="size-4 shrink-0" /><span
                                >This item has been fully received.</span
                            >
                        </div>

                        <template v-else>
                            <div
                                class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
                            >
                                <!-- Consumable Quantity Input + Steppers -->
                                <div
                                    v-if="
                                        receiveForm.lines[index]
                                            .product_type !== 'asset'
                                    "
                                    class="grid min-w-0 grid-cols-1 content-start gap-1.5"
                                >
                                    <div
                                        class="flex items-center justify-between gap-1"
                                    >
                                        <Label
                                            :for="`receive-qty-${index}`"
                                            class="text-sm font-medium"
                                        >
                                            Quantity to receive
                                        </Label>
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            aria-label="Decrease quantity to receive"
                                            @click="adjustReceiveQty(index, -1)"
                                        >
                                            <Minus class="size-3.5" />
                                        </Button>
                                        <Input
                                            :id="`receive-qty-${index}`"
                                            v-model="
                                                receiveForm.lines[index]
                                                    .qty_received
                                            "
                                            type="number"
                                            min="0"
                                            :max="
                                                purchaseOrder.lines[index]
                                                    .qty_remaining
                                            "
                                            placeholder="0"
                                            class="px-2 text-center font-semibold tabular-nums"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            aria-label="Increase quantity to receive"
                                            @click="adjustReceiveQty(index, 1)"
                                            ><Plus class="size-3.5"
                                        /></Button>
                                    </div>
                                    <button
                                        type="button"
                                        class="min-h-11 justify-self-start rounded-lg text-left text-xs font-medium text-primary tabular-nums hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-8"
                                        @click="fillLineRemaining(index)"
                                    >
                                        Fill remaining ({{
                                            purchaseOrder.lines[index]
                                                .qty_remaining
                                        }})
                                    </button>
                                    <p
                                        v-if="
                                            Number(
                                                receiveForm.lines[index]
                                                    .qty_received || 0,
                                            ) >
                                            purchaseOrder.lines[index]
                                                .qty_remaining
                                        "
                                        class="text-xs font-medium text-destructive"
                                    >
                                        Enter
                                        {{
                                            purchaseOrder.lines[index]
                                                .qty_remaining
                                        }}
                                        or fewer.
                                    </p>
                                    <InputError
                                        :message="
                                            receiveErrors[
                                                `lines.${index}.qty_received`
                                            ]
                                        "
                                    />
                                </div>

                                <div
                                    class="grid min-w-0 grid-cols-1 content-start gap-1.5"
                                >
                                    <Label
                                        :for="`receive-ref-${index}`"
                                        class="text-sm font-medium"
                                    >
                                        Reference number (optional)
                                    </Label>
                                    <Input
                                        :id="`receive-ref-${index}`"
                                        v-model="
                                            receiveForm.lines[index]
                                                .reference_no
                                        "
                                        :placeholder="
                                            sharedReferenceNo ||
                                            'Delivery receipt or invoice'
                                        "
                                    />
                                    <InputError
                                        :message="
                                            receiveErrors[
                                                `lines.${index}.reference_no`
                                            ]
                                        "
                                    />
                                </div>

                                <div
                                    class="grid min-w-0 grid-cols-1 content-start gap-1.5"
                                >
                                    <Label
                                        :for="`receive-date-${index}`"
                                        class="text-sm font-medium"
                                    >
                                        Date received (optional)
                                    </Label>
                                    <Input
                                        :id="`receive-date-${index}`"
                                        v-model="
                                            receiveForm.lines[index].received_at
                                        "
                                        type="date"
                                    />
                                    <InputError
                                        :message="
                                            receiveErrors[
                                                `lines.${index}.received_at`
                                            ]
                                        "
                                    />
                                </div>

                                <div
                                    v-if="
                                        receiveForm.lines[index]
                                            .product_type === 'consumable'
                                    "
                                    class="grid min-w-0 grid-cols-1 content-start gap-1.5"
                                >
                                    <Label
                                        :for="`receive-expiry-${index}`"
                                        class="text-sm font-medium"
                                    >
                                        Expiry date (optional)
                                    </Label>
                                    <Input
                                        :id="`receive-expiry-${index}`"
                                        v-model="
                                            receiveForm.lines[index].expires_at
                                        "
                                        type="date"
                                    />
                                    <InputError
                                        :message="
                                            receiveErrors[
                                                `lines.${index}.expires_at`
                                            ]
                                        "
                                    />
                                </div>
                            </div>

                            <!-- Asset Tag Codes Entry + Scanner -->
                            <div
                                v-if="
                                    receiveForm.lines[index].product_type ===
                                    'asset'
                                "
                                class="mt-4 grid grid-cols-1 gap-3 rounded-lg border border-border bg-muted/20 p-3 sm:p-4"
                            >
                                <div
                                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div class="min-w-0">
                                        <Label
                                            :for="`receive-tags-${index}`"
                                            class="font-medium"
                                            >Asset tags
                                        </Label>
                                        <p
                                            class="mt-1 text-xs text-muted-foreground tabular-nums"
                                        >
                                            Enter one asset tag per line, or
                                            separate them with commas.
                                            {{
                                                parseTagCodes(
                                                    receiveForm.lines[index]
                                                        .tag_codes_text,
                                                ).length
                                            }}
                                            of
                                            {{
                                                purchaseOrder.lines[index]
                                                    .qty_remaining
                                            }}
                                            entered.
                                        </p>
                                    </div>
                                    <QrScannerDialog
                                        button-label="Scan asset tags"
                                        title="Scan asset tags"
                                        description="Scan one or more asset tags to add them to this item."
                                        :continuous="true"
                                        :close-on-scan="false"
                                        @scanned="
                                            appendLineAssetTag(index, $event)
                                        "
                                    />
                                </div>
                                <textarea
                                    :id="`receive-tags-${index}`"
                                    v-model="
                                        receiveForm.lines[index].tag_codes_text
                                    "
                                    rows="3"
                                    placeholder="AST-0001&#10;AST-0002"
                                    class="prism-field font-mono"
                                />
                                <InputError
                                    :message="
                                        receiveErrors[
                                            `lines.${index}.tag_codes`
                                        ]
                                    "
                                />
                            </div>

                            <div class="mt-4 grid grid-cols-1 gap-1.5">
                                <Label
                                    :for="`receive-notes-${index}`"
                                    class="text-sm font-medium"
                                >
                                    Notes (optional)
                                </Label>
                                <Input
                                    :id="`receive-notes-${index}`"
                                    v-model="receiveForm.lines[index].notes"
                                    placeholder="e.g. condition, batch number, or inspection notes"
                                />
                                <InputError
                                    :message="
                                        receiveErrors[`lines.${index}.notes`]
                                    "
                                />
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Submission Footer -->
                <div
                    class="flex flex-col gap-3 rounded-lg border border-border bg-muted/20 p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="text-sm text-muted-foreground tabular-nums">
                        Ready to receive:
                        <strong class="text-foreground"
                            >{{ pendingReceiptSummary.activeLines }}
                            {{
                                pendingReceiptSummary.activeLines === 1
                                    ? 'item'
                                    : 'items'
                            }}</strong
                        >
                        · Total quantity:
                        <strong class="text-primary">{{
                            pendingReceiptSummary.totalReceivingNow
                        }}</strong>
                    </div>
                    <Button
                        type="submit"
                        :disabled="receiveForm.processing"
                        class="w-full sm:w-auto"
                    >
                        <PackageCheck class="size-4" />
                        {{
                            receiveForm.processing
                                ? 'Receiving items…'
                                : 'Receive items'
                        }}
                    </Button>
                </div>
            </form>
        </section>

        <!-- Cancel Purchase Order Section -->
        <Form
            v-if="
                can.cancel &&
                purchaseOrder.status !== 'received' &&
                purchaseOrder.status !== 'cancelled'
            "
            v-bind="PurchaseOrderController.cancel.form(purchaseOrder.id)"
            v-slot="{ errors, processing }"
            class="prism-panel prism-panel-body border-status-danger/30 bg-status-danger/5"
        >
            <div class="flex items-center gap-2 text-status-danger">
                <XCircle class="size-4 shrink-0" />
                <h2 class="prism-section-title text-status-danger">
                    Cancel purchase order
                </h2>
            </div>
            <p class="mt-2 text-sm text-muted-foreground">
                Once you cancel this purchase order, you can no longer receive
                items for it. The supplier is not notified automatically.
            </p>

            <div
                class="mt-4 flex max-w-3xl flex-col gap-3 sm:flex-row sm:items-start"
            >
                <div class="grid min-w-0 flex-1 grid-cols-1 gap-1.5">
                    <Label for="cancel_reason">Reason for cancelling</Label>
                    <Input
                        id="cancel_reason"
                        name="reason"
                        required
                        placeholder="e.g. The items are no longer needed"
                    />
                    <InputError :message="errors.reason" />
                </div>
                <Button
                    type="submit"
                    variant="destructive"
                    :disabled="processing"
                    class="sm:mt-6.5"
                    >{{ processing ? 'Cancelling…' : 'Cancel purchase order' }}
                </Button>
            </div>
        </Form>
    </div>
</template>
