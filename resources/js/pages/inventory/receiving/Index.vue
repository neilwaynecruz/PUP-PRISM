<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    BookOpen,
    CheckCheck,
    CheckCircle2,
    ExternalLink,
    FileSpreadsheet,
    Layers,
    Minus,
    Package,
    PackageCheck,
    Plus,
    QrCode,
    RotateCcw,
    Search,
    Trash2,
} from 'lucide-vue-next';
import {
    computed,
    defineAsyncComponent,
    onBeforeUnmount,
    ref,
    watch,
} from 'vue';
import PurchaseOrderController from '@/actions/App/Http/Controllers/Inventory/PurchaseOrderController';
import ReceivingController from '@/actions/App/Http/Controllers/Inventory/ReceivingController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import OcrAssistButton from '@/components/inventory/OcrAssistButton.vue';
import ProductSelectDialog from '@/components/inventory/ProductSelectDialog.vue';
import type { ProductLookupItem } from '@/components/inventory/ProductSelectDialog.vue';
import ReceivingBatchSummaryFooter from '@/components/inventory/receiving/ReceivingBatchSummaryFooter.vue';
import ReceivingVerificationSidebar from '@/components/inventory/receiving/ReceivingVerificationSidebar.vue';
import ReceivingSerialFields from '@/components/inventory/ReceivingSerialFields.vue';

const QrScannerDialog = defineAsyncComponent(
    () => import('@/components/inventory/QrScannerDialog.vue'),
);
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { manilaCalendarDate } from '@/lib/dateFormatting';
import { statusLabel } from '@/lib/statusLabels';

type CatalogProductOption = {
    id: number;
    sku: string;
    name: string;
    type?: 'consumable' | 'asset' | string | null;
    category?: string | null;
    supplier?: string | null;
    on_hand_qty?: number;
    reorder_threshold?: number;
    unit_price?: number | null;
};

type PurchaseOrderLineOption = {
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

type ReceivablePurchaseOrder = {
    id: number;
    po_number: string;
    status: string;
    status_label?: string;
    progress_pct: number;
    expected_delivery_at?: string | null;
    supplier?: {
        id: number;
        name: string;
        contact_person?: string | null;
    } | null;
    lines: PurchaseOrderLineOption[];
};

const props = withDefaults(
    defineProps<{
        products?: CatalogProductOption[];
        purchaseOrders?: ReceivablePurchaseOrder[];
        initialPurchaseOrderId?: number | null;
    }>(),
    {
        products: () => [],
        purchaseOrders: () => [],
        initialPurchaseOrderId: null,
    },
);

defineOptions({
    name: 'ReceivingIndexPage',
    layout: {
        breadcrumbs: [
            { title: 'Receiving', href: ReceivingController.index() },
        ],
    },
});

type ReceivingMode = 'single' | 'batch' | 'po';

const mode = ref<ReceivingMode>(
    props.initialPurchaseOrderId &&
        props.purchaseOrders.some(
            (po) => po.id === props.initialPurchaseOrderId,
        )
        ? 'po'
        : 'single',
);

const isCatalogOpen = ref(false);
const catalogTarget = ref<'single' | 'batch'>('single');

type QrScannerConfig = {
    title: string;
    description: string;
    continuous?: boolean;
    closeOnScan?: boolean;
    onScanned: (value: string) => void;
};

const isQrScannerOpen = ref(false);
const activeQrScanner = ref<QrScannerConfig | null>(null);

function openQrScanner(config: QrScannerConfig): void {
    activeQrScanner.value = config;
    isQrScannerOpen.value = true;
}

function handleSharedQrScanned(value: string): void {
    activeQrScanner.value?.onScanned(value);
}
const feedbackBanner = ref<{
    type: 'info' | 'warning' | 'success';
    text: string;
} | null>(null);
let feedbackTimer: number | undefined;
let singleSuggestionsTimer: number | undefined;
let batchSuggestionsTimer: number | undefined;

onBeforeUnmount(() => {
    window.clearTimeout(feedbackTimer);
    window.clearTimeout(singleSuggestionsTimer);
    window.clearTimeout(batchSuggestionsTimer);
});

function showFeedback(
    text: string,
    type: 'info' | 'warning' | 'success' = 'info',
): void {
    feedbackBanner.value = { type, text };
    window.clearTimeout(feedbackTimer);
    feedbackTimer = window.setTimeout(() => {
        if (feedbackBanner.value?.text === text) {
            feedbackBanner.value = null;
        }
    }, 4500);
}

// ============================================================================
// Product Lookup Helpers
// ============================================================================
function findCatalogProductBySku(rawSku: string): CatalogProductOption | null {
    const cleaned = rawSku.trim().toLowerCase();

    if (!cleaned) {
        return null;
    }

    return (
        props.products.find((item) => item.sku.toLowerCase() === cleaned) ??
        null
    );
}

function parseTagCodes(value: string): string[] {
    return value
        .split(/\r?\n|,/)
        .map((s) => s.trim())
        .filter(Boolean);
}

// ============================================================================
// Mode 1: Single Item Receiving
// ============================================================================
type SingleReceivingForm = {
    sku: string;
    reference_no: string;
    received_at: string;
    expires_at: string;
    qty: string;
    tag_codes_text: string;
    tag_codes: string[] | null;
    serials: Record<string, string>;
    serial_numbers: (string | null)[];
    notes: string;
};

const form = useForm<SingleReceivingForm>({
    sku: '',
    reference_no: '',
    received_at: '',
    expires_at: '',
    qty: '',
    tag_codes_text: '',
    tag_codes: null,
    serials: {},
    serial_numbers: [],
    notes: '',
});

const singleSearchQuery = ref('');
const showSingleSuggestions = ref(false);

const singleSuggestions = computed(() => {
    const q = singleSearchQuery.value.trim().toLowerCase();

    if (!q) {
        return props.products.slice(0, 6);
    }

    return props.products
        .filter(
            (item) =>
                item.sku.toLowerCase().includes(q) ||
                item.name.toLowerCase().includes(q) ||
                (item.category ?? '').toLowerCase().includes(q),
        )
        .slice(0, 8);
});

const matchedSingleProduct = computed(() => findCatalogProductBySku(form.sku));

const singleTagList = computed(() => parseTagCodes(form.tag_codes_text));

function selectSingleProduct(
    product: CatalogProductOption,
    defaultQty?: number,
): void {
    form.sku = product.sku;
    singleSearchQuery.value = '';
    showSingleSuggestions.value = false;

    if (product.type !== 'asset') {
        if (defaultQty && defaultQty > 0) {
            form.qty = String(defaultQty);
        } else if (!form.qty) {
            form.qty = '1';
        }
    }

    showFeedback(`${product.name} (${product.sku}) selected.`, 'success');
}

function handleSingleSearchEnter(): void {
    const q = singleSearchQuery.value.trim();

    if (!q) {
        return;
    }

    const exact =
        findCatalogProductBySku(q) ?? singleSuggestions.value[0] ?? null;

    if (exact) {
        selectSingleProduct(exact);
    } else {
        form.sku = q;
        singleSearchQuery.value = '';
        showSingleSuggestions.value = false;
    }
}

function handleSingleQrScanned(rawSku: string): void {
    const cleaned = rawSku.trim();

    if (!cleaned) {
        return;
    }

    const match = findCatalogProductBySku(cleaned);

    if (match) {
        selectSingleProduct(match);

        return;
    }

    form.sku = cleaned;
    showFeedback(
        `Product code "${cleaned}" scanned. Fill in the details below.`,
        'info',
    );
}

function hideSingleSuggestionsDelayed(): void {
    window.clearTimeout(singleSuggestionsTimer);
    singleSuggestionsTimer = window.setTimeout(() => {
        showSingleSuggestions.value = false;
    }, 180);
}

function adjustSingleQty(delta: number): void {
    const current = Math.max(0, Number(form.qty) || 0);
    const next = Math.max(1, current + delta);
    form.qty = String(next);
}

function appendTagCode(value: string): void {
    const cleaned = value.trim();

    if (!cleaned) {
        return;
    }

    const current = parseTagCodes(form.tag_codes_text);

    if (current.includes(cleaned)) {
        return;
    }

    form.tag_codes_text = [...current, cleaned].join('\n');
}

function submitSingle(): void {
    const tagCodes = parseTagCodes(form.tag_codes_text);

    form.tag_codes = tagCodes.length ? tagCodes : null;

    form.transform((data) => ({
        sku: data.sku.trim(),
        reference_no: data.reference_no.trim() || null,
        received_at: data.received_at || null,
        expires_at: data.expires_at || null,
        qty: data.qty ? Number(data.qty) : null,
        tag_codes: data.tag_codes,
        serial_numbers: tagCodes.map(
            (tag) => data.serials[tag]?.trim() || null,
        ),
        notes: data.notes.trim() || null,
    })).post(ReceivingController.store().url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset(
                'qty',
                'tag_codes_text',
                'tag_codes',
                'serials',
                'serial_numbers',
                'notes',
            );
        },
    });
}

// ============================================================================
// Mode 2: Batch Delivery Receiving
// ============================================================================
type BatchLineForm = {
    localKey: string;
    sku: string;
    reference_no: string;
    received_at: string;
    expires_at: string;
    qty: string;
    tag_codes_text: string;
    serials: Record<string, string>;
    notes: string;
};

let nextBatchLineKey = 1;

function createBatchLineKey(): string {
    return `batch-line-${nextBatchLineKey++}`;
}

function createEmptyBatchLine(
    defaultRef = '',
    defaultDate = '',
): BatchLineForm {
    return {
        localKey: createBatchLineKey(),
        sku: '',
        reference_no: defaultRef,
        received_at: defaultDate,
        expires_at: '',
        qty: '',
        tag_codes_text: '',
        serials: {},
        notes: '',
    };
}

const batchForm = useForm<{
    lines: BatchLineForm[];
}>({
    lines: [createEmptyBatchLine()],
});

const batchQuickQuery = ref('');
const batchQuickQty = ref(1);
const showBatchSuggestions = ref(false);
const batchSharedRef = ref('');
const batchSharedDate = ref('');

const batchSuggestions = computed(() => {
    const q = batchQuickQuery.value.trim().toLowerCase();

    if (!q) {
        return props.products.slice(0, 6);
    }

    return props.products
        .filter(
            (item) =>
                item.sku.toLowerCase().includes(q) ||
                item.name.toLowerCase().includes(q) ||
                (item.category ?? '').toLowerCase().includes(q),
        )
        .slice(0, 8);
});

