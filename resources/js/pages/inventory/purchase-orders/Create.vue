<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    BookOpen,
    Building2,
    Calendar,
    CheckCircle2,
    Minus,
    Package,
    Plus,
    Search,
    Sparkles,
    Trash2,
} from 'lucide-vue-next';
import { computed, defineAsyncComponent, ref } from 'vue';
import PurchaseOrderController from '@/actions/App/Http/Controllers/Inventory/PurchaseOrderController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import OcrAssistButton from '@/components/inventory/OcrAssistButton.vue';
import type { ProductLookupItem } from '@/components/inventory/ProductSelectDialog.vue';
import ProductSelectDialog from '@/components/inventory/ProductSelectDialog.vue';
import { Badge } from '@/components/ui/badge';

const QrScannerDialog = defineAsyncComponent(
    () => import('@/components/inventory/QrScannerDialog.vue'),
);
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    addCalendarDays,
    formatDisplayDate,
    manilaCalendarDate,
} from '@/lib/dateFormatting';
import type { ProcurementOcrDraft } from '@/lib/ocrReview';
import { statusLabel } from '@/lib/statusLabels';
import {
    create as purchaseOrdersCreate,
    index as purchaseOrdersIndex,
} from '@/routes/inventory/purchase-orders';

type SupplierOption = {
    id: number;
    name: string;
    contact_person?: string | null;
    email?: string | null;
    phone?: string | null;
    payment_terms?: string | null;
    lead_time_days?: number | null;
};

type ProductOption = {
    id: number;
    sku: string;
    name: string;
    type?: string | null;
    category?: string | null;
    supplier_id?: number | null;
    supplier?: string | null;
    unit_price?: number | null;
    on_hand_qty?: number | null;
    reorder_threshold?: number | null;
};

type InitialLine = {
    product_id: string;
    qty_ordered: string;
    unit_price: string;
};

const props = defineProps<{
    suppliers: SupplierOption[];
    products: ProductOption[];
    initialSupplierId?: number | null;
    initialLines?: InitialLine[] | null;
}>();

defineOptions({
    name: 'InventoryPurchaseOrderCreatePage',
    layout: {
        breadcrumbs: [
            { title: 'Purchase orders', href: purchaseOrdersIndex() },
            { title: 'Add', href: purchaseOrdersCreate() },
        ],
    },
});

const form = useForm({
    supplier_id: props.initialSupplierId ? String(props.initialSupplierId) : '',
    expected_delivery_at: '',
    tax: '0',
    notes: '',
    lines: props.initialLines?.length
        ? props.initialLines.map((line) => ({ ...line }))
        : [
              {
                  product_id: '',
                  qty_ordered: '1',
                  unit_price: '',
              },
          ],
});

const quickEntryQuery = ref('');
const procurementDraft = ref<ProcurementOcrDraft | null>(null);
const documentNotice = ref('');
const documentSuppliers = computed(() => {
    const query = procurementDraft.value?.supplier.trim().toLowerCase();

    return query
        ? props.suppliers
              .filter((supplier) => supplier.name.toLowerCase().includes(query))
              .slice(0, 10)
        : [];
});

function addDocumentNote(): void {
    const draft = procurementDraft.value;

    if (!draft) {
        return;
    }

    const note = `${draft.documentType.replaceAll('_', ' ')}${draft.reference ? ` reference: ${draft.reference}` : ''}${draft.documentDate ? `; document date: ${draft.documentDate}` : ''}`;

    if (!form.notes.split('\n').includes(note)) {
        form.notes = [form.notes, note].filter(Boolean).join('\n');
    }

    documentNotice.value =
        'Document details added to your notes. The delivery date, quantities, prices, and tax were not changed.';
}
const quickEntryQty = ref(1);
const showQuickSuggestions = ref(false);
const isCatalogOpen = ref(false);
const actionNotice = ref<{
    type: 'info' | 'warning' | 'success';
    text: string;
} | null>(null);

function showNotice(
    text: string,
    type: 'info' | 'warning' | 'success' = 'info',
): void {
    actionNotice.value = { type, text };
    setTimeout(() => {
        if (actionNotice.value?.text === text) {
            actionNotice.value = null;
        }
    }, 4500);
}

const selectedSupplier = computed<SupplierOption | null>(() => {
    const id = Number(form.supplier_id || 0);

    if (!id) {
        return null;
    }

    return props.suppliers.find((s) => s.id === id) ?? null;
});

const filteredProducts = computed(() => {
    const selectedSupplierId = Number(form.supplier_id || 0);

    if (!selectedSupplierId) {
        return props.products;
    }

    return props.products.filter(
        (product) =>
            !product.supplier_id || product.supplier_id === selectedSupplierId,
    );
});

