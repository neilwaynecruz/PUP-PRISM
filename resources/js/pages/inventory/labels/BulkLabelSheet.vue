<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Download,
    Eye,
    Leaf,
    Printer,
    SlidersHorizontal,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as productsIndex } from '@/routes/inventory/products';
import { pdf as productLabelsPdf } from '@/routes/inventory/products/labels';

type LabelProduct = {
    id: number;
    sku: string;
    name: string;
    type: 'consumable' | 'asset';
    category: string | null;
    qr_svg: string;
};

const props = defineProps<{
    labels: LabelProduct[];
    total_products: number;
    initial_config: {
        copies: number;
        paper_size: 'a4' | 'letter';
        grid_preset:
            | 'compact_30'
            | 'standard_24'
            | 'medium_18'
            | 'large_12'
            | 'single_1';
        show_sku: boolean;
        show_name: boolean;
        show_category: boolean;
    };
    filters?: {
        search: string | null;
        category_id: number | null;
        type: string | null;
    };
}>();

defineOptions({
    name: 'BulkLabelSheetPage',
    layout: {
        breadcrumbs: [
            { title: 'Products', href: productsIndex() },
            { title: 'Print QR labels', href: '#' },
        ],
    },
});

const copies = ref(props.initial_config.copies ?? 1);
const paperSize = ref<'a4' | 'letter'>(props.initial_config.paper_size ?? 'a4');
const gridPreset = ref<
    'compact_30' | 'standard_24' | 'medium_18' | 'large_12' | 'single_1'
>(props.initial_config.grid_preset ?? 'standard_24');
const showSku = ref(props.initial_config.show_sku ?? true);
const showName = ref(props.initial_config.show_name ?? true);
const showCategory = ref(props.initial_config.show_category ?? false);
const maxCopies = computed(() =>
    Math.max(1, Math.min(50, Math.floor(500 / props.labels.length))),
);

watch(copies, (value) => {
    if (!Number.isFinite(value)) {
        copies.value = 1;

        return;
    }

    copies.value = Math.min(maxCopies.value, Math.max(1, Math.trunc(value)));
});

const gridPresets = [
    {
        id: 'compact_30',
        name: 'Compact (30  per sheet)',
        description: '3 columns × 10 rows • Uses the least paper',
        cols: 3,
        rows: 10,
        perSheet: 30,
    },
    {
        id: 'standard_24',
        name: 'Standard (24  per sheet)',
        description: '3 columns × 8 rows • Good for everyday use',
        cols: 3,
        rows: 8,
        perSheet: 24,
    },
    {
        id: 'medium_18',
        name: 'Medium (18  per sheet)',
        description: '3 columns × 6 rows • Easier to scan',
        cols: 3,
        rows: 6,
        perSheet: 18,
    },
    {
        id: 'large_12',
        name: 'Large (12  per sheet)',
        description: '2 columns × 6 rows • Good for asset tags',
        cols: 2,
        rows: 6,
        perSheet: 12,
    },
    {
        id: 'single_1',
        name: 'Single (1  per sheet)',
        description: '1 label per sheet • Full-page sign',
        cols: 1,
        rows: 1,
        perSheet: 1,
    },
] as const;

const activePreset = computed(() => {
    return gridPresets.find((p) => p.id === gridPreset.value) ?? gridPresets[1];
});

const activeLayout = computed(() => {
    const isLetter = paperSize.value === 'letter';

    switch (gridPreset.value) {
        case 'compact_30':
            return {
                marginMm: 6,
                gapMm: 1,
                cellHeightMm: isLetter ? 25 : 26,
                qrSizePx: 42,
            };
        case 'standard_24':
            return {
                marginMm: 8,
                gapMm: 2,
                cellHeightMm: isLetter ? 30 : 32,
                qrSizePx: 54,
            };
        case 'medium_18':
            return {
                marginMm: 8,
                gapMm: 2,
                cellHeightMm: isLetter ? 41 : 42,
                qrSizePx: 72,
            };
        case 'large_12':
            return {
                marginMm: 8,
                gapMm: 2,
                cellHeightMm: isLetter ? 41 : 42,
                qrSizePx: 80,
            };
        case 'single_1':
            return {
                marginMm: 20,
                gapMm: 0,
                cellHeightMm: 220,
                qrSizePx: 200,
            };
        default:
            return {
                marginMm: 8,
                gapMm: 2,
                cellHeightMm: isLetter ? 30 : 32,
                qrSizePx: 54,
            };
    }
});