const batchSelectedSkus = computed(() =>
    batchForm.lines.map((l) => l.sku.trim()).filter(Boolean),
);

const batchSummary = computed(() => {
    let populatedLines = 0;
    let totalConsumableQty = 0;
    let totalAssetTags = 0;

    batchForm.lines.forEach((line) => {
        if (line.sku.trim()) {
            populatedLines += 1;
        }

        totalConsumableQty += Math.max(0, Number(line.qty) || 0);
        totalAssetTags += parseTagCodes(line.tag_codes_text).length;
    });

    return { populatedLines, totalConsumableQty, totalAssetTags };
});

function addBatchLine(): void {
    if (batchForm.lines.length >= 50) {
        return;
    }

    batchForm.lines.push(
        createEmptyBatchLine(batchSharedRef.value, batchSharedDate.value),
    );
}

function removeBatchLine(index: number): void {
    if (batchForm.lines.length <= 1) {
        batchForm.lines[0] = createEmptyBatchLine(
            batchSharedRef.value,
            batchSharedDate.value,
        );

        return;
    }

    batchForm.lines.splice(index, 1);
}

function addOrMergeProductIntoBatch(
    product: CatalogProductOption,
    qtyToAdd = 1,
): void {
    const qty = Math.max(1, Math.trunc(Number(qtyToAdd) || 1));
    const existingIndex = batchForm.lines.findIndex(
        (line) => line.sku.trim().toLowerCase() === product.sku.toLowerCase(),
    );

    if (existingIndex !== -1 && product.type !== 'asset') {
        const existingLine = batchForm.lines[existingIndex];
        const nextQty = (Number(existingLine.qty) || 0) + qty;
        existingLine.qty = String(nextQty);
        showFeedback(
            `Item ${existingIndex + 1} (${product.sku}) updated. The quantity is now ${nextQty}.`,
            'success',
        );

        return;
    }

    const emptyIndex = batchForm.lines.findIndex((line) => !line.sku.trim());
    const targetLine: BatchLineForm = {
        localKey: createBatchLineKey(),
        sku: product.sku,
        reference_no: batchSharedRef.value,
        received_at: batchSharedDate.value,
        expires_at: '',
        qty: product.type === 'asset' ? '' : String(qty),
        tag_codes_text: '',
        serials: {},
        notes: '',
    };

    if (emptyIndex !== -1) {
        batchForm.lines[emptyIndex] = targetLine;
    } else if (batchForm.lines.length < 50) {
        batchForm.lines.push(targetLine);
    }

    showFeedback(`${product.name} (${product.sku}) added.`, 'success');
}

function handleBatchQuickAdd(selectedItem?: CatalogProductOption): void {
    const item =
        selectedItem ??
        findCatalogProductBySku(batchQuickQuery.value) ??
        batchSuggestions.value[0] ??
        null;

    if (!item) {
        showFeedback(
            `No product matches "${batchQuickQuery.value.trim()}". Try a different search.`,
            'warning',
        );

        return;
    }

    addOrMergeProductIntoBatch(item, batchQuickQty.value);
    batchQuickQuery.value = '';
    batchQuickQty.value = 1;
    showBatchSuggestions.value = false;
}

function hideBatchSuggestionsDelayed(): void {
    window.clearTimeout(batchSuggestionsTimer);
    batchSuggestionsTimer = window.setTimeout(() => {
        showBatchSuggestions.value = false;
    }, 180);
}

function applyBatchLineQrScanned(index: number, rawSku: string): void {
    const line = batchForm.lines[index];
    const cleaned = rawSku.trim();

    if (!line || !cleaned) {
        return;
    }

    const match = findCatalogProductBySku(cleaned);

    if (match) {
        line.sku = match.sku;

        if (match.type !== 'asset' && !line.qty) {
            line.qty = '1';
        }
    } else {
        line.sku = cleaned;
    }
}

function applyBatchSharedMetadata(): void {
    batchForm.lines.forEach((line) => {
        if (batchSharedRef.value.trim() !== '') {
            line.reference_no = batchSharedRef.value.trim();
        }

        if (batchSharedDate.value !== '') {
            line.received_at = batchSharedDate.value;
        }
    });
    showFeedback('Shared details applied to all items.', 'success');
}

function appendBatchTagCode(index: number, value: string): void {
    const line = batchForm.lines[index];
    const cleaned = value.trim();

    if (!line || !cleaned) {
        return;
    }

    const current = parseTagCodes(line.tag_codes_text);

    if (current.includes(cleaned)) {
        return;
    }

    line.tag_codes_text = [...current, cleaned].join('\n');
}

function submitBatch(): void {
    batchForm
        .transform((data) => ({
            lines: data.lines.map((line) => {
                const tagCodes = parseTagCodes(line.tag_codes_text);

                return {
                    sku: line.sku.trim(),
                    reference_no: line.reference_no.trim() || null,
                    received_at: line.received_at || null,
                    expires_at: line.expires_at || null,
                    qty: line.qty ? Number(line.qty) : null,
                    tag_codes: tagCodes.length ? tagCodes : null,
                    serial_numbers: tagCodes.map(
                        (tag) => line.serials[tag]?.trim() || null,
                    ),
                    notes: line.notes.trim() || null,
                };
            }),
        }))
        .post(ReceivingController.storeBatch().url, {
            preserveScroll: true,
        });
}

function batchLineError(index: number, field: string): string | undefined {
    const errors = batchForm.errors as Record<string, string | undefined>;

    return errors[`lines.${index}.${field}`];
}

// ============================================================================
// Catalog Modal Handler (Shared by Single & Batch)
// ============================================================================
function openCatalog(target: 'single' | 'batch'): void {
    catalogTarget.value = target;
    isCatalogOpen.value = true;
}

function handleCatalogSelection(
    lookupItem: ProductLookupItem,
    quantity: number,
): void {
    const catalogProduct: CatalogProductOption = findCatalogProductBySku(
        lookupItem.sku,
    ) ?? {
        id: lookupItem.id,
        sku: lookupItem.sku,
        name: lookupItem.name,
        type: lookupItem.type,
        category: lookupItem.category,
        on_hand_qty: lookupItem.on_hand_qty,
        reorder_threshold: lookupItem.reorder_threshold,
        unit_price: lookupItem.unit_price,
    };

    if (catalogTarget.value === 'single') {
        selectSingleProduct(catalogProduct, quantity);
    } else {
        addOrMergeProductIntoBatch(catalogProduct, quantity);
    }
}

// ============================================================================
// Mode 3: Purchase Order Receiving
// ============================================================================
const selectedPoId = ref<string>(
    props.initialPurchaseOrderId
        ? String(props.initialPurchaseOrderId)
        : props.purchaseOrders[0]
          ? String(props.purchaseOrders[0].id)
          : '',
);

const receivablePo = computed(() =>
    props.purchaseOrders.find((po) => po.id === Number(selectedPoId.value)),
);
const selectedPo = computed<ReceivablePurchaseOrder | null>((previous) => {
    return (
        receivablePo.value ??
        (previous && String(previous.id) === selectedPoId.value
            ? previous
            : null)
    );
});

type PoReceiveLineState = {
    purchase_order_line_id: number;
    product_type: string;
    qty_remaining: number;
    qty_received: string;
    reference_no: string;
    received_at: string;
    expires_at: string;
    tag_codes_text: string;
    serials: Record<string, string>;
    notes: string;
};

const poReceiveForm = useForm<{
    lines: PoReceiveLineState[];
    idempotency_key: string;
}>({
    lines: [],
    idempotency_key: '',
});

const poLineSearchQuery = ref('');
const poSharedRef = ref('');
const poSharedDate = ref(manilaCalendarDate());
let lastReceipt = '';

function syncPoReceiveLines(po: ReceivablePurchaseOrder | null): void {
    if (!po) {
        poReceiveForm.lines = [];

        return;
    }

    poReceiveForm.clearErrors();
    poReceiveForm.lines = po.lines.map((line) => ({
        purchase_order_line_id: line.id,
        product_type: line.product?.type ?? 'consumable',
        qty_remaining: line.qty_remaining,
        qty_received: '',
        reference_no: '',
        received_at: '',
        expires_at: '',
        tag_codes_text: '',
        serials: {},
        notes: '',
    }));
}

watch(
    selectedPoId,
    () => {
        lastReceipt = '';
        syncPoReceiveLines(selectedPo.value);
    },
    { immediate: true },
);

watch(receivablePo, (order) => {
    for (const draft of poReceiveForm.lines) {
        draft.qty_remaining =
            order?.lines.find(
                (line) => line.id === draft.purchase_order_line_id,
            )?.qty_remaining ?? 0;
    }
});