const quickSuggestions = computed(() => {
    const q = quickEntryQuery.value.trim().toLowerCase();

    if (!q) {
        return filteredProducts.value.slice(0, 6);
    }

    return filteredProducts.value
        .filter(
            (product) =>
                product.sku.toLowerCase().includes(q) ||
                product.name.toLowerCase().includes(q) ||
                (product.category ?? '').toLowerCase().includes(q),
        )
        .slice(0, 8);
});

const selectedSkus = computed<string[]>(() => {
    return form.lines
        .map((line) => findProductById(line.product_id)?.sku ?? '')
        .filter(Boolean);
});

function findProductById(productId: string | number): ProductOption | null {
    const numericId = Number(productId || 0);

    if (!numericId) {
        return null;
    }

    return props.products.find((item) => item.id === numericId) ?? null;
}

function findProductByCodeOrQuery(rawValue: string): ProductOption | null {
    const normalized = rawValue.trim().toLowerCase();

    if (!normalized) {
        return null;
    }

    // 1. Exact SKU match
    const exactSku = props.products.find(
        (item) => item.sku.toLowerCase() === normalized,
    );

    if (exactSku) {
        return exactSku;
    }

    // 2. Exact name match
    const exactName = filteredProducts.value.find(
        (item) => item.name.toLowerCase() === normalized,
    );

    if (exactName) {
        return exactName;
    }

    // 3. First suggestion in filtered products
    return quickSuggestions.value[0] ?? null;
}

function applyLeadTimeDate(): void {
    const days = selectedSupplier.value?.lead_time_days;
    const offset = days !== null && days !== undefined && days > 0 ? days : 7;
    form.expected_delivery_at = addCalendarDays(manilaCalendarDate(), offset);
}

function addOrIncrementProduct(
    product: ProductOption,
    quantityToAdd = 1,
): void {
    const qty = Math.max(1, Math.trunc(Number(quantityToAdd) || 1));

    // Check supplier compatibility
    const currentSupplierId = Number(form.supplier_id || 0);

    if (!currentSupplierId && product.supplier_id) {
        form.supplier_id = String(product.supplier_id);
    } else if (
        currentSupplierId &&
        product.supplier_id &&
        product.supplier_id !== currentSupplierId
    ) {
        showNotice(
            `${product.name} (${product.sku}) comes from ${product.supplier ?? 'another supplier'}. Add it to a separate purchase order for that supplier.`,
            'warning',
        );

        return;
    }

    const productIdStr = String(product.id);
    const existingLineIndex = form.lines.findIndex(
        (line) => line.product_id === productIdStr,
    );

    if (existingLineIndex !== -1) {
        const existingLine = form.lines[existingLineIndex];
        const nextQty =
            Math.max(0, Number(existingLine.qty_ordered) || 0) + qty;
        existingLine.qty_ordered = String(nextQty);
        showNotice(
            `Quantity for ${product.name} increased to ${nextQty}.`,
            'success',
        );

        return;
    }

    const defaultUnitPrice =
        product.unit_price !== null && product.unit_price !== undefined
            ? String(Number(product.unit_price).toFixed(2))
            : '';

    // Reuse an empty initial row if present
    const emptyLineIndex = form.lines.findIndex((line) => !line.product_id);

    if (emptyLineIndex !== -1) {
        form.lines[emptyLineIndex] = {
            product_id: productIdStr,
            qty_ordered: String(qty),
            unit_price: defaultUnitPrice,
        };
    } else {
        form.lines.push({
            product_id: productIdStr,
            qty_ordered: String(qty),
            unit_price: defaultUnitPrice,
        });
    }

    showNotice(`${product.name} added (quantity: ${qty}).`, 'success');
}

function handleQuickAdd(): void {
    const match = findProductByCodeOrQuery(quickEntryQuery.value);

    if (!match) {
        showNotice(
            `No active product matches "${quickEntryQuery.value.trim()}". Try a different search or browse products.`,
            'warning',
        );

        return;
    }

    addOrIncrementProduct(match, quickEntryQty.value);
    quickEntryQuery.value = '';
    quickEntryQty.value = 1;
    showQuickSuggestions.value = false;
}

function selectQuickSuggestion(product: ProductOption): void {
    addOrIncrementProduct(product, quickEntryQty.value);
    quickEntryQuery.value = '';
    quickEntryQty.value = 1;
    showQuickSuggestions.value = false;
}

function handleScannedCode(rawCode: string): void {
    const cleaned = rawCode.trim();
    const product = props.products.find(
        (item) => item.sku.toLowerCase() === cleaned.toLowerCase(),
    );

    if (!product) {
        showNotice(
            `No active product has the product code "${cleaned}".`,
            'warning',
        );

        return;
    }

    addOrIncrementProduct(product, 1);
}

function handleCatalogSelect(
    lookupItem: ProductLookupItem,
    quantity: number,
): void {
    const product = props.products.find(
        (item) => item.id === lookupItem.id,
    ) ?? {
        id: lookupItem.id,
        sku: lookupItem.sku,
        name: lookupItem.name,
        type: lookupItem.type,
        category: lookupItem.category,
        unit_price: lookupItem.unit_price,
        on_hand_qty: lookupItem.on_hand_qty,
        reorder_threshold: lookupItem.reorder_threshold,
    };

    addOrIncrementProduct(product, quantity);
}

