<script setup lang="ts">
import {
    Camera,
    ChevronLeft,
    ChevronRight,
    FileText,
    FileUp,
    Lightbulb,
    Loader2,
    ScanText,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    prepareLabelImage,
    readAssetLabel,
    releaseOcrWorker,
} from '@/lib/assetOcr';
import { isValidDocumentDate, suggestProcurementFields } from '@/lib/ocrReview';
import type { ProcurementOcrDraft } from '@/lib/ocrReview';
import type { OcrPdfSession } from '@/lib/pdfOcr';

const props = withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        fieldLabel?: string;
        submitLabel?: string;
        help?: string;
        multiline?: boolean;
        document?: boolean;
    }>(),
    {
        title: 'Scan text from label',
        description:
            'Scan text from a photo of an asset tag or serial number, check it, then search for the asset.',
        fieldLabel: 'Asset tag or serial number',
        submitLabel: 'Search assets',
        help: 'Check the text before you continue. This step does not save any changes.',
        multiline: false,
        document: false,
    },
);

const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{
    search: [value: string];
    document: [value: ProcurementOcrDraft];
    closed: [];
}>();

const draft = ref<ProcurementOcrDraft>({
    documentType: 'quotation',
    reference: '',
    documentDate: '',
    supplier: '',
    productCode: '',
});
const targetField = ref<
    'reference' | 'documentDate' | 'supplier' | 'productCode'
>('reference');
const busy = ref(false);
const status = ref('');
const error = ref('');
const extracted = ref('');
const identifier = ref('');
const suggestions = computed(() =>
    [
        ...new Set(
            extracted.value
                .split(/\r?\n/)
                .map((line) => line.trim())
                .filter(Boolean),
        ),
    ].slice(0, 10),
);

const activeStep = computed(() => {
    if (busy.value) {
        return 2;
    }

    if (
        extracted.value ||
        identifier.value ||
        (props.document &&
            (draft.value.reference ||
                draft.value.documentDate ||
                draft.value.supplier ||
                draft.value.productCode))
    ) {
        return 3;
    }

    return 1;
});

let controller: AbortController | undefined;
let pdfSession: OcrPdfSession | undefined;
const pdfPageCount = ref(0);
const pdfPage = ref(1);
const pdfPreview = ref('');

function closePdf(): void {
    const previous = pdfSession;
    pdfSession = undefined;
    pdfPageCount.value = 0;

    if (pdfPreview.value.startsWith('blob:')) {
        URL.revokeObjectURL(pdfPreview.value);
    }

    pdfPreview.value = '';
    void previous?.close().catch(() => {});
}

function cancel(): void {
    controller?.abort();
    controller = undefined;
    busy.value = false;
}

watch(open, (isOpen) => {
    cancel();
    closePdf();

    if (!isOpen) {
        releaseOcrWorker();
    }

    status.value = '';
    error.value = '';
    extracted.value = '';
    identifier.value = '';
    draft.value = {
        documentType: 'quotation',
        reference: '',
        documentDate: '',
        supplier: '',
        productCode: '',
    };
});

onBeforeUnmount(() => {
    cancel();
    closePdf();
    releaseOcrWorker();
});

watch(pdfPage, () => {
    if (!pdfSession) {
        return;
    }

    extracted.value = '';
    identifier.value = '';

    if (pdfPreview.value.startsWith('blob:')) {
        URL.revokeObjectURL(pdfPreview.value);
    }

    pdfPreview.value = '';
    draft.value = {
        documentType: draft.value.documentType,
        reference: '',
        documentDate: '',
        supplier: '',
        productCode: '',
    };
    status.value = 'Page changed. Scan this page to see its text.';
});

async function readFile(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file) {
        return;
    }

    closePdf();
    pdfPage.value = 1;
    await recognize(file);
}