let printPageStyle: HTMLStyleElement | null = null;

function updatePrintPageStyle(): void {
    if (!printPageStyle) {
        return;
    }

    printPageStyle.textContent = `@media print { @page { size: ${paperSize.value} portrait; margin: ${activeLayout.value.marginMm}mm; } }`;
}

onMounted(() => {
    printPageStyle = document.createElement('style');
    printPageStyle.dataset.productLabelPrintLayout = 'true';
    document.head.appendChild(printPageStyle);
    updatePrintPageStyle();
});

watch([paperSize, gridPreset], updatePrintPageStyle);

onBeforeUnmount(() => {
    printPageStyle?.remove();
    printPageStyle = null;
});

// Build flat array of items based on copies
const expandedLabels = computed(() => {
    const list: LabelProduct[] = [];
    const count = Math.max(1, Math.min(maxCopies.value, copies.value));

    for (const label of props.labels) {
        for (let i = 0; i < count; i++) {
            list.push(label);
        }
    }

    return list;
});

const totalLabelsCount = computed(() => expandedLabels.value.length);

const sheetsCount = computed(() => {
    const perSheet = activePreset.value.perSheet;

    return Math.ceil(totalLabelsCount.value / perSheet) || 1;
});

// Group labels by sheet
const paginatedSheets = computed(() => {
    const perSheet = activePreset.value.perSheet;
    const sheets: LabelProduct[][] = [];

    for (let i = 0; i < expandedLabels.value.length; i += perSheet) {
        sheets.push(expandedLabels.value.slice(i, i + perSheet));
    }

    return sheets.length > 0 ? sheets : [[]];
});

const paperSavedSheets = computed(() => {
    const singleSheets = totalLabelsCount.value;
    const bulkSheets = sheetsCount.value;

    return Math.max(0, singleSheets - bulkSheets);
});

function handlePrint(): void {
    window.print();
}

function handleDownloadPdf(): void {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = productLabelsPdf.url();

    // CSRF Token (meta tag with XSRF cookie fallback)
    const metaToken = (
        document.querySelector(
            'meta[name="csrf-token"]',
        ) as HTMLMetaElement | null
    )?.content;
    const cookieToken = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='))
        ?.split('=')[1];
    const csrfToken =
        metaToken || (cookieToken ? decodeURIComponent(cookieToken) : '');

    if (csrfToken) {
        const csrfInput = document.createElement('input');
        csrfInput.type = 'hidden';
        csrfInput.name = '_token';
        csrfInput.value = csrfToken;
        form.appendChild(csrfInput);
    }

    const appendField = (name: string, value: string) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    };

    appendField('copies', String(copies.value));
    appendField('paper_size', paperSize.value);
    appendField('grid_preset', gridPreset.value);
    appendField('show_sku', showSku.value ? '1' : '0');
    appendField('show_name', showName.value ? '1' : '0');
    appendField('show_category', showCategory.value ? '1' : '0');

    for (const label of props.labels) {
        appendField('product_ids[]', String(label.id));
    }

    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
}
</script>