function addLine(): void {
    form.lines.push({
        product_id: '',
        qty_ordered: '1',
        unit_price: '',
    });
}

function removeLine(index: number): void {
    if (form.lines.length <= 1) {
        form.lines[0] = {
            product_id: '',
            qty_ordered: '1',
            unit_price: '',
        };

        return;
    }

    form.lines.splice(index, 1);
}

function adjustLineQty(index: number, delta: number): void {
    const line = form.lines[index];

    if (!line) {
        return;
    }

    const current = Math.max(1, Number(line.qty_ordered) || 1);
    line.qty_ordered = String(Math.max(1, current + delta));
}

function onProductChange(index: number): void {
    const line = form.lines[index];

    if (!line || !line.product_id) {
        return;
    }

    // Prevent duplicate product selection across rows
    const duplicateIndex = form.lines.findIndex(
        (otherLine, otherIdx) =>
            otherIdx !== index && otherLine.product_id === line.product_id,
    );

    const product = findProductById(line.product_id);

    if (duplicateIndex !== -1) {
        const duplicateLine = form.lines[duplicateIndex];
        const mergedQty =
            (Number(duplicateLine.qty_ordered) || 1) +
            (Number(line.qty_ordered) || 1);
        duplicateLine.qty_ordered = String(mergedQty);

        if (form.lines.length > 1) {
            form.lines.splice(index, 1);
        } else {
            line.product_id = '';
        }

        if (product) {
            showNotice(
                `${product.name} was already on this order. We combined the quantities for a total of ${mergedQty}.`,
                'info',
            );
        }

        return;
    }

    if (!product) {
        return;
    }

    if (!form.supplier_id && product.supplier_id) {
        form.supplier_id = String(product.supplier_id);
    }

    if (
        (!line.unit_price || line.unit_price === '') &&
        product.unit_price !== null &&
        product.unit_price !== undefined
    ) {
        line.unit_price = String(Number(product.unit_price).toFixed(2));
    }
}

function lineSubtotal(line: {
    qty_ordered: string;
    unit_price: string;
    product_id: string;
}): number {
    const qty = Math.max(0, Number(line.qty_ordered) || 0);
    const fallbackPrice = findProductById(line.product_id)?.unit_price ?? 0;
    const price =
        line.unit_price !== ''
            ? Math.max(0, Number(line.unit_price) || 0)
            : Number(fallbackPrice || 0);

    return qty * price;
}

const populatedLineCount = computed(
    () => form.lines.filter((line) => Boolean(line.product_id)).length,
);

const totalUnitsOrdered = computed(() =>
    form.lines.reduce((sum, line) => {
        if (!line.product_id) {
            return sum;
        }

        return sum + Math.max(0, Number(line.qty_ordered) || 0);
    }, 0),
);

const orderSubtotal = computed(() =>
    form.lines.reduce((sum, line) => {
        if (!line.product_id) {
            return sum;
        }

        return sum + lineSubtotal(line);
    }, 0),
);

const parsedTax = computed(() => Math.max(0, Number(form.tax) || 0));

const orderGrandTotal = computed(() => orderSubtotal.value + parsedTax.value);

function formatMoney(value: number): string {
    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        minimumFractionDigits: 2,
    }).format(value || 0);
}

function hideSuggestionsDelayed(): void {
    setTimeout(() => {
        showQuickSuggestions.value = false;
    }, 180);
}

function submitPurchaseOrder(): void {
    form.transform((data) => ({
        supplier_id: Number(data.supplier_id),
        expected_delivery_at: data.expected_delivery_at || null,
        tax: data.tax !== '' ? Number(data.tax) : 0,
        notes: data.notes.trim() !== '' ? data.notes.trim() : null,
        lines: data.lines.map((line) => ({
            product_id: Number(line.product_id),
            qty_ordered: Number(line.qty_ordered),
            unit_price: line.unit_price !== '' ? Number(line.unit_price) : null,
        })),
    })).post(PurchaseOrderController.store().url, {
        preserveScroll: true,
    });
}
</script>