async function recognize(file?: File): Promise<void> {
    cancel();
    const session = new AbortController();
    controller = session;
    busy.value = true;
    error.value = '';
    extracted.value = '';
    identifier.value = '';
    status.value = 'Preparing image…';
    draft.value = {
        documentType: draft.value.documentType,
        reference: '',
        documentDate: '',
        supplier: '',
        productCode: '',
    };
    let canvas: HTMLCanvasElement | undefined;

    try {
        if (
            file &&
            (file.type === 'application/pdf' || /\.pdf$/i.test(file.name))
        ) {
            status.value = 'Opening PDF…';
            const { openOcrPdf } = await import('@/lib/pdfOcr');
            session.signal.throwIfAborted();
            const opened = await openOcrPdf(file, session.signal);

            if (
                session.signal.aborted ||
                controller !== session ||
                !open.value
            ) {
                await opened.close();

                return;
            }

            pdfSession = opened;
            pdfPageCount.value = opened.pageCount;
        }

        if (pdfSession) {
            status.value = `Preparing PDF page ${pdfPage.value} of ${pdfPageCount.value}…`;
            canvas = await pdfSession.renderPage(pdfPage.value, session.signal);
            session.signal.throwIfAborted();
            pdfPreview.value = canvas.toDataURL('image/jpeg', 0.75);
        } else if (file) {
            canvas = await prepareLabelImage(file);
        } else {
            throw new Error('Choose an image or PDF to scan.');
        }

        session.signal.throwIfAborted();
        const text = await readAssetLabel(
            canvas,
            session.signal,
            (message) => {
                status.value = message;
            },
            props.document ? 'document' : 'label',
        );
        session.signal.throwIfAborted();

        if (controller !== session || !open.value) {
            return;
        }

        extracted.value = text;

        if (props.document) {
            draft.value = {
                documentType: draft.value.documentType,
                ...suggestProcurementFields(text),
            };
        }

        if (!extracted.value) {
            error.value =
                "We couldn't find any text. Try a closer, well-lit photo or type the text below.";
        }

        status.value = extracted.value
            ? 'Scan complete. Check the text before you continue.'
            : '';
    } catch (caught) {
        if (!session.signal.aborted) {
            error.value =
                caught instanceof Error &&
                /Choose|too large|unavailable|PDF/.test(caught.message)
                    ? caught.message
                    : "We couldn't scan this image. Check your connection and try a clear JPEG or PNG, or type the text below.";
            status.value = '';
        }
    } finally {
        if (canvas) {
            const ctx = canvas.getContext('2d');
            ctx?.clearRect(0, 0, canvas.width, canvas.height);
            canvas.width = 0;
            canvas.height = 0;
        }

        if (controller === session) {
            busy.value = false;
            controller = undefined;
        }
    }
}

function search(): void {
    if (props.document) {
        if (busy.value || !isValidDocumentDate(draft.value.documentDate)) {
            return;
        }

        emit('document', { ...draft.value });
        open.value = false;

        return;
    }

    const value = identifier.value.trim();

    if (!value || busy.value) {
        return;
    }

    emit('search', value);
    open.value = false;
}