const filteredPoLineIndices = computed<number[]>(() => {
    if (!selectedPo.value) {
        return [];
    }

    const q = poLineSearchQuery.value.trim().toLowerCase();

    return selectedPo.value.lines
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

const poReceiptStats = computed(() => {
    let activeLines = 0;
    let totalUnitsNow = 0;

    poReceiveForm.lines.forEach((line) => {
        if (line.product_type === 'asset') {
            const tags = parseTagCodes(line.tag_codes_text);

            if (tags.length > 0) {
                activeLines += 1;
                totalUnitsNow += tags.length;
            }
        } else {
            const qty = Number(line.qty_received || 0);

            if (qty > 0) {
                activeLines += 1;
                totalUnitsNow += qty;
            }
        }
    });

    return { activeLines, totalUnitsNow };
});

const poReceiveErrors = computed(
    () => poReceiveForm.errors as Record<string, string | undefined>,
);

function adjustPoLineQty(index: number, delta: number): void {
    const lineState = poReceiveForm.lines[index];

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

function fillPoLineRemaining(index: number): void {
    const lineState = poReceiveForm.lines[index];

    if (
        !lineState ||
        lineState.product_type === 'asset' ||
        lineState.qty_remaining < 1
    ) {
        return;
    }

    lineState.qty_received = String(lineState.qty_remaining);
}

function fillAllPoRemaining(): void {
    let count = 0;
    poReceiveForm.lines.forEach((line) => {
        if (line.product_type !== 'asset' && line.qty_remaining > 0) {
            line.qty_received = String(line.qty_remaining);
            count += 1;
        }
    });

    if (count > 0) {
        showFeedback(
            `Remaining quantities filled in for ${count} ${count === 1 ? 'supply item' : 'supply items'}.`,
            'success',
        );
    }
}

function clearAllPoQuantities(): void {
    poReceiveForm.lines.forEach((line) => {
        line.qty_received = '';
        line.tag_codes_text = '';
        line.serials = {};
    });
}

function appendPoAssetTag(index: number, rawCode: string): void {
    const lineState = poReceiveForm.lines[index];
    const cleaned = rawCode.trim();

    if (!lineState || !cleaned) {
        return;
    }

    const current = parseTagCodes(lineState.tag_codes_text);

    if (current.includes(cleaned)) {
        return;
    }

    if (current.length >= lineState.qty_remaining) {
        showFeedback(
            `You have already entered all remaining asset tags for this item (${lineState.qty_remaining}).`,
            'warning',
        );

        return;
    }

    lineState.tag_codes_text = [...current, cleaned].join('\n');
}

function handlePoProductMatch(rawQuery: string): void {
    if (!selectedPo.value) {
        return;
    }

    const cleaned = rawQuery.trim();

    if (!cleaned) {
        return;
    }

    const idx = selectedPo.value.lines.findIndex(
        (line) =>
            line.product?.sku?.toLowerCase() === cleaned.toLowerCase() ||
            line.product?.name?.toLowerCase() === cleaned.toLowerCase(),
    );

    if (idx === -1) {
        showFeedback(
            `"${cleaned}" doesn't match any item on ${selectedPo.value.po_number}. Enter the exact product code or name.`,
            'warning',
        );

        return;
    }

    const poLine = selectedPo.value.lines[idx];
    const state = poReceiveForm.lines[idx];

    if (poLine.qty_remaining <= 0) {
        showFeedback(
            `${poLine.product?.sku} has already been fully received on this purchase order.`,
            'warning',
        );

        return;
    }

    if (state.product_type === 'asset') {
        poLineSearchQuery.value = poLine.product?.sku ?? '';
        showFeedback(
            `Found ${poLine.product?.sku}. Enter or scan its asset tags below.`,
            'info',
        );

        return;
    }

    const current = Math.max(0, Number(state.qty_received) || 0);

    if (current >= poLine.qty_remaining) {
        showFeedback(
            `${poLine.product?.sku} is already at the maximum remaining quantity (${poLine.qty_remaining}).`,
            'warning',
        );

        return;
    }

    state.qty_received = String(current + 1);
    showFeedback(
        `${poLine.product?.sku} updated. You are receiving ${current + 1} of ${poLine.qty_remaining}.`,
        'success',
    );
}

function submitPoReceipt(): void {
    const order = receivablePo.value;

    if (!order || poReceiveForm.processing) {
        return;
    }

    poReceiveForm.clearErrors();

    for (const [index, draft] of poReceiveForm.lines.entries()) {
        const quantity =
            draft.product_type === 'asset'
                ? parseTagCodes(draft.tag_codes_text).length
                : Number(draft.qty_received || 0);
        const remaining =
            order.lines.find((line) => line.id === draft.purchase_order_line_id)
                ?.qty_remaining ?? 0;

        if (quantity > remaining) {
            poReceiveForm.setError(
                `lines.${index}.qty_received`,
                `Enter ${remaining} or fewer. The remaining quantity changed.`,
            );

            return;
        }
    }

    const lines = poReceiveForm.lines
        .map((line) => {
            const tags = parseTagCodes(line.tag_codes_text);
            const qtyReceived =
                line.product_type === 'asset'
                    ? tags.length
                    : Number(line.qty_received || 0);

            if (line.product_type === 'asset' && tags.length === 0) {
                return null;
            }

            if (line.product_type !== 'asset' && qtyReceived <= 0) {
                return null;
            }

            return {
                purchase_order_line_id: line.purchase_order_line_id,
                qty_received: qtyReceived > 0 ? qtyReceived : null,
                reference_no:
                    line.reference_no.trim() ||
                    poSharedRef.value.trim() ||
                    null,
                received_at: line.received_at || poSharedDate.value || null,
                expires_at:
                    line.product_type === 'consumable'
                        ? line.expires_at || null
                        : null,
                tag_codes: line.product_type === 'asset' ? tags : null,
                serial_numbers:
                    line.product_type === 'asset'
                        ? tags.map((tag) => line.serials[tag]?.trim() || null)
                        : [],
                notes: line.notes.trim() || null,
            };
        })
        .filter((entry): entry is NonNullable<typeof entry> => entry !== null);

    if (lines.length === 0) {
        poReceiveForm.setError(
            'lines',
            'Enter at least one quantity or asset tag before you continue.',
        );

        return;
    }

    // An interrupted retry of the same draft must reuse its receipt key.
    const receipt = JSON.stringify(lines);

    if (lastReceipt !== receipt) {
        poReceiveForm.idempotency_key =
            globalThis.crypto?.randomUUID?.() ??
            `po-rcv-${order.id}-${Date.now()}`;
        lastReceipt = receipt;
    }

    const submittedIndices = lines.map((line) =>
        poReceiveForm.lines.findIndex(
            (draft) =>
                draft.purchase_order_line_id === line.purchase_order_line_id,
        ),
    );

    poReceiveForm
        .transform(() => ({
            lines,
            idempotency_key: poReceiveForm.idempotency_key,
        }))
        .post(PurchaseOrderController.receive(order.id).url, {
            preserveScroll: true,
            onError: (errors) => {
                // Partial receipts omit untouched lines from the server payload.
                poReceiveForm.clearErrors();

                for (const [key, message] of Object.entries(errors)) {
                    const field = key.replace(
                        /^lines\.(\d+)\./,
                        (_, index) =>
                            `lines.${submittedIndices[Number(index)] ?? index}.`,
                    );
                    poReceiveForm.setError(
                        field as keyof typeof poReceiveForm.errors,
                        message,
                    );
                }
            },
            onSuccess: () => {
                lastReceipt = '';

                if (receivablePo.value) {
                    syncPoReceiveLines(receivablePo.value);
                } else {
                    selectedPoId.value = '';
                }
            },
        });
}
</script>

<template>
    <div data-testid="receiving-page" class="prism-page">
        <Head title="Receiving" />

        <!-- Top Header & Mode Switcher -->
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Receiving"
                description="Record the supplies and assets that arrived. You can receive one item, several items, or items from a purchase order."
            />

            <!-- 3-Way Workflow Mode Switcher -->
            <div
                role="group"
                aria-label="Receiving method"
                class="grid w-full min-w-0 grid-cols-1 gap-1 rounded-xl border border-border bg-muted/40 p-1 sm:inline-flex sm:w-auto sm:flex-wrap sm:items-center"
            >
                <Button
                    type="button"
                    size="sm"
                    :variant="mode === 'single' ? 'default' : 'ghost'"
                    :aria-pressed="mode === 'single'"
                    @click="mode = 'single'"
                >
                    Single item
                </Button>
                <Button
                    type="button"
                    size="sm"
                    :variant="mode === 'batch' ? 'default' : 'ghost'"
                    :aria-pressed="mode === 'batch'"
                    @click="mode = 'batch'"
                >
                    Multiple items
                </Button>
                <Button
                    type="button"
                    size="sm"
                    :variant="mode === 'po' ? 'default' : 'ghost'"
                    :aria-pressed="mode === 'po'"
                    @click="mode = 'po'"
                >
                    <FileSpreadsheet aria-hidden="true" class="size-4" />
                    <span>Purchase order</span>
                    <Badge
                        v-if="purchaseOrders.length > 0"
                        variant="secondary"
                        class="px-2 py-0"
                    >
                        {{ purchaseOrders.length }}
                    </Badge>
                </Button>
            </div>
        </div>

        <!-- Feedback Toast Banner -->
        <div
            v-if="feedbackBanner"
            role="status"
            aria-live="polite"
            class="flex min-w-0 items-start gap-2 rounded-xl border px-4 py-3 text-sm font-medium sm:items-center"
            :class="{
                'border-status-success/30 bg-status-success/10 text-status-success':
                    feedbackBanner.type === 'success',
                'border-status-warning/30 bg-status-warning/10 text-status-warning':
                    feedbackBanner.type === 'warning',
                'border-status-info/30 bg-status-info/10 text-status-info':
                    feedbackBanner.type === 'info',
            }"
        >
            <AlertCircle
                v-if="feedbackBanner.type === 'warning'"
                aria-hidden="true"
                class="mt-0.5 size-4 shrink-0 sm:mt-0"
            />
            <CheckCircle2
                v-else
                aria-hidden="true"
                class="mt-0.5 size-4 shrink-0 sm:mt-0"
            />
            <span class="min-w-0 wrap-break-word">{{
                feedbackBanner.text
            }}</span>
        </div>

        <!-- ========================================================== -->
        <!-- MODE 1: SINGLE ITEM RECEIVING                              -->
        <!-- ========================================================== -->
        <form
            v-if="mode === 'single'"
            class="grid min-w-0 grid-cols-1 gap-5 sm:gap-6 xl:grid-cols-[minmax(0,1fr)_360px]"
            @submit.prevent="submitSingle"
        >
            <div class="flex min-w-0 flex-col gap-5 sm:gap-6">
                <!-- Step 1: 4-Way Product Identification Card -->
                <section class="prism-panel prism-panel-body">
                    <div
                        class="flex flex-col gap-4 border-b border-border pb-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
                    >
                        <div
                            class="flex min-w-0 items-start gap-3 sm:flex-[1_1_18rem]"
                        >
                            <div class="prism-icon-box">
                                <Package aria-hidden="true" class="size-5" />
                            </div>
                            <div class="min-w-0">
                                <h2 class="prism-section-title">
                                    Product and delivery details
                                </h2>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Search for a product, browse the product
                                    list, scan its QR code, or enter its product
                                    code.
                                </p>
                            </div>
                        </div>

                        <div class="prism-actions lg:shrink-0">
                            <Button
                                type="button"
                                variant="secondary"
                                @click="openCatalog('single')"
                            >
                                <BookOpen aria-hidden="true" class="size-4" />
                                Browse products
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                @click="
                                    openQrScanner({
                                        title: 'Scan product QR code',
                                        description:
                                            'Scan the QR code on the product label to fill in the product code.',
                                        onScanned: handleSingleQrScanned,
                                    })
                                "
                            >
                                <QrCode aria-hidden="true" class="size-4" />
                                Scan QR code
                            </Button>
                        </div>
                    </div>

                    <!-- Quick Name / SKU Search Autocomplete -->
                    <div
                        class="mt-4 min-w-0 rounded-lg border border-border bg-muted/30 p-3 sm:p-4"
                    >
                        <Label for="single-product-search">
                            Search products
                        </Label>
                        <div class="relative mt-2">
                            <Search
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                id="single-product-search"
                                v-model="singleSearchQuery"
                                type="search"
                                placeholder="Name or product code"
                                class="pl-9"
                                autocomplete="off"
                                @focus="showSingleSuggestions = true"
                                @input="showSingleSuggestions = true"
                                @blur="hideSingleSuggestionsDelayed"
                                @keydown.enter.prevent="handleSingleSearchEnter"
                            />

                            <div
                                v-if="
                                    showSingleSuggestions &&
                                    singleSuggestions.length > 0
                                "
                                class="absolute z-30 mt-1 max-h-72 w-full overflow-y-auto overscroll-contain rounded-lg border border-border bg-popover p-1.5 text-popover-foreground shadow-lg"
                            >
                                <div
                                    class="px-2 py-1 text-xs font-medium text-muted-foreground"
                                >
                                    Select a product
                                </div>
                                <button
                                    v-for="item in singleSuggestions"
                                    :key="item.id"
                                    type="button"
                                    class="flex min-h-11 w-full cursor-pointer items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-left text-sm transition-colors hover:bg-muted"
                                    @mousedown.prevent="
                                        selectSingleProduct(item)
                                    "
                                >
                                    <div class="min-w-0 flex-1">
                                        <div
                                            class="flex flex-wrap items-center gap-1.5"
                                        >
                                            <span
                                                class="min-w-0 truncate font-semibold text-foreground"
                                                :title="item.name"
                                                >{{ item.name }}</span
                                            >
                                            <Badge
                                                variant="outline"
                                                class="max-w-full font-mono wrap-anywhere whitespace-normal"
                                            >
                                                {{ item.sku }}
                                            </Badge>
                                            <Badge
                                                :variant="
                                                    item.type === 'asset'
                                                        ? 'secondary'
                                                        : 'outline'
                                                "
                                            >
                                                {{ statusLabel(item.type) }}
                                            </Badge>
                                        </div>
                                        <div
                                            class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                                        >
                                            <span
                                                v-if="item.category"
                                                class="min-w-0 wrap-break-word"
                                                >{{ item.category }}</span
                                            >
                                            <span class="tabular-nums">
                                                In stock:
                                                <strong
                                                    class="text-foreground"
                                                    >{{
                                                        item.on_hand_qty ?? 0
                                                    }}</strong
                                                >
                                            </span>
                                        </div>
                                    </div>
                                    <span
                                        class="shrink-0 rounded-lg bg-primary/10 px-2 py-1 text-xs font-semibold text-primary"
                                    >
                                        Select
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Core SKU, Reference, and Dates Grid -->
                    <div
                        class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-1 lg:grid-cols-2"
                    >
                        <div class="grid min-w-0 content-start gap-2">
                            <Label for="sku" class="leading-snug">
                                Product code
                                <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="sku"
                                v-model="form.sku"
                                required
                                placeholder="e.g. CON-001 or AST-001"
                                data-testid="receiving-sku-input"
                                class="font-mono"
                            />
                            <InputError :message="form.errors.sku" />
                        </div>

                        <div class="grid min-w-0 content-start gap-2">
                            <Label for="reference_no" class="leading-snug">
                                Reference number (optional)
                            </Label>
                            <Input
                                id="reference_no"
                                v-model="form.reference_no"
                                placeholder="Receipt or invoice number"
                                data-testid="receiving-reference-input"
                            />
                            <InputError :message="form.errors.reference_no" />
                            <OcrAssistButton
                                label="Read reference number"
                                title="Read reference number"
                                description="Check the reference number from your delivery document. This won't receive any items or change quantities."
                                field-label="Reference number"
                                submit-label="Use reference number"
                                help="Only the reference number will change. Check it against the document, then finish receiving the item yourself."
                                @reviewed="
                                    form.reference_no = $event.slice(0, 64)
                                "
                            />
                        </div>

                        <div class="grid min-w-0 content-start gap-2">
                            <Label for="received_at" class="leading-snug">
                                Date received (optional)
                            </Label>
                            <Input
                                id="received_at"
                                v-model="form.received_at"
                                type="date"
                            />
                            <p class="text-xs text-muted-foreground">
                                Leave blank to use today's date.
                            </p>
                            <InputError :message="form.errors.received_at" />
                        </div>

                        <div
                            v-if="
                                !matchedSingleProduct ||
                                matchedSingleProduct.type !== 'asset'
                            "
                            class="grid min-w-0 content-start gap-2"
                        >
                            <Label for="expires_at" class="leading-snug">
                                Expiry date (optional)
                            </Label>
                            <Input
                                id="expires_at"
                                v-model="form.expires_at"
                                type="date"
                            />
                            <p
                                v-if="!matchedSingleProduct"
                                class="text-xs text-muted-foreground"
                            >
                                For supplies only.
                            </p>
                            <InputError :message="form.errors.expires_at" />
                        </div>
                    </div>

                    <!-- Live Matched Product Preview Card -->
                    <div
                        v-if="matchedSingleProduct"
                        class="mt-4 flex min-w-0 flex-col justify-between gap-3 rounded-lg border border-status-success/30 bg-status-success/5 p-3 sm:p-4 lg:flex-row lg:items-center"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <Badge
                                    variant="outline"
                                    class="border-status-success/30 bg-status-success/10 text-status-success"
                                >
                                    Product found
                                </Badge>
                                <span
                                    class="min-w-0 text-sm font-semibold wrap-break-word text-foreground"
                                >
                                    {{ matchedSingleProduct.name }}
                                </span>
                                <Badge
                                    variant="outline"
                                    class="max-w-full font-mono wrap-anywhere whitespace-normal"
                                >
                                    {{ matchedSingleProduct.sku }}
                                </Badge>
                            </div>
                            <div
                                class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted-foreground"
                            >
                                <span>
                                    Type:
                                    <strong class="text-foreground">{{
                                        statusLabel(matchedSingleProduct.type)
                                    }}</strong>
                                </span>
                                <span
                                    v-if="matchedSingleProduct.category"
                                    class="min-w-0 wrap-break-word"
                                >
                                    Category:
                                    <strong class="text-foreground">{{
                                        matchedSingleProduct.category
                                    }}</strong>
                                </span>
                                <span class="tabular-nums">
                                    In stock:
                                    <strong class="text-foreground">{{
                                        matchedSingleProduct.on_hand_qty ?? 0
                                    }}</strong>
                                </span>
                            </div>
                        </div>

                        <div class="shrink-0 text-sm font-medium">
                            <span
                                v-if="matchedSingleProduct.type === 'asset'"
                                class="text-status-info"
                            >
                                Enter or scan asset tags below.
                            </span>
                            <span v-else class="text-primary">
                                Enter the quantity below.
                            </span>
                        </div>
                    </div>
                </section>

                <!-- Step 2: Quantity (Consumables) & Tag Codes (Assets) -->
                <div
                    class="grid min-w-0 grid-cols-1 gap-5 sm:gap-6"
                    :class="matchedSingleProduct ? '' : 'lg:grid-cols-2'"
                >
                    <!-- Consumable Quantity Card -->
                    <section
                        v-if="
                            !matchedSingleProduct ||
                            matchedSingleProduct.type !== 'asset'
                        "
                        class="prism-panel prism-panel-body transition"
                        :class="
                            matchedSingleProduct?.type === 'consumable'
                                ? 'border-primary/40 ring-1 ring-primary/15'
                                : matchedSingleProduct?.type === 'asset'
                                  ? 'border-border/50 bg-card/60 opacity-75'
                                  : ''
                        "
                    >
                        <h3 class="prism-section-title">Supplies</h3>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Enter the quantity that arrived. This adds a new
                            batch to your stock.
                        </p>

                        <div class="mt-4 grid min-w-0 gap-2">
                            <Label for="qty">Quantity</Label>
                            <div class="flex max-w-sm items-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Decrease quantity"
                                    @click="adjustSingleQty(-1)"
                                >
                                    <Minus class="size-4" />
                                </Button>
                                <Input
                                    id="qty"
                                    v-model="form.qty"
                                    type="number"
                                    min="1"
                                    placeholder="e.g. 25"
                                    data-testid="receiving-qty-input"
                                    class="text-center font-semibold tabular-nums"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Increase quantity"
                                    @click="adjustSingleQty(1)"
                                >
                                    <Plus class="size-4" />
                                </Button>
                            </div>

                            <!-- Quick Quantity Presets -->
                            <div
                                role="group"
                                aria-label="Set quantity"
                                class="grid max-w-sm grid-cols-3 gap-2 pt-1 sm:flex sm:flex-wrap"
                            >
                                <button
                                    v-for="preset in [1, 5, 10, 25, 50, 100]"
                                    :key="preset"
                                    type="button"
                                    :aria-label="`Set quantity to ${preset}`"
                                    class="min-h-11 min-w-11 cursor-pointer rounded-lg border border-border bg-muted/40 px-3 text-sm font-medium text-foreground tabular-nums transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-8 sm:text-xs"
                                    @click="form.qty = String(preset)"
                                >
                                    {{ preset }}
                                </button>
                            </div>
                            <InputError :message="form.errors.qty" />
                        </div>
                    </section>

                    <!-- Serialized Asset Tag Codes Card -->
                    <section
                        v-if="
                            !matchedSingleProduct ||
                            matchedSingleProduct.type === 'asset'
                        "
                        class="prism-panel prism-panel-body transition"
                        :class="
                            matchedSingleProduct?.type === 'asset'
                                ? 'border-primary/40 ring-1 ring-primary/15'
                                : matchedSingleProduct?.type === 'consumable'
                                  ? 'border-border/50 bg-card/60 opacity-75'
                                  : ''
                        "
                    >
                        <div class="flex flex-col gap-4">
                            <div class="min-w-0">
                                <h3 class="prism-section-title">Assets</h3>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Enter one asset tag per line, or separate
                                    them with commas.
                                </p>
                            </div>
                            <div class="prism-actions">
                                <Button
                                    type="button"
                                    variant="outline"
                                    data-testid="receiving-tag-scanner-button"
                                    @click="
                                        openQrScanner({
                                            title: 'Scan asset tags',
                                            description:
                                                'Scan each asset tag to add it to the list. The scanner stays open until you close it.',
                                            continuous: true,
                                            closeOnScan: false,
                                            onScanned: appendTagCode,
                                        })
                                    "
                                >
                                    <QrCode aria-hidden="true" class="size-4" />
                                    Scan asset tags
                                </Button>
                                <OcrAssistButton
                                    v-if="
                                        matchedSingleProduct?.type === 'asset'
                                    "
                                    label="Scan text from asset tags"
                                    title="Scan text from asset tags"
                                    description="Check the asset tags, one per line. Don't enter serial numbers here."
                                    field-label="Asset tags (one per line)"
                                    submit-label="Add asset tags"
                                    help="These tags are only added to the form. Check the actual items before you receive them."
                                    multiline
                                    @reviewed="
                                        (value) =>
                                            parseTagCodes(value).forEach(
                                                appendTagCode,
                                            )
                                    "
                                />
                            </div>
                        </div>

                        <div class="mt-4 grid min-w-0 grid-cols-1 gap-2">
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <Label for="tag_codes_text">Asset tags</Label>
                                <Badge
                                    v-if="singleTagList.length > 0"
                                    variant="secondary"
                                >
                                    {{ singleTagList.length }}
                                    {{
                                        singleTagList.length === 1
                                            ? 'tag'
                                            : 'tags'
                                    }}
                                    ready
                                </Badge>
                            </div>
                            <textarea
                                id="tag_codes_text"
                                v-model="form.tag_codes_text"
                                rows="4"
                                placeholder="TAG-0001&#10;TAG-0002"
                                data-testid="receiving-tag-codes-input"
                                class="prism-field font-mono"
                            />
                            <InputError :message="form.errors.tag_codes" />
                            <ReceivingSerialFields
                                v-if="matchedSingleProduct?.type === 'asset'"
                                v-model="form.serials"
                                :tags="singleTagList"
                            />
                            <InputError
                                :message="
                                    form.errors.serial_numbers ||
                                    Object.entries(form.errors).find(([key]) =>
                                        key.startsWith('serial_numbers.'),
                                    )?.[1]
                                "
                            />
                        </div>
                    </section>
                </div>

                <!-- Step 3: Notes -->
                <section class="prism-panel prism-panel-body">
                    <div class="grid min-w-0 gap-2">
                        <Label for="notes">Notes (optional)</Label>
                        <textarea
                            id="notes"
                            v-model="form.notes"
                            rows="2"
                            placeholder="Courier, number of boxes, or condition of items"
                            class="prism-field"
                        />
                        <InputError :message="form.errors.notes" />
                    </div>
                </section>
            </div>

            <!-- Right Sidebar: Receipt Verification Summary -->
            <ReceivingVerificationSidebar
                :sku="form.sku"
                :reference-no="form.reference_no"
                :qty="form.qty"
                :processing="form.processing"
                :matched-product="matchedSingleProduct"
            />
        </form>

        <!-- ========================================================== -->
        <!-- MODE 2: BATCH DELIVERY RECEIVING                           -->
        <!-- ========================================================== -->
        <form
            v-else-if="mode === 'batch'"
            class="grid min-w-0 grid-cols-1 gap-6"
            @submit.prevent="submitBatch"
        >
            <!-- Batch Toolbar & Shared Metadata Card -->
            <div class="prism-panel prism-panel-body">
                <div
                    class="flex flex-col gap-4 border-b border-border pb-4 lg:flex-row lg:items-center lg:justify-between"
                >
                    <div class="flex min-w-0 items-start gap-3">
                        <div class="prism-icon-box">
                            <Layers aria-hidden="true" class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <h2 class="prism-section-title">
                                Items to receive
                            </h2>
                            <p class="mt-1 text-sm text-muted-foreground">
                                Add up to 50 products and receive them together.
                                Nothing is saved until every item is valid.
                            </p>
                        </div>
                    </div>

                    <div class="prism-actions lg:shrink-0">
                        <Button
                            type="button"
                            variant="secondary"
                            @click="openCatalog('batch')"
                        >
                            <BookOpen aria-hidden="true" class="size-4" />
                            Browse products
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="batchForm.lines.length >= 50"
                            @click="addBatchLine"
                        >
                            <Plus aria-hidden="true" class="size-4" />
                            Add item
                        </Button>
                    </div>
                </div>

                <!-- Quick Add by Name/SKU + Shared Delivery Reference -->
                <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-2">
                    <div
                        class="min-w-0 rounded-lg border border-border bg-muted/30 p-3 sm:p-4"
                    >
                        <Label for="batch-quick-search">Search products</Label>
                        <div
                            class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center"
                        >
                            <div class="relative min-w-0 flex-1">
                                <Search
                                    aria-hidden="true"
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="batch-quick-search"
                                    v-model="batchQuickQuery"
                                    type="search"
                                    placeholder="Name or product code"
                                    class="pl-9"
                                    autocomplete="off"
                                    @focus="showBatchSuggestions = true"
                                    @input="showBatchSuggestions = true"
                                    @blur="hideBatchSuggestionsDelayed"
                                    @keydown.enter.prevent="
                                        handleBatchQuickAdd()
                                    "
                                />

                                <div
                                    v-if="
                                        showBatchSuggestions &&
                                        batchSuggestions.length > 0
                                    "
                                    class="absolute z-30 mt-1 max-h-72 w-full overflow-y-auto overscroll-contain rounded-lg border border-border bg-popover p-1.5 text-popover-foreground shadow-lg"
                                >
                                    <button
                                        v-for="item in batchSuggestions"
                                        :key="item.id"
                                        type="button"
                                        class="flex min-h-11 w-full cursor-pointer items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-left text-sm transition-colors hover:bg-muted"
                                        @mousedown.prevent="
                                            handleBatchQuickAdd(item)
                                        "
                                    >
                                        <div class="min-w-0 flex-1">
                                            <div
                                                class="flex flex-wrap items-center gap-1.5"
                                            >
                                                <span
                                                    class="min-w-0 truncate font-semibold"
                                                    :title="item.name"
                                                    >{{ item.name }}</span
                                                >
                                                <Badge
                                                    variant="outline"
                                                    class="max-w-full font-mono wrap-anywhere whitespace-normal"
                                                >
                                                    {{ item.sku }}
                                                </Badge>
                                            </div>
                                        </div>
                                        <span
                                            class="shrink-0 rounded-lg bg-primary/10 px-2 py-1 text-xs font-semibold text-primary"
                                            >Add</span
                                        >
                                    </button>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <Input
                                    v-model.number="batchQuickQty"
                                    type="number"
                                    min="1"
                                    aria-label="Quantity to add"
                                    title="Quantity to add"
                                    class="flex-1 text-center tabular-nums sm:w-20 sm:flex-none"
                                />
                                <Button
                                    type="button"
                                    class="flex-1 sm:flex-none"
                                    @click="handleBatchQuickAdd()"
                                >
                                    Add
                                </Button>
                            </div>
                        </div>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Select a product or press Enter to add it to the
                            list.
                        </p>
                    </div>

                    <div
                        class="grid min-w-0 grid-cols-1 content-start gap-4 rounded-lg border border-border bg-muted/30 p-3 sm:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] sm:p-4"
                    >
                        <div class="grid min-w-0 content-start gap-2">
                            <Label for="batch-shared-ref" class="leading-snug">
                                Shared reference number
                            </Label>
                            <Input
                                id="batch-shared-ref"
                                v-model="batchSharedRef"
                                placeholder="Receipt or invoice"
                            />
                            <OcrAssistButton
                                label="Read reference number"
                                title="Read shared reference number"
                                description="Check the reference number before you use it. You'll still enter dates and quantities yourself."
                                field-label="Reference number"
                                submit-label="Use reference number"
                                help="Only the shared reference number will change. Select Apply to all items to copy it to each item."
                                @reviewed="batchSharedRef = $event.slice(0, 64)"
                            />
                        </div>
                        <div class="grid min-w-0 content-start gap-2">
                            <Label for="batch-shared-date" class="leading-snug">
                                Shared date received
                            </Label>
                            <Input
                                id="batch-shared-date"
                                v-model="batchSharedDate"
                                type="date"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                class="sm:justify-self-start"
                                @click="applyBatchSharedMetadata"
                            >
                                Apply to all items
                            </Button>
                        </div>
                    </div>
                </div>

                <InputError :message="batchForm.errors.lines" class="mt-2" />
                <InputError
                    v-for="[key, message] in Object.entries(
                        batchForm.errors,
                    ).filter(([key]) => key.includes('serial_numbers'))"
                    :key="key"
                    :message="message"
                />

                <!-- Mobile Batch Lines (preserves data-testid="receiving-batch-mobile-lines") -->
                <div
                    data-testid="receiving-batch-mobile-lines"
                    class="mt-4 space-y-4 md:hidden"
                >
                    <div
                        v-for="(line, index) in batchForm.lines"
                        :key="`mobile-${line.localKey}`"
                        class="min-w-0 rounded-xl border border-border bg-background p-3 sm:p-4"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-sm font-semibold tabular-nums">
                                    Item {{ index + 1 }}
                                </div>
                                <div
                                    v-if="findCatalogProductBySku(line.sku)"
                                    class="text-sm font-medium wrap-break-word text-primary"
                                >
                                    {{
                                        findCatalogProductBySku(line.sku)?.name
                                    }}
                                </div>
                            </div>
                            <Button
                                v-if="batchForm.lines.length > 1"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="text-destructive"
                                @click="removeBatchLine(index)"
                            >
                                Remove
                            </Button>
                        </div>

                        <div class="mt-4 grid grid-cols-1 gap-4">
                            <div class="grid min-w-0 gap-2">
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <Label :for="`batch-mobile-sku-${index}`"
                                        >Product code</Label
                                    >
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="w-full sm:w-auto"
                                        @click="
                                            openQrScanner({
                                                title: 'Scan product QR code',
                                                description:
                                                    'Scan a product QR code to fill in the product code for this item.',
                                                onScanned: (value) =>
                                                    applyBatchLineQrScanned(
                                                        index,
                                                        value,
                                                    ),
                                            })
                                        "
                                    >
                                        <QrCode
                                            aria-hidden="true"
                                            class="size-4"
                                        />
                                        Scan QR code
                                    </Button>
                                </div>
                                <Input
                                    :id="`batch-mobile-sku-${index}`"
                                    v-model="line.sku"
                                    required
                                    placeholder="CON-001"
                                    class="font-mono"
                                />
                                <InputError
                                    :message="batchLineError(index, 'sku')"
                                />
                            </div>

                            <div
                                v-if="
                                    findCatalogProductBySku(line.sku)?.type !==
                                    'asset'
                                "
                                class="grid min-w-0 gap-2"
                            >
                                <Label :for="`batch-mobile-qty-${index}`">
                                    Quantity (supplies)
                                </Label>
                                <Input
                                    :id="`batch-mobile-qty-${index}`"
                                    v-model="line.qty"
                                    type="number"
                                    min="1"
                                    placeholder="10"
                                    class="tabular-nums"
                                />
                                <InputError
                                    :message="batchLineError(index, 'qty')"
                                />
                            </div>

                            <div
                                v-if="
                                    !findCatalogProductBySku(line.sku) ||
                                    findCatalogProductBySku(line.sku)?.type ===
                                        'asset'
                                "
                                class="grid min-w-0 grid-cols-1 gap-2"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <Label :for="`batch-mobile-tags-${index}`">
                                        Asset tags
                                    </Label>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="w-full sm:w-auto"
                                        @click="
                                            openQrScanner({
                                                title: 'Scan asset tags',
                                                description:
                                                    'Scan one or more asset tags to add them to this item.',
                                                continuous: true,
                                                closeOnScan: false,
                                                onScanned: (value) =>
                                                    appendBatchTagCode(
                                                        index,
                                                        value,
                                                    ),
                                            })
                                        "
                                    >
                                        <QrCode
                                            aria-hidden="true"
                                            class="size-4"
                                        />
                                        Scan asset tags
                                    </Button>
                                    <OcrAssistButton
                                        v-if="
                                            findCatalogProductBySku(line.sku)
                                                ?.type === 'asset'
                                        "
                                        label="Scan text from asset tags"
                                        title="Scan text from asset tags"
                                        description="Check the asset tags for this item. Don't enter serial numbers here, and confirm the actual items yourself."
                                        field-label="Asset tags (one per line)"
                                        submit-label="Add asset tags"
                                        multiline
                                        @reviewed="
                                            (value) =>
                                                parseTagCodes(value).forEach(
                                                    (tag) =>
                                                        appendBatchTagCode(
                                                            index,
                                                            tag,
                                                        ),
                                                )
                                        "
                                    />
                                </div>
                                <textarea
                                    :id="`batch-mobile-tags-${index}`"
                                    v-model="line.tag_codes_text"
                                    rows="3"
                                    placeholder="TAG-0001&#10;TAG-0002"
                                    class="prism-field font-mono"
                                />
                                <ReceivingSerialFields
                                    v-if="
                                        findCatalogProductBySku(line.sku)
                                            ?.type === 'asset'
                                    "
                                    v-model="line.serials"
                                    :tags="parseTagCodes(line.tag_codes_text)"
                                />
                                <InputError
                                    :message="
                                        batchLineError(index, 'tag_codes')
                                    "
                                />
                            </div>

                            <div class="grid min-w-0 gap-2">
                                <Label
                                    :for="`batch-mobile-reference-${index}`"
                                    class="leading-snug"
                                >
                                    Reference number (optional)
                                </Label>
                                <Input
                                    :id="`batch-mobile-reference-${index}`"
                                    v-model="line.reference_no"
                                    placeholder="Receipt or invoice"
                                />
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="grid min-w-0 gap-2">
                                    <Label
                                        :for="`batch-mobile-received-${index}`"
                                        class="leading-snug"
                                    >
                                        Date received (optional)
                                    </Label>
                                    <Input
                                        :id="`batch-mobile-received-${index}`"
                                        v-model="line.received_at"
                                        type="date"
                                    />
                                </div>
                                <div
                                    v-if="
                                        findCatalogProductBySku(line.sku)
                                            ?.type !== 'asset'
                                    "
                                    class="grid min-w-0 gap-2"
                                >
                                    <Label
                                        :for="`batch-mobile-expires-${index}`"
                                        class="leading-snug"
                                    >
                                        Expiry date (optional)
                                    </Label>
                                    <Input
                                        :id="`batch-mobile-expires-${index}`"
                                        v-model="line.expires_at"
                                        type="date"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Desktop Batch Lines -->
                <div class="mt-4 hidden space-y-4 md:block">
                    <div
                        v-for="(line, index) in batchForm.lines"
                        :key="line.localKey"
                        class="min-w-0 rounded-xl border border-border bg-background p-4"
                    >
                        <div
                            class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3"
                        >
                            <div
                                class="flex min-w-0 flex-wrap items-center gap-2"
                            >
                                <Badge variant="outline">
                                    Item {{ index + 1 }}
                                </Badge>
                                <template
                                    v-if="findCatalogProductBySku(line.sku)"
                                >
                                    <span
                                        class="min-w-0 text-sm font-semibold wrap-break-word text-foreground"
                                    >
                                        {{
                                            findCatalogProductBySku(line.sku)
                                                ?.name
                                        }}
                                    </span>
                                    <Badge variant="secondary">
                                        {{
                                            statusLabel(
                                                findCatalogProductBySku(
                                                    line.sku,
                                                )?.type,
                                            )
                                        }}
                                    </Badge>
                                    <span
                                        class="text-xs text-muted-foreground tabular-nums"
                                    >
                                        In stock:
                                        {{
                                            findCatalogProductBySku(line.sku)
                                                ?.on_hand_qty ?? 0
                                        }}
                                    </span>
                                </template>
                            </div>

                            <div class="prism-actions">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="
                                        openQrScanner({
                                            title: 'Scan product QR code',
                                            description:
                                                'Scan a product QR code to fill in the product code for this item.',
                                            onScanned: (value) =>
                                                applyBatchLineQrScanned(
                                                    index,
                                                    value,
                                                ),
                                        })
                                    "
                                >
                                    <QrCode aria-hidden="true" class="size-4" />
                                    Scan QR code
                                </Button>
                                <Button
                                    v-if="batchForm.lines.length > 1"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="text-destructive hover:bg-destructive/10"
                                    @click="removeBatchLine(index)"
                                >
                                    <Trash2 aria-hidden="true" class="size-4" />
                                    Remove item
                                </Button>
                            </div>
                        </div>

                        <div
                            class="grid grid-cols-2 gap-4 lg:grid-cols-3 xl:grid-cols-[repeat(auto-fit,minmax(13rem,1fr))]"
                        >
                            <div class="grid min-w-0 content-start gap-2">
                                <Label
                                    :for="`batch-sku-${index}`"
                                    class="leading-snug"
                                    >Product code</Label
                                >
                                <Input
                                    :id="`batch-sku-${index}`"
                                    v-model="line.sku"
                                    required
                                    placeholder="CON-001"
                                    class="font-mono"
                                />
                                <InputError
                                    :message="batchLineError(index, 'sku')"
                                />
                            </div>

                            <div
                                v-if="
                                    findCatalogProductBySku(line.sku)?.type !==
                                    'asset'
                                "
                                class="grid min-w-0 content-start gap-2"
                            >
                                <Label
                                    :for="`batch-qty-${index}`"
                                    class="leading-snug"
                                >
                                    Quantity (supplies)
                                </Label>
                                <Input
                                    :id="`batch-qty-${index}`"
                                    v-model="line.qty"
                                    type="number"
                                    min="1"
                                    placeholder="10"
                                    class="tabular-nums"
                                />
                                <InputError
                                    :message="batchLineError(index, 'qty')"
                                />
                            </div>

                            <div class="grid min-w-0 content-start gap-2">
                                <Label
                                    :for="`batch-reference-${index}`"
                                    class="leading-snug"
                                >
                                    Reference number (optional)
                                </Label>
                                <Input
                                    :id="`batch-reference-${index}`"
                                    v-model="line.reference_no"
                                    placeholder="Receipt or invoice"
                                />
                                <InputError
                                    :message="
                                        batchLineError(index, 'reference_no')
                                    "
                                />
                            </div>

                            <div class="grid min-w-0 content-start gap-2">
                                <Label
                                    :for="`batch-received-${index}`"
                                    class="leading-snug"
                                >
                                    Date received (optional)
                                </Label>
                                <Input
                                    :id="`batch-received-${index}`"
                                    v-model="line.received_at"
                                    type="date"
                                />
                                <InputError
                                    :message="
                                        batchLineError(index, 'received_at')
                                    "
                                />
                            </div>

                            <div
                                v-if="
                                    findCatalogProductBySku(line.sku)?.type !==
                                    'asset'
                                "
                                class="grid min-w-0 content-start gap-2"
                            >
                                <Label
                                    :for="`batch-expires-${index}`"
                                    class="leading-snug"
                                >
                                    Expiry date (optional)
                                </Label>
                                <Input
                                    :id="`batch-expires-${index}`"
                                    v-model="line.expires_at"
                                    type="date"
                                />
                                <InputError
                                    :message="
                                        batchLineError(index, 'expires_at')
                                    "
                                />
                            </div>
                        </div>

                        <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
                            <div
                                v-if="
                                    !findCatalogProductBySku(line.sku) ||
                                    findCatalogProductBySku(line.sku)?.type ===
                                        'asset'
                                "
                                class="grid min-w-0 grid-cols-1 content-start gap-2"
                            >
                                <Label
                                    :for="`batch-tags-${index}`"
                                    class="leading-snug"
                                >
                                    Asset tags (for assets only)
                                </Label>
                                <textarea
                                    :id="`batch-tags-${index}`"
                                    v-model="line.tag_codes_text"
                                    rows="2"
                                    placeholder="TAG-0001&#10;TAG-0002"
                                    class="prism-field font-mono"
                                />
                                <div class="prism-actions">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        @click="
                                            openQrScanner({
                                                title: 'Scan asset tags',
                                                description:
                                                    'Scan one or more asset tags to add them to this item.',
                                                continuous: true,
                                                closeOnScan: false,
                                                onScanned: (value) =>
                                                    appendBatchTagCode(
                                                        index,
                                                        value,
                                                    ),
                                            })
                                        "
                                    >
                                        <QrCode
                                            aria-hidden="true"
                                            class="size-4"
                                        />
                                        Scan asset tags
                                    </Button>
                                    <OcrAssistButton
                                        v-if="
                                            findCatalogProductBySku(line.sku)
                                                ?.type === 'asset'
                                        "
                                        label="Scan text from asset tags"
                                        title="Scan text from asset tags"
                                        description="Check the asset tags for this item. Don't enter serial numbers here."
                                        field-label="Asset tags (one per line)"
                                        submit-label="Add asset tags"
                                        multiline
                                        @reviewed="
                                            (value) =>
                                                parseTagCodes(value).forEach(
                                                    (tag) =>
                                                        appendBatchTagCode(
                                                            index,
                                                            tag,
                                                        ),
                                                )
                                        "
                                    />
                                </div>
                                <ReceivingSerialFields
                                    v-if="
                                        findCatalogProductBySku(line.sku)
                                            ?.type === 'asset'
                                    "
                                    v-model="line.serials"
                                    :tags="parseTagCodes(line.tag_codes_text)"
                                />
                                <InputError
                                    :message="
                                        batchLineError(index, 'tag_codes')
                                    "
                                />
                            </div>

                            <div
                                class="grid min-w-0 content-start gap-2"
                                :class="
                                    findCatalogProductBySku(line.sku) &&
                                    findCatalogProductBySku(line.sku)?.type !==
                                        'asset'
                                        ? 'lg:col-span-2'
                                        : ''
                                "
                            >
                                <Label
                                    :for="`batch-notes-${index}`"
                                    class="leading-snug"
                                    >Notes (optional)</Label
                                >
                                <textarea
                                    :id="`batch-notes-${index}`"
                                    v-model="line.notes"
                                    rows="2"
                                    class="prism-field"
                                />
                                <InputError
                                    :message="batchLineError(index, 'notes')"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Batch Submission Footer -->
                <ReceivingBatchSummaryFooter
                    :populated-lines="batchSummary.populatedLines"
                    :total-consumable-qty="batchSummary.totalConsumableQty"
                    :total-asset-tags="batchSummary.totalAssetTags"
                    :processing="batchForm.processing"
                />
            </div>
        </form>

        <!-- ========================================================== -->
        <!-- MODE 3: PURCHASE ORDER RECEIVING WORKFLOW                  -->
        <!-- ========================================================== -->
        <div v-else-if="mode === 'po'" class="grid min-w-0 grid-cols-1 gap-6">
            <div
                v-if="purchaseOrders.length === 0 && !selectedPo"
                class="prism-panel px-4 py-10 text-center sm:p-12"
            >
                <div class="prism-icon-box mx-auto">
                    <FileSpreadsheet aria-hidden="true" class="size-5" />
                </div>
                <h2 class="prism-section-title mt-4">
                    No purchase orders to receive
                </h2>
                <p class="mx-auto mt-2 max-w-md text-sm text-muted-foreground">
                    Purchase orders appear here once their status is
                    <strong>Sent</strong> or
                    <strong>Partially received</strong>. You can still receive
                    stock using Single item or Multiple items.
                </p>
                <div class="prism-actions mt-6 sm:justify-center">
                    <Button
                        type="button"
                        variant="outline"
                        @click="mode = 'single'"
                    >
                        Receive a single item
                    </Button>
                </div>
            </div>

            <form
                v-else
                class="grid min-w-0 grid-cols-1 gap-6"
                @submit.prevent="submitPoReceipt"
            >
                <!-- PO Selection & Progress Header Card -->
                <section class="prism-panel prism-panel-body">
                    <!-- Card Header & Action Toolbar -->
                    <div
                        class="flex flex-col gap-4 border-b border-border pb-4 2xl:flex-row 2xl:items-center 2xl:justify-between"
                    >
                        <div class="flex min-w-0 items-start gap-3">
                            <div class="prism-icon-box">
                                <FileSpreadsheet
                                    aria-hidden="true"
                                    class="size-5"
                                />
                            </div>
                            <div class="min-w-0">
                                <h2 class="prism-section-title">
                                    Receive from a purchase order
                                </h2>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Select a purchase order, then enter or scan
                                    the items that arrived.
                                </p>
                            </div>
                        </div>

                        <div v-if="selectedPo" class="prism-actions">
                            <Button as-child variant="outline">
                                <Link
                                    :href="
                                        PurchaseOrderController.show(
                                            selectedPo.id,
                                        )
                                    "
                                >
                                    <span>View details</span>
                                    <ExternalLink
                                        aria-hidden="true"
                                        class="size-4"
                                    />
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                @click="
                                    openQrScanner({
                                        title: 'Scan delivered products',
                                        description:
                                            'Scan a product QR code to find it on this purchase order. Each scan adds 1 to the quantity for supplies.',
                                        continuous: true,
                                        closeOnScan: false,
                                        onScanned: handlePoProductMatch,
                                    })
                                "
                            >
                                <QrCode aria-hidden="true" class="size-4" />
                                Scan QR code
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                @click="fillAllPoRemaining"
                            >
                                <CheckCheck aria-hidden="true" class="size-4" />
                                Fill all remaining
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                @click="clearAllPoQuantities"
                            >
                                <RotateCcw aria-hidden="true" class="size-4" />
                                Clear entries
                            </Button>
                        </div>
                    </div>

                    <!-- Purchase Order Selector + Selected PO Progress Summary -->
                    <div
                        class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-12 lg:items-end"
                    >
                        <div
                            class="grid min-w-0 grid-cols-1 gap-2 lg:col-span-7"
                        >
                            <Label for="receiving-po-select">
                                Purchase order
                            </Label>
                            <select
                                id="receiving-po-select"
                                v-model="selectedPoId"
                                class="prism-field truncate font-medium"
                            >
                                <option
                                    v-if="selectedPo && !receivablePo"
                                    :value="String(selectedPo.id)"
                                >
                                    {{ selectedPo.po_number }} — no longer open
                                    for receiving
                                </option>
                                <option
                                    v-for="po in purchaseOrders"
                                    :key="po.id"
                                    :value="String(po.id)"
                                >
                                    {{ po.po_number }} —
                                    {{
                                        po.supplier?.name ?? 'Unknown supplier'
                                    }}
                                    ({{ po.progress_pct }}% received)
                                </option>
                            </select>
                        </div>

                        <div
                            v-if="selectedPo"
                            class="flex min-w-0 flex-col justify-between gap-2 rounded-lg border border-border bg-muted/30 px-4 py-3 text-sm lg:col-span-5"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <div
                                    class="max-w-full min-w-0 truncate"
                                    :title="
                                        selectedPo.supplier?.name ?? undefined
                                    "
                                >
                                    <span class="text-muted-foreground"
                                        >Supplier:</span
                                    >
                                    <strong class="ml-1 text-foreground">
                                        {{
                                            selectedPo.supplier?.name ??
                                            'Unknown supplier'
                                        }}
                                    </strong>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <Badge
                                        v-if="selectedPo.status"
                                        variant="secondary"
                                    >
                                        {{ statusLabel(selectedPo.status) }}
                                    </Badge>
                                    <Badge variant="outline">
                                        {{ selectedPo.progress_pct }}% received
                                    </Badge>
                                </div>
                            </div>
                            <div
                                class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-primary transition-all"
                                    :style="{
                                        width: `${Math.min(100, Math.max(0, selectedPo.progress_pct ?? 0))}%`,
                                    }"
                                />
                            </div>
                        </div>
                    </div>

                    <p
                        v-if="selectedPo && !receivablePo"
                        role="status"
                        class="mt-4 text-sm text-muted-foreground"
                    >
                        This order is no longer open for receiving. Your entries
                        are still shown for review.
                    </p>

                    <!-- Selected PO Summary & Search Bar -->
                    <div
                        v-if="selectedPo"
                        class="mt-4 grid grid-cols-1 gap-4 rounded-lg border border-border bg-muted/30 p-3 sm:p-4 xl:grid-cols-2"
                    >
                        <div class="grid min-w-0 content-start gap-2">
                            <Label for="po-mode-search" class="leading-snug">
                                Search order items
                            </Label>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <div class="relative min-w-0 flex-1">
                                    <Search
                                        aria-hidden="true"
                                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                    />
                                    <Input
                                        id="po-mode-search"
                                        v-model="poLineSearchQuery"
                                        type="search"
                                        placeholder="Name or product code"
                                        class="pl-9"
                                        @keydown.enter.prevent="
                                            handlePoProductMatch(
                                                poLineSearchQuery,
                                            )
                                        "
                                    />
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    @click="
                                        handlePoProductMatch(poLineSearchQuery)
                                    "
                                >
                                    Find and add 1
                                </Button>
                            </div>
                            <p class="text-xs text-muted-foreground">
                                Enter an exact product code or name and press
                                Enter to add 1 to its quantity.
                            </p>
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-4 sm:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]"
                        >
                            <div class="grid min-w-0 content-start gap-2">
                                <Label
                                    for="po-mode-shared-ref"
                                    class="leading-snug"
                                >
                                    Shared reference number
                                </Label>
                                <Input
                                    id="po-mode-shared-ref"
                                    v-model="poSharedRef"
                                    placeholder="Receipt or invoice"
                                />
                                <OcrAssistButton
                                    label="Read reference number"
                                    title="Read shared reference number"
                                    description="Check the reference number from your delivery document. Product details still come from this purchase order, and you enter quantities yourself."
                                    field-label="Reference number"
                                    submit-label="Use reference number"
                                    @reviewed="
                                        poSharedRef = $event.slice(0, 64)
                                    "
                                />
                            </div>
                            <div class="grid min-w-0 content-start gap-2">
                                <Label
                                    for="po-mode-shared-date"
                                    class="leading-snug"
                                >
                                    Date received
                                </Label>
                                <Input
                                    id="po-mode-shared-date"
                                    v-model="poSharedDate"
                                    type="date"
                                />
                            </div>
                        </div>
                    </div>

                    <InputError :message="poReceiveErrors.lines" class="mt-3" />
                    <InputError
                        v-for="[key, message] in Object.entries(
                            poReceiveErrors,
                        ).filter(
                            ([key]) =>
                                key !== 'lines' &&
                                !/^lines\.\d+\.(qty_received|tag_codes)$/.test(
                                    key,
                                ),
                        )"
                        :key="key"
                        :message="message"
                    />

                    <!-- PO Lines List -->
                    <div v-if="selectedPo" class="mt-4 space-y-4">
                        <div
                            v-if="
                                filteredPoLineIndices.length === 0 &&
                                poLineSearchQuery.trim()
                            "
                            class="rounded-xl border border-dashed border-border px-4 py-8 text-center"
                        >
                            <p class="text-sm font-semibold">
                                No matching items
                            </p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                Try a different search or clear it to see all
                                items.
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                class="mt-4"
                                @click="poLineSearchQuery = ''"
                            >
                                Clear search
                            </Button>
                        </div>
                        <div
                            v-for="index in filteredPoLineIndices"
                            :key="selectedPo.lines[index].id"
                            class="min-w-0 rounded-xl border border-border p-3 transition sm:p-4"
                            :class="
                                selectedPo.lines[index].qty_remaining === 0
                                    ? 'bg-muted/40 text-muted-foreground'
                                    : 'bg-background'
                            "
                        >
                            <div
                                class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
                            >
                                <div
                                    class="flex min-w-0 flex-wrap items-center gap-2"
                                >
                                    <span
                                        class="min-w-0 font-semibold wrap-break-word"
                                        >{{
                                            selectedPo.lines[index].product
                                                ?.name
                                        }}</span
                                    >
                                    <Badge
                                        variant="outline"
                                        class="max-w-full font-mono wrap-anywhere whitespace-normal"
                                    >
                                        {{
                                            selectedPo.lines[index].product?.sku
                                        }}
                                    </Badge>
                                    <span
                                        v-if="
                                            selectedPo.lines[index].product
                                                ?.variant
                                        "
                                        class="min-w-0 text-xs wrap-break-word text-muted-foreground"
                                    >
                                        {{
                                            selectedPo.lines[index].product
                                                ?.variant
                                        }}
                                    </span>
                                    <span
                                        v-if="
                                            selectedPo.lines[index].product
                                                ?.unit
                                        "
                                        class="text-xs text-muted-foreground"
                                    >
                                        Unit:
                                        {{
                                            selectedPo.lines[index].product
                                                ?.unit
                                        }}
                                    </span>
                                    <Badge variant="secondary">
                                        {{
                                            statusLabel(
                                                poReceiveForm.lines[index]
                                                    ?.product_type,
                                            )
                                        }}
                                    </Badge>
                                </div>

                                <div
                                    class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm tabular-nums lg:shrink-0"
                                >
                                    <span>
                                        Ordered:
                                        <strong>{{
                                            selectedPo.lines[index].qty_ordered
                                        }}</strong>
                                    </span>
                                    <span>
                                        Received:
                                        <strong class="text-status-success">{{
                                            selectedPo.lines[index].qty_received
                                        }}</strong>
                                    </span>
                                    <Badge variant="outline">
                                        Remaining:
                                        {{
                                            selectedPo.lines[index]
                                                .qty_remaining
                                        }}
                                    </Badge>
                                </div>
                            </div>

                            <div
                                v-if="
                                    selectedPo.lines[index].qty_remaining > 0 &&
                                    poReceiveForm.lines[index]
                                "
                                class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
                            >
                                <div
                                    v-if="
                                        poReceiveForm.lines[index]
                                            .product_type !== 'asset'
                                    "
                                    class="grid min-w-0 content-start gap-2"
                                >
                                    <Label
                                        :for="`po-mode-qty-${index}`"
                                        class="leading-snug"
                                    >
                                        Quantity to receive
                                    </Label>
                                    <div class="flex items-center gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            aria-label="Decrease quantity"
                                            @click="adjustPoLineQty(index, -1)"
                                        >
                                            <Minus class="size-4" />
                                        </Button>
                                        <Input
                                            :id="`po-mode-qty-${index}`"
                                            v-model="
                                                poReceiveForm.lines[index]
                                                    .qty_received
                                            "
                                            type="number"
                                            min="0"
                                            :max="
                                                selectedPo.lines[index]
                                                    .qty_remaining
                                            "
                                            placeholder="0"
                                            class="text-center font-semibold tabular-nums"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            aria-label="Increase quantity"
                                            @click="adjustPoLineQty(index, 1)"
                                        >
                                            <Plus class="size-4" />
                                        </Button>
                                    </div>
                                    <button
                                        type="button"
                                        class="min-h-11 cursor-pointer justify-self-start rounded-lg border border-border bg-muted/40 px-3 text-sm font-medium text-primary tabular-nums transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-8 sm:text-xs"
                                        @click="fillPoLineRemaining(index)"
                                    >
                                        Fill remaining ({{
                                            selectedPo.lines[index]
                                                .qty_remaining
                                        }})
                                    </button>
                                    <InputError
                                        :message="
                                            poReceiveErrors[
                                                `lines.${index}.qty_received`
                                            ]
                                        "
                                    />
                                </div>

                                <div class="grid min-w-0 content-start gap-2">
                                    <Label
                                        :for="`po-mode-ref-${index}`"
                                        class="leading-snug"
                                    >
                                        Reference number (optional)
                                    </Label>
                                    <Input
                                        :id="`po-mode-ref-${index}`"
                                        v-model="
                                            poReceiveForm.lines[index]
                                                .reference_no
                                        "
                                        :placeholder="
                                            poSharedRef || 'Receipt or invoice'
                                        "
                                    />
                                </div>

                                <div
                                    v-if="
                                        poReceiveForm.lines[index]
                                            .product_type === 'consumable'
                                    "
                                    class="grid min-w-0 content-start gap-2"
                                >
                                    <Label
                                        :for="`po-mode-exp-${index}`"
                                        class="leading-snug"
                                    >
                                        Expiry date (optional)
                                    </Label>
                                    <Input
                                        :id="`po-mode-exp-${index}`"
                                        v-model="
                                            poReceiveForm.lines[index]
                                                .expires_at
                                        "
                                        type="date"
                                    />
                                </div>

                                <div class="grid min-w-0 content-start gap-2">
                                    <Label
                                        :for="`po-mode-notes-${index}`"
                                        class="leading-snug"
                                    >
                                        Notes (optional)
                                    </Label>
                                    <Input
                                        :id="`po-mode-notes-${index}`"
                                        v-model="
                                            poReceiveForm.lines[index].notes
                                        "
                                        placeholder="Condition or batch details"
                                    />
                                </div>
                            </div>

                            <!-- Asset Tags for Asset PO Lines -->
                            <div
                                v-if="
                                    selectedPo.lines[index].qty_remaining > 0 &&
                                    poReceiveForm.lines[index]?.product_type ===
                                        'asset'
                                "
                                class="mt-4 grid min-w-0 grid-cols-1 gap-2 rounded-lg border border-border bg-muted/30 p-3 sm:p-4"
                            >
                                <div
                                    class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
                                >
                                    <Label
                                        :for="`po-mode-tags-${index}`"
                                        class="leading-snug tabular-nums"
                                    >
                                        Asset tags ({{
                                            parseTagCodes(
                                                poReceiveForm.lines[index]
                                                    .tag_codes_text,
                                            ).length
                                        }}
                                        of
                                        {{
                                            selectedPo.lines[index]
                                                .qty_remaining
                                        }}
                                        entered)
                                    </Label>
                                    <div class="prism-actions">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            @click="
                                                openQrScanner({
                                                    title: 'Scan asset tags',
                                                    description:
                                                        'Scan the asset tags for this purchase order item.',
                                                    continuous: true,
                                                    closeOnScan: false,
                                                    onScanned: (value) =>
                                                        appendPoAssetTag(
                                                            index,
                                                            value,
                                                        ),
                                                })
                                            "
                                        >
                                            <QrCode
                                                aria-hidden="true"
                                                class="size-4"
                                            />
                                            Scan asset tags
                                        </Button>
                                        <OcrAssistButton
                                            label="Scan text from asset tags"
                                            title="Scan text from asset tags"
                                            description="Check the asset tags for this purchase order item. Don't enter serial numbers here."
                                            field-label="Asset tags (one per line)"
                                            submit-label="Add asset tags"
                                            multiline
                                            @reviewed="
                                                (value) =>
                                                    parseTagCodes(
                                                        value,
                                                    ).forEach((tag) =>
                                                        appendPoAssetTag(
                                                            index,
                                                            tag,
                                                        ),
                                                    )
                                            "
                                        />
                                    </div>
                                </div>
                                <textarea
                                    :id="`po-mode-tags-${index}`"
                                    v-model="
                                        poReceiveForm.lines[index]
                                            .tag_codes_text
                                    "
                                    rows="2"
                                    placeholder="AST-0001&#10;AST-0002"
                                    class="prism-field font-mono"
                                />
                                <ReceivingSerialFields
                                    v-model="poReceiveForm.lines[index].serials"
                                    :tags="
                                        parseTagCodes(
                                            poReceiveForm.lines[index]
                                                .tag_codes_text,
                                        )
                                    "
                                />
                                <InputError
                                    :message="
                                        poReceiveErrors[
                                            `lines.${index}.tag_codes`
                                        ]
                                    "
                                />
                            </div>
                        </div>
                    </div>

                    <!-- PO Receipt Submit Bar -->
                    <div
                        class="mt-6 flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-muted/30 p-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div
                            class="min-w-0 text-sm wrap-break-word text-muted-foreground tabular-nums"
                        >
                            Ready to receive for
                            <strong class="text-foreground">{{
                                selectedPo?.po_number
                            }}</strong
                            >:
                            <strong class="text-foreground"
                                >{{ poReceiptStats.activeLines }}
                                {{
                                    poReceiptStats.activeLines === 1
                                        ? 'item'
                                        : 'items'
                                }}</strong
                            >
                            ({{ poReceiptStats.totalUnitsNow }}
                            {{
                                poReceiptStats.totalUnitsNow === 1
                                    ? 'unit'
                                    : 'units'
                            }})
                        </div>

                        <Button
                            type="submit"
                            :disabled="
                                poReceiveForm.processing || !receivablePo
                            "
                            class="w-full sm:w-auto"
                        >
                            <PackageCheck aria-hidden="true" class="size-4" />
                            {{
                                poReceiveForm.processing
                                    ? 'Receiving items…'
                                    : 'Receive items'
                            }}
                        </Button>
                    </div>
                </section>
            </form>
        </div>

        <!-- Catalog Browser Modal -->
        <ProductSelectDialog
            v-model:open="isCatalogOpen"
            :title="
                catalogTarget === 'single'
                    ? 'Select a product to receive'
                    : 'Select products to receive'
            "
            description="Search by name or product code, or filter by category or type."
            type-filter="all"
            :only-in-stock-default="false"
            :close-on-select="catalogTarget === 'single'"
            :exclude-skus="catalogTarget === 'batch' ? batchSelectedSkus : []"
            @select="handleCatalogSelection"
        />

        <!-- Shared Camera QR Scanner Dialog -->
        <QrScannerDialog
            v-model:open="isQrScannerOpen"
            hide-trigger
            :title="activeQrScanner?.title ?? 'Scan QR code'"
            :description="
                activeQrScanner?.description ??
                'Point your camera at a QR code or enter the code manually.'
            "
            :continuous="activeQrScanner?.continuous ?? false"
            :close-on-scan="activeQrScanner?.closeOnScan"
            @scanned="handleSharedQrScanned"
        />
    </div>
</template>