<template>
    <div class="prism-page">
        <Head title="New purchase order" />

        <div class="prism-page-header">
            <Heading
                variant="small"
                title="New purchase order"
                description="Select a supplier, add the products you need, and save the order as a draft. You can review it before sending."
            />
            <div class="prism-actions">
                <Button as-child variant="outline"
                    ><Link :href="purchaseOrdersIndex()"
                        ><ArrowLeft class="size-4" />Back to purchase
                        orders</Link
                    ></Button
                >
            </div>
        </div>

        <form
            class="grid min-w-0 grid-cols-1 gap-5 sm:gap-6 xl:grid-cols-[minmax(0,1fr)_340px]"
            @submit.prevent="submitPurchaseOrder"
        >
            <!-- Left Main Column -->
            <div class="flex min-w-0 flex-col gap-5 sm:gap-6">
                <section
                    class="prism-panel prism-panel-body grid grid-cols-1 gap-3"
                    aria-labelledby="procurement-ocr-title"
                >
                    <h2 id="procurement-ocr-title" class="prism-section-title">
                        Fill in from a document
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Scan text from an image or PDF of a quotation, invoice,
                        or delivery receipt. You choose which details to use.
                        Prices and quantities are not scanned.
                    </p>
                    <OcrAssistButton
                        label="Scan text from document"
                        title="Review scanned document"
                        description="Check the scanned text and correct any mistakes. Unclear dates must be fixed. This step does not create or send an order."
                        submit-label="Find matches"
                        help="These are only suggestions. Next, choose the matching supplier and products, then finish the purchase order as usual."
                        document
                        @document="
                            procurementDraft = $event;
                            documentNotice = '';
                        "
                    />
                    <div
                        v-if="procurementDraft"
                        class="grid min-w-0 grid-cols-1 gap-3 rounded-lg border border-border bg-muted/20 p-4"
                        data-testid="procurement-ocr-draft"
                    >
                        <p class="text-sm wrap-break-word">
                            {{ statusLabel(procurementDraft.documentType) }} ·
                            Reference number:
                            {{ procurementDraft.reference || 'Not found' }} ·
                            Document date:
                            {{
                                formatDisplayDate(
                                    procurementDraft.documentDate,
                                    'Not found',
                                )
                            }}
                        </p>
                        <Button
                            v-if="
                                procurementDraft.reference ||
                                procurementDraft.documentDate
                            "
                            type="button"
                            variant="outline"
                            class="h-auto min-h-11 max-w-full whitespace-normal sm:justify-self-start"
                            @click="addDocumentNote"
                            >Add document details to notes</Button
                        >
                        <p class="text-sm wrap-break-word">
                            Supplier on document:
                            {{
                                procurementDraft.supplier || 'Not found'
                            }}.<template v-if="documentSuppliers.length">
                                Select the matching supplier:</template
                            >
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-for="supplier in documentSuppliers"
                                :key="supplier.id"
                                type="button"
                                variant="outline"
                                class="h-auto min-h-11 max-w-full whitespace-normal"
                                @click="
                                    form.supplier_id = String(supplier.id);
                                    documentNotice =
                                        'Supplier selected. Review the items before saving.';
                                "
                                >{{ supplier.name }}</Button
                            >
                        </div>
                        <p
                            v-if="!documentSuppliers.length"
                            class="text-sm text-muted-foreground"
                        >
                            No matching supplier. Select one below. We did not
                            add a new supplier.
                        </p>
                        <Button
                            v-if="procurementDraft.productCode"
                            type="button"
                            variant="outline"
                            class="h-auto min-h-11 max-w-full whitespace-normal sm:justify-self-start"
                            @click="
                                quickEntryQuery = procurementDraft.productCode;
                                showQuickSuggestions = true;
                                documentNotice =
                                    'Product code entered in the search below. Select the correct product to add it.';
                            "
                            ><span class="min-w-0 wrap-break-word"
                                >Search for product code
                                {{ procurementDraft.productCode }}</span
                            ></Button
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            class="h-auto min-h-11 whitespace-normal sm:justify-self-start"
                            @click="procurementDraft = null"
                            >Discard suggestions</Button
                        >
                    </div>
                    <p
                        v-if="documentNotice"
                        role="status"
                        class="text-sm text-muted-foreground"
                    >
                        {{ documentNotice }}
                    </p>
                </section>
                <!-- Section 1: Supplier & Order Parameters -->
                <section class="prism-panel prism-panel-body">
                    <div
                        class="mb-4 flex items-center gap-3 border-b border-border pb-4 sm:mb-6"
                    >
                        <div class="prism-icon-box">
                            <Building2 class="size-4" />
                        </div>
                        <div class="min-w-0">
                            <h2 class="prism-section-title">
                                Supplier and delivery
                            </h2>
                            <p class="mt-0.5 text-sm text-muted-foreground">
                                Select a supplier and enter the expected
                                delivery date and any tax.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2 sm:col-span-2"
                        >
                            <Label for="supplier_id" class="font-medium">
                                Supplier
                                <span class="text-destructive">*</span>
                            </Label>
                            <select
                                id="supplier_id"
                                v-model="form.supplier_id"
                                required
                                class="prism-field truncate sm:h-9 sm:py-1"
                            >
                                <option value="">Select a supplier</option>
                                <option
                                    v-for="supplier in suppliers"
                                    :key="supplier.id"
                                    :value="String(supplier.id)"
                                >
                                    {{ supplier.name }}
                                </option>
                            </select>
                            <InputError :message="form.errors.supplier_id" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label
                                for="expected_delivery_at"
                                class="font-medium"
                                >Expected delivery date (optional)</Label
                            ><Input
                                id="expected_delivery_at"
                                v-model="form.expected_delivery_at"
                                type="date"
                            /><button
                                v-if="selectedSupplier"
                                type="button"
                                class="inline-flex min-h-11 items-center gap-1.5 justify-self-start rounded-lg text-left text-xs font-medium text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-8"
                                @click="applyLeadTimeDate"
                            >
                                <Sparkles class="size-3.5 shrink-0" /><span
                                    >Set to
                                    {{
                                        selectedSupplier.lead_time_days &&
                                        selectedSupplier.lead_time_days > 0
                                            ? selectedSupplier.lead_time_days
                                            : 7
                                    }}
                                    {{
                                        selectedSupplier.lead_time_days === 1
                                            ? 'day'
                                            : 'days'
                                    }}
                                    from today</span
                                >
                            </button>
                            <InputError
                                :message="form.errors.expected_delivery_at"
                            />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="tax" class="font-medium">
                                Tax or shipping in PHP (optional)
                            </Label>
                            <Input
                                id="tax"
                                v-model="form.tax"
                                type="number"
                                min="0"
                                step="0.01"
                                class="tabular-nums"
                            />
                            <InputError :message="form.errors.tax" />
                        </div>
                    </div>

                    <!-- Selected Supplier Metadata Strip -->
                    <div
                        v-if="selectedSupplier"
                        class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 rounded-lg border border-border bg-muted/25 px-4 py-3 text-sm"
                    >
                        <div
                            class="flex max-w-full min-w-0 flex-wrap items-center gap-x-1.5 wrap-break-word"
                        >
                            <span class="text-muted-foreground">Supplier:</span>
                            <span class="font-semibold text-foreground">{{
                                selectedSupplier.name
                            }}</span>
                        </div>
                        <div
                            v-if="selectedSupplier.contact_person"
                            class="flex max-w-full min-w-0 flex-wrap items-center gap-x-1.5 wrap-break-word"
                        >
                            <span class="text-muted-foreground"
                                >Contact person:</span
                            >
                            <span class="font-medium text-foreground">{{
                                selectedSupplier.contact_person
                            }}</span>
                        </div>
                        <div
                            v-if="selectedSupplier.payment_terms"
                            class="flex max-w-full min-w-0 flex-wrap items-center gap-x-1.5 wrap-break-word"
                        >
                            <span class="text-muted-foreground"
                                >Payment terms:</span
                            >
                            <Badge
                                variant="outline"
                                class="max-w-full whitespace-normal"
                            >
                                {{ selectedSupplier.payment_terms }}
                            </Badge>
                        </div>
                        <div
                            v-if="
                                selectedSupplier.lead_time_days !== null &&
                                selectedSupplier.lead_time_days !== undefined
                            "
                            class="flex max-w-full min-w-0 flex-wrap items-center gap-x-1.5 wrap-break-word"
                        >
                            <span class="text-muted-foreground"
                                >Delivery time:</span
                            >
                            <span
                                class="font-medium text-foreground tabular-nums"
                                >{{ selectedSupplier.lead_time_days }}
                                {{
                                    selectedSupplier.lead_time_days === 1
                                        ? 'day'
                                        : 'days'
                                }}</span
                            >
                        </div>
                    </div>
                </section>

                <!-- Section 2: Multi-Method Product Selection & Line Items -->
                <section class="prism-panel prism-panel-body">
                    <div
                        class="flex flex-col gap-4 border-b border-border pb-4"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <div class="prism-icon-box">
                                <Package class="size-4" />
                            </div>
                            <div class="min-w-0">
                                <h2 class="prism-section-title">Items</h2>
                                <p class="mt-0.5 text-sm text-muted-foreground">
                                    Search for products, scan a QR code, or
                                    browse the product list.
                                </p>
                            </div>
                        </div>

                        <div class="prism-actions">
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                class="sm:min-h-11"
                                @click="isCatalogOpen = true"
                            >
                                <BookOpen class="size-4" />
                                Browse products
                            </Button>
                            <QrScannerDialog
                                button-label="Scan QR code"
                                button-size="sm"
                                title="Scan product QR code"
                                description="Scan a product label to add the product to this order or increase its quantity."
                                @scanned="handleScannedCode"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="sm:min-h-11"
                                @click="addLine"
                            >
                                <Plus class="size-4" />
                                Add item
                            </Button>
                        </div>
                    </div>

                    <!-- Quick Search / Manual SKU Entry Bar -->
                    <div
                        class="mt-4 rounded-lg border border-primary/20 bg-primary/[0.03] p-3 sm:p-4"
                    >
                        <Label
                            for="po-quick-product-entry"
                            class="font-medium text-foreground"
                            >Search products
                        </Label>
                        <div
                            class="mt-2 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center"
                        >
                            <div class="relative min-w-0 sm:min-w-56 sm:flex-1">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="po-quick-product-entry"
                                    v-model="quickEntryQuery"
                                    type="search"
                                    placeholder="Name or product code"
                                    class="pl-9"
                                    autocomplete="off"
                                    @focus="showQuickSuggestions = true"
                                    @input="showQuickSuggestions = true"
                                    @blur="hideSuggestionsDelayed"
                                    @keydown.enter.prevent="handleQuickAdd"
                                />

                                <!-- Instant Autocomplete Dropdown -->
                                <div
                                    v-if="
                                        showQuickSuggestions &&
                                        quickSuggestions.length > 0
                                    "
                                    class="absolute z-30 mt-1 max-h-72 w-full overflow-y-auto overscroll-contain rounded-lg border border-border bg-popover p-1.5 text-popover-foreground shadow-lg"
                                >
                                    <div
                                        class="px-2 py-1 text-xs font-medium text-muted-foreground"
                                    >
                                        Matching products
                                    </div>
                                    <button
                                        v-for="item in quickSuggestions"
                                        :key="item.id"
                                        type="button"
                                        class="flex min-h-11 w-full items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-left text-sm transition-colors hover:bg-muted"
                                        @mousedown.prevent="
                                            selectQuickSuggestion(item)
                                        "
                                    >
                                        <div class="min-w-0 flex-1">
                                            <div
                                                class="flex flex-wrap items-center gap-1.5"
                                            >
                                                <span
                                                    class="max-w-full min-w-0 truncate font-semibold text-foreground"
                                                    :title="item.name"
                                                    >{{ item.name }}</span
                                                >
                                                <Badge
                                                    variant="outline"
                                                    class="max-w-full font-mono"
                                                >
                                                    {{ item.sku }}
                                                </Badge>
                                                <Badge
                                                    v-if="item.type === 'asset'"
                                                    variant="secondary"
                                                >
                                                    Asset
                                                </Badge>
                                            </div>
                                            <div
                                                class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground tabular-nums"
                                            >
                                                <span v-if="item.category">
                                                    {{ item.category }}
                                                </span>
                                                <span
                                                    >In stock:
                                                    <strong
                                                        class="text-foreground"
                                                        >{{
                                                            item.on_hand_qty ??
                                                            0
                                                        }}</strong
                                                    >
                                                </span>
                                                <span
                                                    v-if="
                                                        item.unit_price !==
                                                            null &&
                                                        item.unit_price !==
                                                            undefined
                                                    "
                                                >
                                                    •
                                                    {{
                                                        formatMoney(
                                                            Number(
                                                                item.unit_price,
                                                            ),
                                                        )
                                                    }}
                                                </span>
                                            </div>
                                        </div>
                                        <span
                                            class="shrink-0 rounded-lg bg-primary/10 px-2 py-1 text-xs font-semibold text-primary"
                                            >Add
                                        </span>
                                    </button>
                                </div>
                            </div>

                            <div class="flex min-w-0 items-center gap-2">
                                <div class="w-24 shrink-0">
                                    <Label for="po-quick-qty" class="sr-only">
                                        Quantity to add
                                    </Label>
                                    <Input
                                        id="po-quick-qty"
                                        v-model.number="quickEntryQty"
                                        type="number"
                                        min="1"
                                        max="1000000"
                                        class="px-1 text-center tabular-nums"
                                        placeholder="Quantity"
                                        title="Quantity"
                                    />
                                </div>
                                <Button
                                    type="button"
                                    variant="default"
                                    class="min-w-0 flex-1 px-2 sm:flex-none sm:px-4"
                                    @click="handleQuickAdd"
                                >
                                    <Plus class="size-4" />
                                    Add to order
                                </Button>
                            </div>
                        </div>

                        <!-- Action Notice Banner -->
                        <div
                            v-if="actionNotice"
                            role="status"
                            aria-live="polite"
                            class="mt-3 flex items-start gap-2 rounded-lg border px-3 py-2 text-sm font-medium"
                            :class="{
                                'border-status-success/30 bg-status-success/10 text-status-success':
                                    actionNotice.type === 'success',
                                'border-status-warning/30 bg-status-warning/10 text-status-warning':
                                    actionNotice.type === 'warning',
                                'border-primary/30 bg-primary/10 text-primary':
                                    actionNotice.type === 'info',
                            }"
                        >
                            <AlertCircle
                                v-if="actionNotice.type === 'warning'"
                                class="mt-0.5 size-4 shrink-0"
                            /><CheckCircle2
                                v-else
                                class="mt-0.5 size-4 shrink-0"
                            /><span class="min-w-0 wrap-break-word">{{
                                actionNotice.text
                            }}</span>
                        </div>
                    </div>

                    <InputError :message="form.errors.lines" class="mt-2" />

                    <!-- Line Items List -->
                    <div class="mt-4 space-y-3">
                        <div
                            v-for="(line, index) in form.lines"
                            :key="index"
                            class="@container min-w-0 rounded-lg border border-border bg-background p-3 sm:p-4"
                        >
                            <!-- Line Card Header Bar -->
                            <div
                                class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3"
                            >
                                <div
                                    class="flex min-w-0 flex-wrap items-center gap-2"
                                >
                                    <Badge variant="outline"
                                        >Item {{ index + 1 }}
                                    </Badge>
                                    <template
                                        v-if="findProductById(line.product_id)"
                                    >
                                        <Badge
                                            variant="outline"
                                            class="max-w-full font-mono"
                                            title="Product code"
                                        >
                                            {{
                                                findProductById(line.product_id)
                                                    ?.sku
                                            }}
                                        </Badge>
                                        <Badge variant="secondary"
                                            >{{
                                                statusLabel(
                                                    findProductById(
                                                        line.product_id,
                                                    )?.type ?? 'item',
                                                )
                                            }}
                                        </Badge>
                                        <span
                                            v-if="
                                                findProductById(line.product_id)
                                                    ?.category
                                            "
                                            class="min-w-0 text-xs wrap-break-word text-muted-foreground"
                                            >•
                                            {{
                                                findProductById(line.product_id)
                                                    ?.category
                                            }}
                                        </span>
                                        <span
                                            class="text-xs text-muted-foreground tabular-nums"
                                            >• In stock:
                                            <strong
                                                :class="
                                                    (findProductById(
                                                        line.product_id,
                                                    )?.on_hand_qty ?? 0) <=
                                                    (findProductById(
                                                        line.product_id,
                                                    )?.reorder_threshold ?? 0)
                                                        ? 'text-status-warning'
                                                        : 'text-foreground'
                                                "
                                            >
                                                {{
                                                    findProductById(
                                                        line.product_id,
                                                    )?.on_hand_qty ?? 0
                                                }}
                                            </strong>
                                        </span>
                                    </template>
                                </div>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                    @click="removeLine(index)"
                                >
                                    <Trash2 class="size-4" />
                                    Remove
                                </Button>
                            </div>

                            <!-- 4-Column Line Fields Grid -->
                            <div
                                class="grid grid-cols-1 gap-4 @md:grid-cols-2 @4xl:grid-cols-12"
                            >
                                <!-- Product Select -->
                                <div
                                    class="grid min-w-0 grid-cols-1 content-start gap-1.5 @md:col-span-2 @4xl:col-span-4"
                                >
                                    <Label
                                        :for="`po-line-product-${index}`"
                                        class="text-sm font-medium"
                                    >
                                        Product
                                    </Label>

                                    <select
                                        :id="`po-line-product-${index}`"
                                        v-model="line.product_id"
                                        required
                                        class="prism-field truncate sm:h-9 sm:py-1"
                                        @change="onProductChange(index)"
                                    >
                                        <option value="">
                                            Select a product
                                        </option>
                                        <option
                                            v-for="product in filteredProducts"
                                            :key="product.id"
                                            :value="String(product.id)"
                                        >
                                            {{ product.sku }} –
                                            {{ product.name }}
                                        </option>
                                    </select>

                                    <InputError
                                        :message="
                                            form.errors[
                                                `lines.${index}.product_id`
                                            ]
                                        "
                                    />
                                </div>

                                <!-- Quantity Ordered with Steppers -->
                                <div
                                    class="grid min-w-0 grid-cols-1 content-start gap-1.5 @md:col-span-2 @4xl:col-span-3"
                                >
                                    <Label
                                        :for="`po-line-qty-${index}`"
                                        class="text-sm font-medium"
                                    >
                                        Quantity
                                    </Label>
                                    <div class="flex items-center gap-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            aria-label="Decrease quantity"
                                            @click="adjustLineQty(index, -1)"
                                        >
                                            <Minus class="size-3.5" />
                                        </Button>
                                        <Input
                                            :id="`po-line-qty-${index}`"
                                            v-model="line.qty_ordered"
                                            type="number"
                                            min="1"
                                            max="1000000"
                                            required
                                            class="min-w-0 px-2 text-center font-medium tabular-nums"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            aria-label="Increase quantity"
                                            @click="adjustLineQty(index, 1)"
                                        >
                                            <Plus class="size-3.5" />
                                        </Button>
                                    </div>
                                    <InputError
                                        :message="
                                            form.errors[
                                                `lines.${index}.qty_ordered`
                                            ]
                                        "
                                    />
                                </div>

                                <!-- Unit Price -->
                                <div
                                    class="grid min-w-0 grid-cols-1 content-start gap-1.5 @4xl:col-span-2"
                                >
                                    <Label
                                        :for="`po-line-price-${index}`"
                                        class="text-sm font-medium"
                                    >
                                        Unit price (PHP)
                                    </Label>
                                    <Input
                                        :id="`po-line-price-${index}`"
                                        v-model="line.unit_price"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        placeholder="0.00"
                                        class="tabular-nums"
                                    />
                                    <InputError
                                        :message="
                                            form.errors[
                                                `lines.${index}.unit_price`
                                            ]
                                        "
                                    />
                                </div>

                                <!-- Calculated Line Subtotal -->
                                <div
                                    class="grid min-w-0 grid-cols-1 content-start gap-1.5 @4xl:col-span-3"
                                >
                                    <span
                                        class="text-sm leading-snug font-medium text-muted-foreground"
                                        >Subtotal
                                    </span>
                                    <div
                                        class="flex min-h-11 items-center rounded-lg border border-border bg-muted/30 px-3 py-1 font-mono text-sm font-semibold wrap-anywhere text-foreground tabular-nums sm:min-h-9"
                                    >
                                        {{ formatMoney(lineSubtotal(line)) }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Section 3: Notes -->
                <section class="prism-panel prism-panel-body">
                    <div class="grid grid-cols-1 gap-2">
                        <Label for="notes" class="font-medium"
                            >Notes and delivery instructions (optional)
                        </Label>
                        <textarea
                            id="notes"
                            v-model="form.notes"
                            rows="3"
                            placeholder="e.g. delivery entrance, budget reference, or packaging instructions"
                            class="prism-field"
                        />
                        <InputError :message="form.errors.notes" />
                    </div>
                </section>
            </div>

            <!-- Right Sidebar: Sticky Order Summary -->
            <aside
                class="flex min-w-0 flex-col gap-4 xl:sticky xl:top-6 xl:self-start"
            >
                <div class="prism-panel prism-panel-body">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="prism-section-title">Order summary</h2>
                        <Badge variant="outline">Draft</Badge>
                    </div>

                    <dl
                        class="mt-4 space-y-3 border-b border-border pb-4 text-sm"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <dt class="shrink-0 text-muted-foreground">
                                Supplier
                            </dt>
                            <dd
                                class="min-w-0 truncate font-semibold text-foreground"
                                :title="selectedSupplier?.name"
                            >
                                {{ selectedSupplier?.name || 'Not selected' }}
                            </dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="shrink-0 text-muted-foreground">
                                Expected delivery
                            </dt>
                            <dd
                                class="inline-flex items-center gap-1 text-right font-medium text-foreground tabular-nums"
                            >
                                <Calendar
                                    v-if="form.expected_delivery_at"
                                    class="size-3.5 shrink-0 text-muted-foreground"
                                />
                                {{
                                    formatDisplayDate(
                                        form.expected_delivery_at,
                                        'Not set',
                                    )
                                }}
                            </dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="shrink-0 text-muted-foreground">
                                Items
                            </dt>
                            <dd
                                class="font-semibold text-foreground tabular-nums"
                            >
                                {{ populatedLineCount }}
                            </dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="shrink-0 text-muted-foreground">
                                Total quantity
                            </dt>
                            <dd
                                class="font-semibold text-foreground tabular-nums"
                            >
                                {{ totalUnitsOrdered }}
                            </dd>
                        </div>
                    </dl>

                    <dl class="mt-4 space-y-3 text-sm">
                        <div
                            class="flex flex-wrap items-center justify-between gap-x-3"
                        >
                            <dt class="text-muted-foreground">Subtotal</dt>
                            <dd class="font-mono font-medium tabular-nums">
                                {{ formatMoney(orderSubtotal) }}
                            </dd>
                        </div>
                        <div
                            class="flex flex-wrap items-center justify-between gap-x-3"
                        >
                            <dt class="text-muted-foreground">
                                Tax or shipping
                            </dt>
                            <dd class="font-mono font-medium tabular-nums">
                                {{ formatMoney(parsedTax) }}
                            </dd>
                        </div>
                        <div
                            class="flex flex-wrap items-center justify-between gap-x-3 border-t border-border pt-3"
                        >
                            <dt class="font-semibold text-foreground">
                                Estimated total
                            </dt>
                            <dd
                                class="font-mono text-base font-bold text-primary tabular-nums"
                            >
                                {{ formatMoney(orderGrandTotal) }}
                            </dd>
                        </div>
                    </dl>

                    <div class="mt-6 flex flex-col gap-2">
                        <Button
                            type="submit"
                            :disabled="form.processing"
                            class="w-full"
                        >
                            <CheckCircle2 class="size-4" />
                            {{ form.processing ? 'Saving…' : 'Save draft' }}
                        </Button>
                        <Button
                            as-child
                            variant="outline"
                            type="button"
                            class="w-full"
                        >
                            <Link :href="purchaseOrdersIndex()">Cancel</Link>
                        </Button>
                    </div>
                </div>
            </aside>
        </form>

        <!-- Reusable Catalog Browser Modal -->
        <ProductSelectDialog
            v-model:open="isCatalogOpen"
            title="Browse products"
            description="Search by name or product code, filter by category or type, and add products to this order."
            type-filter="all"
            :only-in-stock-default="false"
            :exclude-skus="selectedSkus"
            @select="handleCatalogSelect"
        />
    </div>
</template>