function chooseLine(line: string): void {
    if (props.document) {
        draft.value[targetField.value] = line.slice(
            0,
            targetField.value === 'supplier' ? 120 : 64,
        );
    } else if (props.multiline) {
        identifier.value = [identifier.value, line.slice(0, 64)]
            .filter(Boolean)
            .join('\n');
    } else {
        identifier.value = line.slice(0, 120);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="grid-cols-1 p-4 sm:p-6"
            :class="document ? 'sm:max-w-2xl' : 'sm:max-w-lg'"
            @close-auto-focus="
                (event) => {
                    event.preventDefault();
                    emit('closed');
                }
            "
        >
            <DialogHeader class="min-w-0 pr-10 text-left">
                <div class="flex items-center gap-3">
                    <span class="prism-icon-box">
                        <FileText
                            v-if="document"
                            class="size-5"
                            aria-hidden="true"
                        />
                        <ScanText v-else class="size-5" aria-hidden="true" />
                    </span>
                    <DialogTitle
                        class="min-w-0 text-base leading-snug font-semibold wrap-break-word sm:text-lg"
                    >
                        {{ title }}
                    </DialogTitle>
                </div>
                <DialogDescription
                    class="text-sm leading-relaxed text-muted-foreground"
                >
                    {{ description }}
                </DialogDescription>
            </DialogHeader>

            <div class="grid min-w-0 grid-cols-1 gap-4">
                <!-- Step progress navigation -->
                <nav
                    aria-label="Text scanning steps"
                    class="flex items-center justify-between gap-1 rounded-lg border border-border bg-muted/40 px-2 py-2 text-xs sm:px-4"
                >
                    <div
                        class="flex items-center gap-1.5 font-medium whitespace-nowrap transition-colors"
                        :class="
                            activeStep === 1
                                ? 'font-semibold text-primary'
                                : 'text-muted-foreground'
                        "
                    >
                        <span
                            class="flex size-5 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums"
                            :class="
                                activeStep === 1
                                    ? 'bg-primary text-primary-foreground'
                                    : 'border border-border bg-background text-muted-foreground'
                            "
                        >
                            1
                        </span>
                        <span>Choose</span>
                    </div>
                    <span aria-hidden="true" class="text-muted-foreground"
                        >→</span
                    >
                    <div
                        class="flex items-center gap-1.5 font-medium whitespace-nowrap transition-colors"
                        :class="
                            activeStep === 2
                                ? 'font-semibold text-primary'
                                : 'text-muted-foreground'
                        "
                    >
                        <span
                            class="flex size-5 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums"
                            :class="
                                activeStep === 2
                                    ? 'bg-primary text-primary-foreground'
                                    : 'border border-border bg-background text-muted-foreground'
                            "
                        >
                            2
                        </span>
                        <span>Scan</span>
                    </div>
                    <span aria-hidden="true" class="text-muted-foreground"
                        >→</span
                    >
                    <div
                        class="flex items-center gap-1.5 font-medium whitespace-nowrap transition-colors"
                        :class="
                            activeStep === 3
                                ? 'font-semibold text-primary'
                                : 'text-muted-foreground'
                        "
                    >
                        <span
                            class="flex size-5 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums"
                            :class="
                                activeStep === 3
                                    ? 'bg-primary text-primary-foreground'
                                    : 'border border-border bg-background text-muted-foreground'
                            "
                        >
                            3
                        </span>
                        <span>Review</span>
                    </div>
                </nav>

                <!-- Scanning tips -->
                <div
                    class="flex items-start gap-2.5 rounded-lg border border-status-warning/25 bg-status-warning/10 p-3 text-xs text-muted-foreground"
                >
                    <Lightbulb
                        class="mt-0.5 size-4 shrink-0 text-status-warning"
                        aria-hidden="true"
                    />
                    <div class="min-w-0 space-y-0.5 leading-relaxed">
                        <span class="font-medium text-foreground">
                            Tips for a clear scan
                        </span>
                        <p>
                            Use even lighting without glare, keep the text
                            straight, and crop close to the label.
                        </p>
                    </div>
                </div>

                <p class="text-xs leading-relaxed text-muted-foreground">
                    Your files stay on this device and are not uploaded or
                    saved. The scanner can mix up O and 0 or I and 1, so check
                    the text against the original. Nothing is submitted
                    automatically.
                </p>

                <!-- File and camera inputs -->
                <div
                    class="grid min-w-0 grid-cols-1 gap-3 rounded-xl border border-border bg-card p-3 sm:p-4"
                >
                    <div class="grid min-w-0 content-start gap-1.5">
                        <label
                            for="asset-label-photo"
                            class="flex items-center gap-1.5 text-sm font-medium"
                        >
                            <FileUp
                                class="size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            {{
                                document
                                    ? 'Choose a document image or PDF'
                                    : 'Choose a label photo or PDF'
                            }}
                        </label>
                        <input
                            id="asset-label-photo"
                            type="file"
                            accept="image/jpeg,image/png,image/webp,application/pdf,.pdf"
                            :disabled="busy"
                            class="prism-field min-h-11 text-sm file:mr-2 file:rounded-md file:border-0 file:bg-muted file:px-3 file:py-1 file:text-xs file:font-semibold file:text-foreground"
                            @change="readFile"
                        />
                    </div>
                    <div class="grid min-w-0 content-start gap-1.5">
                        <label
                            for="asset-label-camera"
                            class="flex items-center gap-1.5 text-sm font-medium"
                        >
                            <Camera
                                class="size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            Or take a photo with your camera
                        </label>
                        <input
                            id="asset-label-camera"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            capture="environment"
                            :disabled="busy"
                            class="prism-field min-h-11 text-sm file:mr-2 file:rounded-md file:border-0 file:bg-muted file:px-3 file:py-1 file:text-xs file:font-semibold file:text-foreground"
                            @change="readFile"
                        />
                    </div>
                    <p class="text-xs leading-relaxed text-muted-foreground">
                        Use a JPEG, PNG, WebP, or PDF without a password, up to
                        8 MB. PDFs can have up to 20 pages, and you scan one
                        page at a time. Comments, fillable forms, and
                        attachments in a PDF are skipped. If you can't use the
                        camera, choose a file or type the text below.
                    </p>
                </div>

                <!-- PDF page navigation and preview -->
                <div
                    v-if="pdfPageCount"
                    class="grid min-w-0 grid-cols-1 gap-3 rounded-xl border border-border bg-card p-3 sm:p-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1"
                    >
                        <label for="ocr-pdf-page" class="text-sm font-semibold">
                            PDF page (1–{{ pdfPageCount }})
                        </label>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            Page {{ pdfPage }} of {{ pdfPageCount }}
                        </span>
                    </div>
                    <div class="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            class="size-11 shrink-0"
                            :disabled="busy || pdfPage <= 1"
                            aria-label="Previous PDF page"
                            @click="pdfPage = Math.max(1, pdfPage - 1)"
                        >
                            <ChevronLeft class="size-4" aria-hidden="true" />
                        </Button>
                        <input
                            id="ocr-pdf-page"
                            v-model.number="pdfPage"
                            type="number"
                            min="1"
                            :max="pdfPageCount"
                            step="1"
                            :disabled="busy"
                            class="prism-field min-h-11 flex-1 text-center font-medium tabular-nums"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            class="size-11 shrink-0"
                            :disabled="busy || pdfPage >= pdfPageCount"
                            aria-label="Next PDF page"
                            @click="
                                pdfPage = Math.min(pdfPageCount, pdfPage + 1)
                            "
                        >
                            <ChevronRight class="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        class="h-auto min-h-11 w-full whitespace-normal"
                        :disabled="busy"
                        @click="recognize()"
                    >
                        Scan this page
                    </Button>
                    <div
                        v-if="pdfPreview"
                        class="relative overflow-hidden rounded-lg border border-border bg-muted/30"
                    >
                        <img
                            :src="pdfPreview"
                            :alt="`Preview of PDF page ${pdfPage}`"
                            class="max-h-48 w-full object-contain sm:max-h-64"
                        />
                    </div>
                    <p class="text-xs leading-relaxed text-muted-foreground">
                        Changing the page clears the current results. Compare
                        this preview with your PDF. The scanner does not check
                        signatures or whether a document is genuine.
                    </p>
                </div>

                <!-- Processing state -->
                <div
                    v-if="busy"
                    class="flex flex-col items-center justify-center gap-2.5 rounded-xl border border-primary/20 bg-primary/5 p-4 text-center"
                >
                    <div
                        class="flex items-center gap-2 text-sm font-semibold text-primary"
                    >
                        <Loader2
                            class="size-4 shrink-0 animate-spin"
                            aria-hidden="true"
                        />
                        <span>Scanning text…</span>
                    </div>
                    <div
                        class="h-1.5 w-full max-w-xs overflow-hidden rounded-full bg-primary/20"
                    >
                        <div
                            class="h-full w-2/3 animate-pulse rounded-full bg-primary"
                        />
                    </div>
                </div>

                <p
                    role="status"
                    aria-live="polite"
                    class="text-sm wrap-break-word text-muted-foreground"
                >
                    {{ status }}
                </p>
                <p
                    v-if="error"
                    role="alert"
                    class="rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm font-medium text-destructive"
                >
                    {{ error }}
                </p>

                <!-- Scanned text and suggestions -->
                <div
                    v-if="extracted"
                    class="grid min-w-0 grid-cols-1 gap-3 rounded-xl border border-border bg-card p-3 sm:p-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <p class="text-sm font-semibold">Scanned text</p>
                        <span
                            v-if="suggestions.length"
                            class="prism-pill border-border bg-muted text-muted-foreground"
                        >
                            {{ suggestions.length }}
                            {{ suggestions.length === 1 ? 'line' : 'lines' }}
                        </span>
                    </div>
                    <pre
                        class="max-h-32 min-w-0 overflow-auto rounded-lg border border-border bg-muted/50 p-3 font-mono text-xs wrap-break-word whitespace-pre-wrap text-foreground select-all"
                        >{{ extracted }}</pre
                    >
                    <div v-if="suggestions.length" class="space-y-2">
                        <p class="text-xs font-medium text-muted-foreground">
                            Select a line to use it. You can edit it below.
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-for="line in suggestions"
                                :key="line"
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-auto max-w-full py-1.5 text-left font-mono text-xs break-all whitespace-normal hover:border-primary/50 hover:bg-primary/10 hover:text-primary"
                                @click="chooseLine(line)"
                            >
                                {{ line }}
                            </Button>
                        </div>
                    </div>
                </div>

                <!-- Form Inputs -->
                <form
                    class="grid min-w-0 grid-cols-1 gap-4"
                    :class="{ 'sm:grid-cols-2': document }"
                    @submit.prevent="search"
                >
                    <template v-if="document">
                        <div class="grid min-w-0 content-start gap-1.5">
                            <label
                                for="ocr-document-type"
                                class="text-sm font-medium"
                            >
                                Document type
                            </label>
                            <select
                                id="ocr-document-type"
                                v-model="draft.documentType"
                                class="prism-field min-h-11"
                            >
                                <option value="quotation">
                                    Supplier quotation
                                </option>
                                <option value="delivery_receipt">
                                    Delivery receipt
                                </option>
                                <option value="invoice">Invoice</option>
                            </select>
                        </div>
                        <div class="grid min-w-0 content-start gap-1.5">
                            <label
                                for="ocr-target-field"
                                class="text-sm font-medium"
                            >
                                Fill this field with a selected line
                            </label>
                            <select
                                id="ocr-target-field"
                                v-model="targetField"
                                class="prism-field min-h-11"
                            >
                                <option value="reference">
                                    Document number
                                </option>
                                <option value="documentDate">
                                    Document date
                                </option>
                                <option value="supplier">Supplier name</option>
                                <option value="productCode">
                                    Product code
                                </option>
                            </select>
                        </div>
                        <div class="grid min-w-0 content-start gap-1.5">
                            <label
                                for="ocr-reference"
                                class="text-sm font-medium"
                            >
                                Document number
                            </label>
                            <Input
                                id="ocr-reference"
                                v-model="draft.reference"
                                :maxlength="64"
                                class="min-h-11 rounded-lg font-mono"
                            />
                        </div>
                        <div class="grid min-w-0 content-start gap-1.5">
                            <label
                                for="ocr-document-date"
                                class="text-sm font-medium"
                            >
                                Document date (YYYY-MM-DD)
                            </label>
                            <Input
                                id="ocr-document-date"
                                v-model="draft.documentDate"
                                :maxlength="10"
                                class="min-h-11 rounded-lg font-mono"
                                :aria-invalid="
                                    !isValidDocumentDate(draft.documentDate)
                                "
                            />
                            <p
                                v-if="!isValidDocumentDate(draft.documentDate)"
                                role="alert"
                                class="text-sm text-destructive"
                            >
                                Enter a valid date in YYYY-MM-DD format, or
                                leave this blank.
                            </p>
                        </div>
                        <div class="grid min-w-0 content-start gap-1.5">
                            <label
                                for="ocr-supplier"
                                class="text-sm font-medium"
                            >
                                Supplier name
                            </label>
                            <Input
                                id="ocr-supplier"
                                v-model="draft.supplier"
                                :maxlength="120"
                                class="min-h-11 rounded-lg"
                            />
                        </div>
                        <div class="grid min-w-0 content-start gap-1.5">
                            <label
                                for="ocr-product-code"
                                class="text-sm font-medium"
                            >
                                Product code
                            </label>
                            <Input
                                id="ocr-product-code"
                                v-model="draft.productCode"
                                :maxlength="64"
                                class="min-h-11 rounded-lg font-mono"
                            />
                        </div>
                        <p
                            class="text-xs leading-relaxed text-muted-foreground sm:col-span-2"
                        >
                            The document date is not used as the delivery date.
                            If a supplier or product doesn't match, you can
                            choose one yourself. Quantities, prices, units,
                            taxes, and totals are not scanned, so enter them
                            from the original document.
                        </p>
                    </template>
                    <template v-else>
                        <div class="grid min-w-0 content-start gap-1.5">
                            <label
                                for="ocr-identifier"
                                class="text-sm font-medium"
                            >
                                {{ fieldLabel }}
                            </label>
                            <textarea
                                v-if="multiline"
                                id="ocr-identifier"
                                v-model="identifier"
                                rows="4"
                                maxlength="4000"
                                class="prism-field min-h-11 p-3 font-mono"
                            />
                            <Input
                                v-else
                                id="ocr-identifier"
                                v-model="identifier"
                                :maxlength="120"
                                autocomplete="off"
                                class="min-h-11 rounded-lg font-mono"
                            />
                            <p
                                class="text-xs leading-relaxed text-muted-foreground"
                            >
                                {{ help }}
                            </p>
                        </div>
                    </template>
                    <Button
                        type="submit"
                        :disabled="
                            busy ||
                            (document
                                ? !isValidDocumentDate(draft.documentDate) ||
                                  !Object.values(draft)
                                      .slice(1)
                                      .some((value) => value.trim())
                                : !identifier.trim())
                        "
                        class="h-auto min-h-11 w-full whitespace-normal sm:col-span-full"
                    >
                        {{ submitLabel }}
                    </Button>
                </form>
                <Button
                    type="button"
                    variant="outline"
                    class="-mt-2 h-auto min-h-11 w-full whitespace-normal"
                    @click="open = false"
                >
                    {{ busy ? 'Cancel scan' : 'Close scanner' }}
                </Button>
            </div>
        </DialogContent>
    </Dialog>
</template>