<template>
    <Head title="Print QR labels" />

    <div class="prism-page print:p-0">
        <!-- Top Toolbar Header (Hidden when printing) -->
        <div class="prism-page-header print:hidden">
            <Heading
                variant="small"
                title="Print QR labels"
                description="Choose a layout and the number of copies, then print your labels or download them as a PDF."
                class="min-w-0"
            />
            <div class="prism-actions">
                <Button variant="ghost" as-child>
                    <Link :href="productsIndex()">
                        <ArrowLeft />
                        <span>Back to products</span>
                    </Link>
                </Button>
                <Button variant="outline" @click="handleDownloadPdf">
                    <Download class="text-primary" />
                    <span>Download PDF</span>
                </Button>
                <Button @click="handlePrint">
                    <Printer />
                    <span>Print labels</span>
                </Button>
            </div>
        </div>

        <!-- Layout Controls and Summary (Hidden in Print) -->
        <div
            class="grid grid-cols-1 gap-4 sm:gap-6 xl:grid-cols-[minmax(0,1fr)_320px] print:hidden"
        >
            <div class="prism-panel prism-panel-body">
                <div class="flex items-center gap-2">
                    <SlidersHorizontal class="size-4 shrink-0 text-primary" />
                    <h2 class="prism-section-title">Label settings</h2>
                </div>

                <div
                    class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 2xl:grid-cols-3"
                >
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label for="label-layout">Layout</Label>
                        <select
                            id="label-layout"
                            v-model="gridPreset"
                            class="prism-field truncate"
                        >
                            <option
                                v-for="preset in gridPresets"
                                :key="preset.id"
                                :value="preset.id"
                            >
                                {{ preset.name }}
                            </option>
                        </select>
                        <p class="text-xs text-muted-foreground">
                            {{ activePreset.description }}
                        </p>
                    </div>
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label for="label-paper-size">Paper size</Label>
                        <select
                            id="label-paper-size"
                            v-model="paperSize"
                            class="prism-field truncate"
                        >
                            <option value="a4">A4 (210 × 297 mm)</option>
                            <option value="letter">Letter (8.5 × 11 in)</option>
                        </select>
                    </div>
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label for="label-copies">Copies per product</Label>
                        <Input
                            id="label-copies"
                            v-model.number="copies"
                            type="number"
                            min="1"
                            :max="maxCopies"
                            class="rounded-lg tabular-nums"
                        />
                        <p class="text-xs text-muted-foreground">
                            Up to {{ maxCopies }} per product for this
                            selection.
                        </p>
                    </div>
                    <div
                        class="grid min-w-0 grid-cols-1 content-start gap-2 sm:col-span-2 2xl:col-span-3"
                    >
                        <Label>Details to include</Label>
                        <div
                            class="flex flex-col sm:flex-row sm:flex-wrap sm:gap-x-6"
                        >
                            <label
                                class="flex min-h-11 cursor-pointer items-center gap-2 text-sm sm:min-h-9"
                            >
                                <Checkbox
                                    aria-label="Include product code"
                                    :model-value="showSku"
                                    @update:model-value="
                                        (value) => (showSku = value === true)
                                    "
                                />
                                <span>Product code</span>
                            </label>
                            <label
                                class="flex min-h-11 cursor-pointer items-center gap-2 text-sm sm:min-h-9"
                            >
                                <Checkbox
                                    aria-label="Include product name"
                                    :model-value="showName"
                                    @update:model-value="
                                        (value) => (showName = value === true)
                                    "
                                />
                                <span>Product name</span>
                            </label>
                            <label
                                class="flex min-h-11 cursor-pointer items-center gap-2 text-sm sm:min-h-9"
                            >
                                <Checkbox
                                    aria-label="Include product category"
                                    :model-value="showCategory"
                                    @update:model-value="
                                        (value) =>
                                            (showCategory = value === true)
                                    "
                                />
                                <span>Category</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div
                class="prism-panel prism-panel-body flex flex-col justify-between gap-4"
            >
                <div>
                    <div class="flex items-center gap-2">
                        <Leaf class="size-4 shrink-0 text-status-success" />
                        <h2 class="prism-section-title">Summary</h2>
                    </div>
                    <div class="mt-4 grid grid-cols-2 gap-4">
                        <div class="min-w-0">
                            <div class="text-sm text-muted-foreground">
                                Total labels
                            </div>
                            <div
                                class="text-2xl font-semibold text-foreground tabular-nums"
                            >
                                {{ totalLabelsCount }}
                            </div>
                        </div>
                        <div class="min-w-0">
                            <div class="text-sm text-muted-foreground">
                                Pages needed
                            </div>
                            <div
                                class="text-2xl font-semibold text-foreground tabular-nums"
                            >
                                {{ sheetsCount }}
                            </div>
                        </div>
                    </div>
                </div>
                <div
                    class="border-t border-border pt-3 text-sm text-muted-foreground"
                >
                    <span class="font-semibold text-status-success"
                        >Paper saved:</span
                    >
                    {{ paperSavedSheets }}
                    {{ paperSavedSheets === 1 ? 'sheet' : 'sheets' }} compared
                    with printing one label per page.
                </div>
            </div>
        </div>

        <!-- Live Print Preview Sheets -->
        <div class="print:block">
            <div
                class="mb-4 flex flex-col gap-1 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:gap-2 print:hidden"
            >
                <div class="flex items-center gap-2">
                    <Eye class="size-4 shrink-0 text-primary" />
                    <h2 class="prism-section-title">
                        Preview ({{ sheetsCount }}
                        {{ sheetsCount === 1 ? 'sheet' : 'sheets' }})
                    </h2>
                </div>
                <div class="text-sm text-muted-foreground">
                    Paper size:
                    <span class="font-medium text-foreground">{{
                        paperSize === 'a4' ? 'A4' : 'Letter'
                    }}</span>
                    • Layout:
                    <span class="font-medium text-foreground">{{
                        activePreset.name
                    }}</span>
                </div>
            </div>

            <!-- Sheets Container -->
            <div class="space-y-8 print:space-y-0">
                <div
                    v-for="(sheet, sheetIndex) in paginatedSheets"
                    :key="sheetIndex"
                    class="sheet-page mx-auto overflow-hidden rounded-xl border border-border/80 bg-white p-6 shadow-sm dark:bg-white dark:text-black print:m-0 print:rounded-none print:border-none print:p-0 print:shadow-none"
                    :style="{
                        width: paperSize === 'a4' ? '210mm' : '8.5in',
                        maxWidth: '100%',
                        minHeight: paperSize === 'a4' ? '297mm' : '11in',
                        padding: `${activeLayout.marginMm}mm`,
                    }"
                >
                    <!-- Sheet grid -->
                    <div
                        class="grid gap-2"
                        :style="{
                            gridTemplateColumns: `repeat(${activePreset.cols}, minmax(0, 1fr))`,
                            gap: `${activeLayout.gapMm}mm`,
                        }"
                    >
                        <div
                            v-for="(item, itemIndex) in sheet"
                            :key="`${sheetIndex}-${itemIndex}`"
                            class="label-card flex flex-col items-center justify-between overflow-hidden rounded-lg border border-dashed border-slate-300 bg-white px-1.5 py-1 text-center transition dark:border-slate-300 dark:bg-white dark:text-black"
                            :style="{
                                height: `${activeLayout.cellHeightMm}mm`,
                                maxHeight: `${activeLayout.cellHeightMm}mm`,
                            }"
                        >
                            <!-- Product Name -->
                            <div
                                v-if="showName"
                                class="w-full shrink-0 truncate leading-tight font-bold text-slate-900"
                                :class="
                                    gridPreset === 'compact_30'
                                        ? 'text-[8.5px]'
                                        : gridPreset === 'standard_24'
                                          ? 'text-[9.5px]'
                                          : 'text-[11px]'
                                "
                                :title="item.name"
                            >
                                {{ item.name }}
                            </div>

                            <!-- Centered QR Code with constrained SVG size -->
                            <div
                                class="my-0.5 flex shrink-0 items-center justify-center [&>svg]:block [&>svg]:h-full [&>svg]:max-h-full [&>svg]:w-full [&>svg]:max-w-full"
                                :style="{
                                    width: `${activeLayout.qrSizePx}px`,
                                    height: `${activeLayout.qrSizePx}px`,
                                    maxWidth: `${activeLayout.qrSizePx}px`,
                                    maxHeight: `${activeLayout.qrSizePx}px`,
                                }"
                                v-html="item.qr_svg"
                            />

                            <!-- SKU, Category, and Branding Container -->
                            <div
                                class="flex w-full shrink-0 flex-col items-center justify-center leading-none"
                            >
                                <div
                                    v-if="showSku"
                                    class="font-mono font-semibold tracking-wider text-slate-800"
                                    :class="
                                        gridPreset === 'compact_30'
                                            ? 'text-[8px]'
                                            : gridPreset === 'standard_24'
                                              ? 'text-[9px]'
                                              : 'text-[10px]'
                                    "
                                >
                                    {{ item.sku }}
                                </div>

                                <div
                                    v-if="showCategory && item.category"
                                    class="mt-0.5 max-w-full truncate font-medium tracking-tight text-slate-500 uppercase"
                                    :class="
                                        gridPreset === 'compact_30'
                                            ? 'text-[7px]'
                                            : gridPreset === 'standard_24'
                                              ? 'text-[8px]'
                                              : 'text-[9px]'
                                    "
                                >
                                    {{ item.category }}
                                </div>

                                <div
                                    class="mt-0.5 flex items-center gap-0.5 font-bold tracking-widest text-black uppercase"
                                    :class="
                                        gridPreset === 'compact_30'
                                            ? 'text-[6.5px]'
                                            : gridPreset === 'standard_24'
                                              ? 'text-[7px]'
                                              : 'text-[8px]'
                                    "
                                >
                                    <AppLogoIcon
                                        monochrome
                                        class="size-[1.3em]"
                                    />
                                    PRISM
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
@media print {
    body {
        background-color: white !important;
        color: black !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .sheet-page {
        min-height: 100vh;
        max-width: 100% !important;
        padding: 0 !important;
        box-shadow: none !important;
        border: none !important;
    }

    .sheet-page + .sheet-page {
        page-break-before: always;
        break-before: page;
    }

    .label-card {
        page-break-inside: avoid;
        break-inside: avoid;
    }
}
</style>
