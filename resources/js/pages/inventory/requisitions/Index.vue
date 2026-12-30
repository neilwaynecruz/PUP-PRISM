<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ClipboardList,
    Minus,
    MoreHorizontal,
    Package,
    Plus,
    Search,
    Trash2,
} from 'lucide-vue-next';
import {
    computed,
    defineAsyncComponent,
    nextTick,
    onBeforeUnmount,
    ref,
    watch,
} from 'vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ProductSelectDialog from '@/components/inventory/ProductSelectDialog.vue';
import type { ProductLookupItem } from '@/components/inventory/ProductSelectDialog.vue';
import RequisitionBulkActionDialog from '@/components/inventory/requisitions/RequisitionBulkActionDialog.vue';
import RequisitionDeleteDialog from '@/components/inventory/requisitions/RequisitionDeleteDialog.vue';
import ToastUndo from '@/components/ToastUndo.vue';
import { Badge } from '@/components/ui/badge';

const QrScannerDialog = defineAsyncComponent(
    () => import('@/components/inventory/QrScannerDialog.vue'),
);
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useBulkSelection } from '@/composables/useBulkSelection';
import { getGlobalUndoManager } from '@/composables/useUndoManager';
import { shouldApplyDebouncedVisit } from '@/lib/inertiaNavigation';
import { statusLabel } from '@/lib/statusLabels';
import { lookup as productLookupRoute } from '@/routes/inventory/products';
import {
    destroy as requisitionTemplatesDestroy,
    duplicate as requisitionTemplatesDuplicate,
    store as requisitionTemplatesStore,
    update as requisitionTemplatesUpdate,
} from '@/routes/inventory/requisition-templates';
import {
    bulkApprove as requisitionsBulkApprove,
    bulkIssue as requisitionsBulkIssue,
    destroy as requisitionsDestroy,
    index as requisitionsIndex,
    show as requisitionsShow,
    store as requisitionsStore,
    trash as requisitionsTrash,
} from '@/routes/inventory/requisitions';

type ReqRow = {
    id: number;
    status: string;
    created_at: string | null;
    requester: { id: number; name: string | null; email: string | null };
    requester_position: { title: string; department: string | null } | null;
    can_delete: boolean;
    lines: Array<{
        id: number;
        sku: string | null;
        name: string | null;
        qty_requested: number;
        qty_issued: number;
    }>;
    totals: {
        line_count: number;
        qty_requested: number;
        qty_issued: number;
    } | null;
};

type TemplateLine = {
    sku: string;
    name: string | null;
    qty_requested: number;
    availability: {
        available: boolean;
        message: string | null;
    };
};

type TemplateSummary = {
    id: number;
    name: string;
    notes: string | null;
    updated_at: string | null;
    line_count: number;
    lines: TemplateLine[];
};

type PaginationLink = { url: string | null; label: string; active: boolean };
type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    total: number;
    from: number | null;
    to: number | null;
};

type DraftLine = {
    key: string;
    sku: string;
    qty_requested: string;
    name: string | null;
    category?: string | null;
    variant?: string | null;
    unit?: string | null;
    type?: string | null;
    on_hand_qty?: number | null;
    availabilityMessage: string | null;
    searchQuery?: string;
    suggestions?: ProductLookupItem[];
    showSuggestions?: boolean;
    isSearching?: boolean;
};

const props = defineProps<{
    filters: {
        search: string;
        status: string | null;
        date_from: string | null;
        date_to: string | null;
        requester_id: number | null;
    };
    statusOptions: Array<{ value: string; label: string }>;
    requisitions: Paginated<ReqRow>;
    statusCounts: Record<string, number>;
    templates: TemplateSummary[];
    exportUrls: { csv: string; pdf: string };
    can: { bulkApprove: boolean; bulkIssue: boolean; manageTemplates: boolean };
}>();

defineOptions({
    name: 'RequisitionIndexPage',
    layout: {
        breadcrumbs: [{ title: 'Requests', href: requisitionsIndex() }],
    },
});

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? 'all');
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');

const listQuery = computed(() => ({
    search: search.value || undefined,
    status: status.value === 'all' ? undefined : status.value,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
}));

const hasActiveFilters = computed(() =>
    Boolean(
        props.filters.search ||
        props.filters.status ||
        props.filters.date_from ||
        props.filters.date_to,
    ),
);

function clearFilters(): void {
    search.value = '';
    status.value = 'all';
    dateFrom.value = '';
    dateTo.value = '';
}

let listFilterTimer: number | undefined;
let isComponentActive = true;

watch([search, status, dateFrom, dateTo], () => {
    window.clearTimeout(listFilterTimer);
    listFilterTimer = window.setTimeout(() => {
        if (
            !isComponentActive ||
            !shouldApplyDebouncedVisit('/inventory/requisitions')
        ) {
            return;
        }

        router.get(requisitionsIndex().url, listQuery.value, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, 250);
});

onBeforeUnmount(() => {
    isComponentActive = false;
    window.clearTimeout(listFilterTimer);
    Object.values(lineSearchTimers).forEach((timer) => clearTimeout(timer));
    Object.values(lineSearchControllers).forEach((controller) =>
        controller.abort(),
    );
});

let nextDraftKey = 0;

function makeDraftLine(line?: Partial<TemplateLine>): DraftLine {
    nextDraftKey += 1;

    return {
        key: `draft-line-${nextDraftKey}`,
        sku: line?.sku ?? '',
        qty_requested: line?.qty_requested ? String(line.qty_requested) : '1',
        name: line?.name ?? null,
        category: null,
        type: null,
        on_hand_qty: null,
        availabilityMessage: line?.availability?.message ?? null,
        searchQuery: line?.sku ?? '',
        suggestions: [],
        showSuggestions: false,
        isSearching: false,
    };
}

const catalogDialogOpen = ref(false);
const targetLineIndex = ref<number | null>(null);
const lineSearchTimers: Record<string, ReturnType<typeof setTimeout>> = {};
const lineSearchControllers: Record<string, AbortController> = {};

function updateLineAvailabilityWarning(line: DraftLine): void {
    const qty = parseInt(line.qty_requested, 10) || 0;

    if (line.on_hand_qty !== null && line.on_hand_qty !== undefined) {
        if (line.on_hand_qty <= 0) {
            line.availabilityMessage =
                'This item is out of stock. It will be released once more stock arrives.';
        } else if (qty > line.on_hand_qty) {
            line.availabilityMessage = `You asked for ${qty}, but only ${line.on_hand_qty} are in stock.`;
        } else {
            line.availabilityMessage = null;
        }
    }
}

function applyProductToLine(
    line: DraftLine,
    product: ProductLookupItem,
    index: number,
    quantity?: number,
): void {
    // Prevent accidental duplicate line items by consolidating into existing line if present
    const existingIndex = requisitionForm.lines.findIndex(
        (l, i) =>
            i !== index &&
            l.sku.trim().toLowerCase() === product.sku.trim().toLowerCase(),
    );

    if (existingIndex !== -1) {
        const existing = requisitionForm.lines[existingIndex];
        const addQty = quantity ?? (parseInt(line.qty_requested, 10) || 1);
        const currentQty = parseInt(existing.qty_requested, 10) || 0;
        existing.qty_requested = String(currentQty + addQty);
        existing.name = product.name;
        existing.category = product.category;
        existing.variant = product.variant;
        existing.unit = product.unit;
        existing.on_hand_qty = product.on_hand_qty;
        updateLineAvailabilityWarning(existing);

        if (requisitionForm.lines.length > 1) {
            requisitionForm.lines.splice(index, 1);
        } else {
            line.sku = '';
            line.name = null;
            line.searchQuery = '';
            line.suggestions = [];
            line.showSuggestions = false;
            line.availabilityMessage = null;
        }

        return;
    }

    line.sku = product.sku;
    line.name = product.name;
    line.category = product.category;
    line.variant = product.variant;
    line.unit = product.unit;
    line.type = product.type;
    line.on_hand_qty = product.on_hand_qty;
    line.searchQuery = product.sku;
    line.showSuggestions = false;
    line.suggestions = [];

    if (quantity !== undefined) {
        line.qty_requested = String(quantity);
    }

    updateLineAvailabilityWarning(line);
}

function onProductSelectedFromCatalog(
    product: ProductLookupItem,
    qty: number,
): void {
    if (
        targetLineIndex.value !== null &&
        requisitionForm.lines[targetLineIndex.value]
    ) {
        applyProductToLine(
            requisitionForm.lines[targetLineIndex.value],
            product,
            targetLineIndex.value,
            qty,
        );
        targetLineIndex.value = null;
        catalogDialogOpen.value = false;

        return;
    }

    const existingIndex = requisitionForm.lines.findIndex(
        (l) => l.sku.trim().toLowerCase() === product.sku.trim().toLowerCase(),
    );

    if (existingIndex !== -1) {
        const existing = requisitionForm.lines[existingIndex];
        const currentQty = parseInt(existing.qty_requested, 10) || 0;
        existing.qty_requested = String(currentQty + qty);
        existing.name = product.name;
        existing.category = product.category;
        existing.variant = product.variant;
        existing.unit = product.unit;
        existing.on_hand_qty = product.on_hand_qty;
        updateLineAvailabilityWarning(existing);

        return;
    }

    const emptyLineIndex = requisitionForm.lines.findIndex(
        (l) => !l.sku.trim(),
    );

    if (emptyLineIndex !== -1) {
        applyProductToLine(
            requisitionForm.lines[emptyLineIndex],
            product,
            emptyLineIndex,
            qty,
        );
    } else {
        const newLine = makeDraftLine();
        requisitionForm.lines.push(newLine);
        applyProductToLine(
            newLine,
            product,
            requisitionForm.lines.length - 1,
            qty,
        );
    }
}

async function onSkuScanned(
    line: DraftLine,
    scannedSku: string,
    index: number,
): Promise<void> {
    line.sku = scannedSku;
    line.searchQuery = scannedSku;
    clearLineAvailability(line);

    try {
        const url = `${productLookupRoute.url()}?sku=${encodeURIComponent(scannedSku)}&type=consumable`;
        const res = await fetch(url, {
            headers: { Accept: 'application/json' },
        });

        if (res.ok) {
            const data = await res.json();

            if (data.products && data.products.length > 0) {
                applyProductToLine(line, data.products[0], index);

                return;
            }
        }
    } catch {
        line.availabilityMessage =
            "We couldn't check the scanned product code. Please try again.";

        return;
    }

    line.availabilityMessage =
        "We couldn't find an active supply with that product code. Try searching by product name.";
}

function onLineSearchInput(line: DraftLine): void {
    clearLineAvailability(line);
    const query = (line.searchQuery ?? '').trim();
    line.sku = query;

    if (!query || query.length < 2) {
        line.suggestions = [];
        line.showSuggestions = false;

        return;
    }

    clearTimeout(lineSearchTimers[line.key]);
    lineSearchTimers[line.key] = setTimeout(async () => {
        lineSearchControllers[line.key]?.abort();
        const requestController = new AbortController();
        lineSearchControllers[line.key] = requestController;
        line.isSearching = true;

        try {
            const url = `${productLookupRoute.url()}?query=${encodeURIComponent(query)}&type=consumable&limit=8`;
            const res = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: requestController.signal,
            });

            if (res.ok) {
                const data = await res.json();
                line.suggestions = data.products ?? [];
                line.showSuggestions = (line.suggestions?.length ?? 0) > 0;
                line.availabilityMessage = line.showSuggestions
                    ? null
                    : 'No matching supplies. Try a different name or product code.';
            } else {
                line.availabilityMessage =
                    "We couldn't search products. Please try again.";
            }
        } catch (error) {
            if (error instanceof DOMException && error.name === 'AbortError') {
                return;
            }

            line.suggestions = [];
            line.showSuggestions = false;
            line.availabilityMessage =
                "We couldn't search products. Please check your connection and try again.";
        } finally {
            if (lineSearchControllers[line.key] === requestController) {
                line.isSearching = false;
            }
        }
    }, 250);
}

function selectSuggestion(
    line: DraftLine,
    item: ProductLookupItem,
    index: number,
): void {
    applyProductToLine(line, item, index);
}

function hideSuggestionsWithDelay(line: DraftLine): void {
    setTimeout(() => {
        line.showSuggestions = false;
    }, 200);
}

function buildPayloadLines(
    lines: DraftLine[],
): Array<{ sku: string; qty_requested: number }> {
    return lines
        .filter(
            (line) =>
                String(line.sku ?? '').trim() !== '' ||
                String(line.qty_requested ?? '').trim() !== '',
        )
        .map((line) => ({
            sku: String(line.sku ?? '').trim(),
            qty_requested:
                Number.parseInt(String(line.qty_requested ?? '0'), 10) || 0,
        }));
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    const d = new Date(iso);

    return d.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

function firstTemplateNameSuggestion(): string {
    const firstLine = requisitionForm.lines[0];

    return firstLine?.name ?? firstLine?.sku ?? '';
}

function currentLineError(
    index: number,
    field: 'sku' | 'qty_requested',
): string | undefined {
    const key = `lines.${index}.${field}` as const;

    return requisitionForm.errors[key] || saveTemplateForm.errors[key];
}

function editorLineError(
    index: number,
    field: 'sku' | 'qty_requested',
): string | undefined {
    return templateEditorForm.errors[`lines.${index}.${field}` as const];
}

function clearLineAvailability(line: DraftLine): void {
    line.availabilityMessage = null;
}

const requisitionForm = useForm<{
    submission_token: string;
    notes: string;
    lines: DraftLine[];
}>({
    submission_token: crypto.randomUUID(),
    notes: '',
    lines: [makeDraftLine()],
});

const saveTemplateForm = useForm<{
    name: string;
    notes: string;
    lines: DraftLine[];
}>({
    name: '',
    notes: '',
    lines: [],
});

const templateEditorForm = useForm<{
    name: string;
    notes: string;
    lines: DraftLine[];
}>({
    name: '',
    notes: '',
    lines: [makeDraftLine()],
});

const saveTemplateDialogOpen = ref(false);
const templateEditorDialogOpen = ref(false);
const templateDeleteDialogOpen = ref(false);
const editingTemplateId = ref<number | null>(null);
const templatePendingDeletion = ref<TemplateSummary | null>(null);
const selectedRequisition = ref<ReqRow | null>(null);
const deleteDialogOpen = ref(false);
const deleteReason = ref('');
const deleteReasonCustom = ref('');

const deletionReasons = [
    { value: 'No longer needed', label: 'No longer needed' },
    { value: 'Request cancelled', label: 'Request cancelled' },
    { value: 'Data entry error', label: 'Data entry error' },
    { value: 'Duplicate request', label: 'Duplicate request' },
    { value: 'Other', label: 'Other' },
];

const isOtherReason = computed(() => deleteReason.value === 'Other');
const canConfirmDelete = computed(() => {
    if (!deleteReason.value) {
        return false;
    }

    if (deleteReason.value === 'Other' && !deleteReasonCustom.value.trim()) {
        return false;
    }

    return true;
});

const hasIncompleteLines = computed(() =>
    requisitionForm.lines.some(
        (line) =>
            String(line.sku ?? '').trim() === '' ||
            String(line.qty_requested ?? '').trim() === '' ||
            Number.parseInt(String(line.qty_requested ?? '0'), 10) < 1,
    ),
);

const canSubmitRequisition = computed(
    () => requisitionForm.lines.length > 0 && !hasIncompleteLines.value,
);

const canSaveTemplate = computed(
    () =>
        props.can.manageTemplates &&
        requisitionForm.lines.length > 0 &&
        !hasIncompleteLines.value,
);

function addRequestLine(): void {
    requisitionForm.lines.push(makeDraftLine());
}

function removeRequestLine(index: number): void {
    if (requisitionForm.lines.length === 1) {
        requisitionForm.lines = [makeDraftLine()];
        requisitionForm.clearErrors();

        return;
    }

    requisitionForm.lines.splice(index, 1);
}

function openSaveTemplateDialog(): void {
    saveTemplateForm.reset();
    saveTemplateForm.clearErrors();
    saveTemplateForm.name = firstTemplateNameSuggestion();
    saveTemplateDialogOpen.value = true;
}

function saveCurrentTemplate(): void {
    saveTemplateForm.clearErrors();

    saveTemplateForm
        .transform(() => ({
            name: saveTemplateForm.name,
            notes: requisitionForm.notes || '',
            lines: buildPayloadLines(requisitionForm.lines),
        }))
        .post(requisitionTemplatesStore().url, {
            preserveScroll: true,
            onSuccess: () => {
                saveTemplateDialogOpen.value = false;
                saveTemplateForm.reset();
            },
        });
}

function applyTemplate(template: TemplateSummary): void {
    requisitionForm.clearErrors();
    saveTemplateForm.clearErrors();
    requisitionForm.notes = template.notes ?? '';
    requisitionForm.lines = template.lines.map((line) => makeDraftLine(line));

    window.setTimeout(() => {
        document
            .querySelector('[data-shortcut="new"]')
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, 0);
}

function openTemplateEditor(template: TemplateSummary): void {
    editingTemplateId.value = template.id;
    templateEditorForm.clearErrors();
    templateEditorForm.name = template.name;
    templateEditorForm.notes = template.notes ?? '';
    templateEditorForm.lines = template.lines.map((line) =>
        makeDraftLine(line),
    );
    templateEditorDialogOpen.value = true;
}

function addTemplateEditorLine(): void {
    templateEditorForm.lines.push(makeDraftLine());
}

function removeTemplateEditorLine(index: number): void {
    if (templateEditorForm.lines.length === 1) {
        templateEditorForm.lines = [makeDraftLine()];

        return;
    }

    templateEditorForm.lines.splice(index, 1);
}

function updateTemplate(): void {
    if (!editingTemplateId.value) {
        return;
    }

    templateEditorForm
        .transform((data) => ({
            name: data.name,
            notes: data.notes || '',
            lines: buildPayloadLines(data.lines),
        }))
        .put(requisitionTemplatesUpdate(editingTemplateId.value).url, {
            preserveScroll: true,
            onSuccess: () => {
                templateEditorDialogOpen.value = false;
                editingTemplateId.value = null;
                templateEditorForm.reset();
            },
        });
}

function duplicateTemplate(template: TemplateSummary): void {
    router.post(
        requisitionTemplatesDuplicate(template.id).url,
        {},
        {
            preserveScroll: true,
        },
    );
}

function openTemplateDeleteDialog(template: TemplateSummary): void {
    templatePendingDeletion.value = template;
    templateDeleteDialogOpen.value = true;
}

function confirmTemplateDelete(): void {
    if (!templatePendingDeletion.value) {
        return;
    }

    router.delete(
        requisitionTemplatesDestroy(templatePendingDeletion.value.id).url,
        {
            preserveScroll: true,
            onSuccess: () => {
                templateDeleteDialogOpen.value = false;
                templatePendingDeletion.value = null;
            },
        },
    );
}

function submitRequisition(): void {
    requisitionForm
        .transform((data) => ({
            submission_token: data.submission_token,
            notes: data.notes || '',
            lines: buildPayloadLines(data.lines),
        }))
        .post(requisitionsStore().url, {
            preserveScroll: true,
            onSuccess: () => {
                requisitionForm.reset();
                requisitionForm.submission_token = crypto.randomUUID();
                requisitionForm.lines = [makeDraftLine()];
            },
        });
}

function getDeletionReason(): string {
    if (deleteReason.value === 'Other') {
        return deleteReasonCustom.value.trim();
    }

    return deleteReason.value;
}

function openDeleteDialog(requisition: ReqRow): void {
    selectedRequisition.value = requisition;
    deleteReason.value = '';
    deleteReasonCustom.value = '';
    deleteDialogOpen.value = true;
}

const undoManager = getGlobalUndoManager();

function confirmDelete(): void {
    if (!selectedRequisition.value || !canConfirmDelete.value) {
        return;
    }

    const deletedId = selectedRequisition.value.id;
    const deletionReason = getDeletionReason();

    router.delete(requisitionsDestroy(deletedId).url, {
        data: { deletion_reason: deletionReason },
        onSuccess: () => {
            deleteDialogOpen.value = false;
            selectedRequisition.value = null;
            deleteReason.value = '';
            deleteReasonCustom.value = '';
            undoManager.registerDelete('requisition', deletedId, {
                label: `Request #${deletedId}`,
                deletionReason,
            });
        },
    });
}

// ── Composer conveniences ──
const filledLines = computed(() =>
    requisitionForm.lines.filter(
        (line) => String(line.sku ?? '').trim() !== '',
    ),
);

const composerTotals = computed(() => ({
    items: filledLines.value.length,
    units: filledLines.value.reduce(
        (sum, line) => sum + (Number.parseInt(line.qty_requested, 10) || 0),
        0,
    ),
    shortages: filledLines.value.filter(
        (line) =>
            line.on_hand_qty !== null &&
            line.on_hand_qty !== undefined &&
            (Number.parseInt(line.qty_requested, 10) || 0) > line.on_hand_qty,
    ).length,
}));

function stepQuantity(line: DraftLine, delta: number): void {
    const next = Math.max(
        1,
        Math.min(
            1000000,
            (Number.parseInt(line.qty_requested, 10) || 0) + delta,
        ),
    );
    line.qty_requested = String(next);
    updateLineAvailabilityWarning(line);
}

function targetLineForNewProduct(): number {
    const emptyIndex = requisitionForm.lines.findIndex(
        (line) => !String(line.sku ?? '').trim(),
    );

    if (emptyIndex !== -1) {
        return emptyIndex;
    }

    requisitionForm.lines.push(makeDraftLine());

    return requisitionForm.lines.length - 1;
}

function onToolbarScan(sku: string): void {
    const index = targetLineForNewProduct();

    void onSkuScanned(requisitionForm.lines[index], sku, index);
}

function openCatalog(): void {
    targetLineIndex.value = null;
    catalogDialogOpen.value = true;
}

function clearComposer(): void {
    requisitionForm.lines = [makeDraftLine()];
    requisitionForm.notes = '';
    requisitionForm.clearErrors();
}

// ── List presentation ──
const statusTabs = computed(() => {
    const counts = props.statusCounts ?? {};
    const total = Object.values(counts).reduce((sum, count) => sum + count, 0);

    return [
        { value: 'all', label: 'All statuses', count: total },
        ...props.statusOptions
            .filter(
                (option) =>
                    option.value !== 'Draft' || (counts[option.value] ?? 0) > 0,
            )
            .map((option) => ({
                value: option.value,
                label: statusLabel(option.label),
                count: counts[option.value] ?? 0,
            })),
    ];
});

function focusStatusTab(index: number): void {
    const tabs = statusTabs.value;
    const bounded = ((index % tabs.length) + tabs.length) % tabs.length;
    const targetTab = tabs[bounded];

    if (!targetTab) {
        return;
    }

    status.value = targetTab.value;
    void nextTick(() => {
        statusTabRefs.value[bounded]?.focus();
    });
}

const statusTabRefs = ref<Array<HTMLButtonElement | null>>([]);

function onStatusTabKeydown(event: KeyboardEvent, index: number): void {
    if (event.key === 'ArrowRight') {
        event.preventDefault();
        focusStatusTab(index + 1);
    } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        focusStatusTab(index - 1);
    } else if (event.key === 'Home') {
        event.preventDefault();
        focusStatusTab(0);
    } else if (event.key === 'End') {
        event.preventDefault();
        focusStatusTab(statusTabs.value.length - 1);
    }
}

function statusBadgeClass(value: string): string {
    switch (value) {
        case 'Submitted':
            return 'border-status-warning/25 bg-status-warning/10 text-status-warning';
        case 'Approved':
            return 'border-status-info/25 bg-status-info/10 text-status-info';
        case 'PartiallyIssued':
            return 'border-primary/25 bg-primary/10 text-primary';
        case 'Backordered':
            return 'border-status-warning/25 bg-status-warning/10 text-status-warning';
        case 'Issued':
        case 'Closed':
            return 'border-status-success/25 bg-status-success/10 text-status-success';
        case 'Rejected':
            return 'border-status-danger/25 bg-status-danger/10 text-status-danger';
        default:
            return 'border-border bg-muted/60 text-muted-foreground';
    }
}

function itemsSummary(row: ReqRow): string {
    if (!row.lines?.length) {
        return 'No items';
    }

    const names = row.lines
        .slice(0, 2)
        .map(
            (line) =>
                `${line.name ?? line.sku ?? 'Item'} ×${line.qty_requested}`,
        );
    const remaining = row.lines.length - names.length;

    return remaining > 0
        ? `${names.join(', ')} +${remaining} more`
        : names.join(', ');
}

function issuedPercent(row: ReqRow): number {
    if (!row.totals || row.totals.qty_requested === 0) {
        return 0;
    }

    return Math.min(
        100,
        Math.round((row.totals.qty_issued / row.totals.qty_requested) * 100),
    );
}

const page = usePage();
const currentUserId = computed<number | null>(() => {
    const auth = page.props.auth as { user?: { id: number } } | undefined;

    return auth?.user?.id ?? null;
});

function canApproveRow(r: ReqRow): boolean {
    if (!props.can.bulkApprove) {
        return false;
    }

    if (r.status !== 'Submitted') {
        return false;
    }

    if (
        currentUserId.value !== null &&
        r.requester.id === currentUserId.value
    ) {
        return false;
    }

    return true;
}

function canIssueRow(r: ReqRow): boolean {
    if (!props.can.bulkIssue) {
        return false;
    }

    return ['Approved', 'PartiallyIssued', 'Backordered'].includes(r.status);
}

function isRowActionable(r: ReqRow): boolean {
    return canApproveRow(r) || canIssueRow(r);
}

function getRowDisabledReason(r: ReqRow): string | null {
    if (r.status === 'Issued') {
        return 'All items in this request have been released.';
    }

    if (r.status === 'Closed') {
        return 'This request is closed and can no longer be changed.';
    }

    if (r.status === 'Rejected') {
        return 'This request was rejected.';
    }

    if (r.status === 'Draft') {
        return 'Draft requests must be submitted before they can be approved.';
    }

    if (r.status === 'Submitted') {
        if (!props.can.bulkApprove) {
            return "You don't have permission to approve requests.";
        }

        if (
            currentUserId.value !== null &&
            r.requester.id === currentUserId.value
        ) {
            return "You can't approve your own request.";
        }
    }

    if (
        ['Approved', 'PartiallyIssued', 'Backordered'].includes(r.status) &&
        !props.can.bulkIssue
    ) {
        return "You don't have permission to release items.";
    }

    return null;
}

const actionableRequisitions = computed(() =>
    props.requisitions.data.filter((r) => isRowActionable(r)),
);

const selectedApprovableRows = computed(() =>
    props.requisitions.data.filter(
        (r) => selectedIds.value.has(r.id) && canApproveRow(r),
    ),
);

const selectedIssuableRows = computed(() =>
    props.requisitions.data.filter(
        (r) => selectedIds.value.has(r.id) && canIssueRow(r),
    ),
);

const bulkActionDialogOpen = ref(false);
const pendingBulkAction = ref<'approve' | 'issue' | null>(null);
const bulkActionProcessing = ref(false);

const {
    selectedIds,
    allSelected,
    someSelected,
    hasSelection,
    toggleSelectAll,
    toggleSelect,
    clearSelection,
} = useBulkSelection(() => actionableRequisitions.value);

watch(
    () => props.requisitions.data,
    () => {
        clearSelection();
    },
);

function runBulkApprove(): void {
    if (selectedApprovableRows.value.length === 0) {
        return;
    }

    pendingBulkAction.value = 'approve';
    bulkActionDialogOpen.value = true;
}

function runBulkIssue(): void {
    if (selectedIssuableRows.value.length === 0) {
        return;
    }

    pendingBulkAction.value = 'issue';
    bulkActionDialogOpen.value = true;
}

function confirmBulkAction(): void {
    if (!pendingBulkAction.value || bulkActionProcessing.value) {
        return;
    }

    const targetIds =
        pendingBulkAction.value === 'approve'
            ? selectedApprovableRows.value.map((r) => r.id)
            : selectedIssuableRows.value.map((r) => r.id);

    if (targetIds.length === 0) {
        bulkActionDialogOpen.value = false;
        pendingBulkAction.value = null;

        return;
    }

    const endpoint =
        pendingBulkAction.value === 'approve'
            ? requisitionsBulkApprove().url
            : requisitionsBulkIssue().url;

    bulkActionProcessing.value = true;

    router.post(
        endpoint,
        {
            ids: targetIds,
        },
        {
            onSuccess: () => {
                clearSelection();
                bulkActionDialogOpen.value = false;
                pendingBulkAction.value = null;
            },
            onFinish: () => {
                bulkActionProcessing.value = false;
            },
        },
    );
}
</script>

<template>
    <Head title="Requests" />

    <div class="prism-page" data-testid="requisitions-index-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Requests"
                description="Request supplies, follow their approval, and see how many items have been released."
                class="min-w-0 sm:flex-1 sm:basis-72"
            />

            <div class="prism-actions">
                <Button variant="outline" size="sm" as-child>
                    <a :href="exportUrls.csv">Export CSV</a>
                </Button>
                <Button variant="outline" size="sm" as-child>
                    <a :href="exportUrls.pdf">Export PDF</a>
                </Button>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="requisitionsTrash.url()"
                        >Deleted requests</Link
                    >
                </Button>
            </div>
        </div>

        <div
            class="grid grid-cols-1 items-start gap-5 sm:gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(20rem,1fr)]"
        >
            <section
                class="prism-panel"
                aria-labelledby="new-requisition-heading"
            >
                <form
                    class="grid grid-cols-1 gap-0"
                    data-shortcut="new"
                    @submit.prevent="submitRequisition"
                >
                    <header
                        class="flex flex-col gap-3 border-b border-border px-4 py-4 sm:px-6 lg:flex-row lg:flex-wrap lg:items-center lg:justify-between"
                    >
                        <div class="min-w-0 lg:flex-1 lg:basis-64">
                            <h2
                                id="new-requisition-heading"
                                class="prism-section-title"
                            >
                                New request
                            </h2>
                            <p class="mt-1 text-sm text-muted-foreground">
                                Search for supplies, browse the product list, or
                                scan a QR code. Stock is checked again when
                                items are released.
                            </p>
                        </div>
                        <div class="prism-actions">
                            <Button
                                type="button"
                                variant="outline"
                                @click="openCatalog"
                            >
                                <Package class="h-3.5 w-3.5" />
                                <span>Browse products</span>
                            </Button>
                            <QrScannerDialog
                                button-label="Scan QR code"
                                button-size="default"
                                title="Scan QR code"
                                description="Scan the QR code on a product label to add it to this request. You can also search for the product in the form."
                                @scanned="onToolbarScan"
                            />
                        </div>
                    </header>

                    <div class="prism-panel-body">
                        <div
                            class="hidden gap-3 px-1 pb-2 text-xs font-semibold text-muted-foreground lg:grid lg:grid-cols-[1.5rem_minmax(0,1fr)_9rem_2.25rem]"
                            aria-hidden="true"
                        >
                            <span>#</span>
                            <span>Product</span>
                            <span>Quantity</span>
                            <span />
                        </div>

                        <ol
                            class="grid grid-cols-1 gap-3 lg:gap-2"
                            aria-label="Requested items"
                        >
                            <li
                                v-for="(line, index) in requisitionForm.lines"
                                :key="line.key"
                                class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] gap-3 rounded-lg border border-border p-3 lg:grid-cols-[1.5rem_minmax(0,1fr)_9rem_2.25rem] lg:items-start lg:rounded-none lg:border-0 lg:border-b lg:p-1 lg:pb-3 lg:last:border-b-0"
                            >
                                <span
                                    class="hidden pt-2.5 text-xs font-semibold text-muted-foreground tabular-nums lg:block"
                                    >{{ index + 1 }}</span
                                >

                                <div
                                    class="relative col-span-2 grid min-w-0 grid-cols-1 gap-1.5 lg:col-span-1"
                                >
                                    <Label
                                        :for="`line-sku-${line.key}`"
                                        class="text-xs leading-snug font-medium lg:sr-only"
                                    >
                                        Item {{ index + 1 }}: product name or
                                        product code
                                    </Label>
                                    <div class="relative">
                                        <Search
                                            class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-muted-foreground"
                                        />
                                        <Input
                                            :id="`line-sku-${line.key}`"
                                            v-model="line.searchQuery"
                                            :name="`lines[${index}][sku]`"
                                            data-testid="requisition-sku-input"
                                            autocomplete="off"
                                            placeholder="Name or product code"
                                            class="pl-9"
                                            :class="{
                                                'pr-24': line.isSearching,
                                            }"
                                            required
                                            role="combobox"
                                            :aria-expanded="
                                                Boolean(
                                                    line.showSuggestions &&
                                                    line.suggestions?.length,
                                                )
                                            "
                                            :aria-controls="`line-suggestions-${line.key}`"
                                            @input="onLineSearchInput(line)"
                                            @focus="
                                                line.showSuggestions =
                                                    (line.suggestions?.length ??
                                                        0) > 0
                                            "
                                            @blur="
                                                hideSuggestionsWithDelay(line)
                                            "
                                        />
                                        <span
                                            v-if="line.isSearching"
                                            class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-muted-foreground"
                                            >Searching…</span
                                        >

                                        <ul
                                            v-if="
                                                line.showSuggestions &&
                                                line.suggestions &&
                                                line.suggestions.length > 0
                                            "
                                            :id="`line-suggestions-${line.key}`"
                                            role="listbox"
                                            class="absolute top-full right-0 left-0 z-50 mt-1 max-h-72 overflow-y-auto overscroll-contain rounded-xl border border-border bg-popover p-1.5 text-popover-foreground shadow-elevated"
                                        >
                                            <li
                                                v-for="suggestion in line.suggestions"
                                                :key="suggestion.id"
                                                role="option"
                                                class="flex min-h-11 cursor-pointer flex-col items-start justify-between gap-1.5 rounded-lg p-2 text-sm transition-colors hover:bg-accent sm:min-h-9 sm:flex-row sm:items-center sm:gap-3"
                                                @mousedown.prevent="
                                                    selectSuggestion(
                                                        line,
                                                        suggestion,
                                                        index,
                                                    )
                                                "
                                            >
                                                <div
                                                    class="w-full min-w-0 flex-1"
                                                >
                                                    <div
                                                        class="truncate font-medium text-foreground"
                                                        :title="suggestion.name"
                                                    >
                                                        {{ suggestion.name }}
                                                    </div>
                                                    <div
                                                        class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs wrap-anywhere text-muted-foreground"
                                                    >
                                                        <span
                                                            class="font-mono"
                                                            >{{
                                                                suggestion.sku
                                                            }}</span
                                                        >
                                                        <span
                                                            v-if="
                                                                suggestion.variant
                                                            "
                                                            >·
                                                            {{
                                                                suggestion.variant
                                                            }}</span
                                                        >
                                                        <span
                                                            v-if="
                                                                suggestion.category
                                                            "
                                                            >·
                                                            {{
                                                                suggestion.category
                                                            }}</span
                                                        >
                                                    </div>
                                                </div>
                                                <span
                                                    class="prism-pill"
                                                    :class="
                                                        suggestion.on_hand_qty >
                                                        0
                                                            ? 'border-status-success/25 bg-status-success/10 text-status-success'
                                                            : 'border-status-danger/25 bg-status-danger/10 text-status-danger'
                                                    "
                                                >
                                                    {{ suggestion.on_hand_qty }}
                                                    {{ suggestion.unit ?? '' }}
                                                    in stock
                                                </span>
                                            </li>
                                        </ul>
                                    </div>

                                    <div
                                        v-if="line.name"
                                        class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-xs wrap-anywhere"
                                    >
                                        <span
                                            class="font-medium text-foreground"
                                            >{{ line.name }}</span
                                        >
                                        <Badge
                                            variant="outline"
                                            class="block max-w-full truncate px-2 font-mono font-medium"
                                            :title="`Product code: ${line.sku}`"
                                            >{{ line.sku }}</Badge
                                        >
                                        <span
                                            v-if="line.variant"
                                            class="text-muted-foreground"
                                            >{{ line.variant }}</span
                                        >
                                        <span
                                            v-if="line.category"
                                            class="text-muted-foreground"
                                            >{{ line.category }}</span
                                        >
                                        <span
                                            v-if="
                                                line.on_hand_qty !== null &&
                                                line.on_hand_qty !== undefined
                                            "
                                            class="font-medium tabular-nums"
                                            :class="
                                                line.on_hand_qty > 0
                                                    ? 'text-status-success'
                                                    : 'text-status-danger'
                                            "
                                        >
                                            · {{ line.on_hand_qty }}
                                            {{ line.unit ?? '' }} in stock
                                        </span>
                                    </div>

                                    <p
                                        v-if="line.availabilityMessage"
                                        role="status"
                                        aria-live="polite"
                                        class="flex items-start gap-1.5 text-xs font-medium text-status-warning"
                                    >
                                        <AlertTriangle
                                            class="mt-0.5 h-3.5 w-3.5 shrink-0"
                                        />
                                        <span class="min-w-0 wrap-break-word">{{
                                            line.availabilityMessage
                                        }}</span>
                                    </p>
                                    <InputError
                                        :message="
                                            currentLineError(index, 'sku')
                                        "
                                    />
                                </div>

                                <div
                                    class="grid min-w-0 grid-cols-1 content-start gap-1.5"
                                >
                                    <Label
                                        :for="`line-qty-${line.key}`"
                                        class="text-xs leading-snug font-medium lg:sr-only"
                                        >Quantity{{
                                            line.unit ? ` (${line.unit})` : ''
                                        }}</Label
                                    >
                                    <div
                                        class="flex h-11 items-stretch overflow-hidden rounded-lg border border-input bg-input-background shadow-2xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/25 sm:h-9"
                                    >
                                        <button
                                            type="button"
                                            class="flex w-11 shrink-0 items-center justify-center text-muted-foreground hover:bg-muted disabled:opacity-40 sm:w-8"
                                            :aria-label="`Decrease quantity for item ${index + 1}`"
                                            :disabled="
                                                (Number.parseInt(
                                                    line.qty_requested,
                                                    10,
                                                ) || 0) <= 1
                                            "
                                            @click="stepQuantity(line, -1)"
                                        >
                                            <Minus class="h-3.5 w-3.5" />
                                        </button>
                                        <input
                                            :id="`line-qty-${line.key}`"
                                            v-model="line.qty_requested"
                                            :name="`lines[${index}][qty_requested]`"
                                            data-testid="requisition-qty-input"
                                            type="number"
                                            min="1"
                                            max="1000000"
                                            inputmode="numeric"
                                            required
                                            class="w-full min-w-0 border-x border-input bg-transparent text-center text-base text-foreground tabular-nums focus:outline-none md:text-sm [&::-webkit-inner-spin-button]:appearance-none"
                                            @input="
                                                updateLineAvailabilityWarning(
                                                    line,
                                                )
                                            "
                                        />
                                        <button
                                            type="button"
                                            class="flex w-11 shrink-0 items-center justify-center text-muted-foreground hover:bg-muted sm:w-8"
                                            :aria-label="`Increase quantity for item ${index + 1}`"
                                            @click="stepQuantity(line, 1)"
                                        >
                                            <Plus class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                    <InputError
                                        :message="
                                            currentLineError(
                                                index,
                                                'qty_requested',
                                            )
                                        "
                                    />
                                </div>

                                <div
                                    class="flex items-end justify-end lg:items-start"
                                >
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="text-muted-foreground hover:bg-status-danger/10 hover:text-status-danger"
                                        :aria-label="`Remove item ${index + 1}`"
                                        @click="removeRequestLine(index)"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </Button>
                                </div>
                            </li>
                        </ol>

                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="mt-3 w-full text-primary hover:bg-primary/5 hover:text-primary sm:w-auto"
                            @click="addRequestLine"
                        >
                            <Plus class="size-4" />
                            Add another item
                        </Button>

                        <div class="mt-4 grid grid-cols-1 gap-2">
                            <Label for="requisition-notes"
                                >Purpose or notes (optional)</Label
                            >
                            <Input
                                id="requisition-notes"
                                v-model="requisitionForm.notes"
                                name="notes"
                                data-testid="requisition-notes-input"
                                placeholder="For example: Supplies for enrollment week"
                            />
                            <InputError
                                :message="
                                    requisitionForm.errors.notes ||
                                    saveTemplateForm.errors.notes
                                "
                            />
                        </div>
                    </div>

                    <footer
                        class="z-10 flex flex-col gap-3 rounded-b-xl border-t border-border bg-card/95 px-4 py-4 sm:sticky sm:bottom-0 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:px-6 sm:backdrop-blur"
                    >
                        <div
                            class="min-w-0 flex-1 text-sm text-muted-foreground sm:basis-56"
                            aria-live="polite"
                        >
                            <span
                                class="font-semibold text-foreground tabular-nums"
                                >{{ composerTotals.items }}</span
                            >
                            {{ composerTotals.items === 1 ? 'item' : 'items' }}
                            ·
                            <span
                                class="font-semibold text-foreground tabular-nums"
                                >{{
                                    composerTotals.units.toLocaleString()
                                }}</span
                            >
                            {{ composerTotals.units === 1 ? 'unit' : 'units' }}
                            <span
                                v-if="composerTotals.shortages > 0"
                                class="ml-1 text-status-warning"
                            >
                                · {{ composerTotals.shortages }}
                                {{
                                    composerTotals.shortages === 1
                                        ? 'item needs'
                                        : 'items need'
                                }}
                                more stock than is available and may be released
                                later
                            </span>
                            <span
                                v-if="
                                    hasIncompleteLines &&
                                    composerTotals.items > 0
                                "
                                class="block text-status-warning"
                            >
                                Complete or remove unfinished items before
                                submitting.
                            </span>
                        </div>
                        <div class="prism-actions sm:ml-auto sm:justify-end">
                            <Button
                                v-if="composerTotals.items > 0"
                                type="button"
                                variant="ghost"
                                size="sm"
                                @click="clearComposer"
                            >
                                Clear form
                            </Button>
                            <Button
                                v-if="props.can.manageTemplates"
                                type="button"
                                variant="outline"
                                size="sm"
                                :disabled="
                                    !canSaveTemplate ||
                                    saveTemplateForm.processing
                                "
                                @click="openSaveTemplateDialog"
                            >
                                Save as template
                            </Button>
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="
                                    requisitionForm.processing ||
                                    !canSubmitRequisition
                                "
                                data-test="submit-requisition-button"
                                data-testid="submit-requisition-button"
                            >
                                {{
                                    requisitionForm.processing
                                        ? 'Submitting…'
                                        : 'Submit request'
                                }}
                            </Button>
                        </div>
                    </footer>
                </form>
            </section>

            <aside class="prism-panel" aria-labelledby="templates-heading">
                <header
                    class="flex items-start justify-between gap-3 border-b border-border px-4 py-4 sm:px-6 xl:px-4"
                >
                    <div class="min-w-0">
                        <h2 id="templates-heading" class="prism-section-title">
                            Saved templates
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Reuse a request you make often.
                        </p>
                    </div>
                    <span
                        class="prism-pill border-border bg-muted/60 text-muted-foreground"
                        >{{ templates.length }}</span
                    >
                </header>

                <div
                    v-if="templates.length === 0"
                    class="px-4 py-8 text-center sm:px-6"
                >
                    <p class="text-sm font-medium">No templates yet</p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Add items to a request, then choose
                        <span class="font-medium text-foreground"
                            >Save as template</span
                        >.
                    </p>
                </div>

                <ul v-else class="prism-scroll-area divide-y divide-border">
                    <li
                        v-for="template in templates"
                        :key="template.id"
                        class="min-w-0 px-4 py-4 sm:px-6 xl:px-4"
                    >
                        <div
                            class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between xl:flex-col 2xl:flex-row"
                        >
                            <div class="w-full min-w-0 flex-1">
                                <div
                                    class="truncate text-sm font-medium"
                                    :title="template.name"
                                >
                                    {{ template.name }}
                                </div>
                                <div
                                    class="mt-0.5 text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ template.line_count }}
                                    {{
                                        template.line_count === 1
                                            ? 'item'
                                            : 'items'
                                    }}
                                    ·
                                    <span
                                        :class="
                                            template.lines.some(
                                                (line) =>
                                                    !line.availability
                                                        .available,
                                            )
                                                ? 'text-status-warning'
                                                : 'text-status-success'
                                        "
                                        >{{
                                            template.lines.some(
                                                (line) =>
                                                    !line.availability
                                                        .available,
                                            )
                                                ? 'Some items are unavailable'
                                                : 'All items available'
                                        }}</span
                                    >
                                </div>
                                <p
                                    class="mt-1 line-clamp-2 text-xs wrap-break-word text-muted-foreground"
                                >
                                    {{
                                        template.lines
                                            .map(
                                                (line) =>
                                                    `${line.name ?? line.sku} ×${line.qty_requested}`,
                                            )
                                            .join(', ')
                                    }}
                                </p>
                            </div>
                            <div
                                class="flex shrink-0 items-center gap-1 xl:w-full 2xl:w-auto"
                            >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="flex-1 sm:flex-none xl:flex-1 2xl:flex-none"
                                    @click="applyTemplate(template)"
                                    >Use template</Button
                                >
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            size="icon-sm"
                                            variant="ghost"
                                            :aria-label="`More actions for ${template.name}`"
                                        >
                                            <MoreHorizontal class="h-4 w-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            @select="
                                                openTemplateEditor(template)
                                            "
                                            >Edit</DropdownMenuItem
                                        >
                                        <DropdownMenuItem
                                            @select="
                                                duplicateTemplate(template)
                                            "
                                            >Duplicate</DropdownMenuItem
                                        >
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            class="text-status-danger focus:text-status-danger"
                                            @select="
                                                openTemplateDeleteDialog(
                                                    template,
                                                )
                                            "
                                            >Delete
                                            permanently</DropdownMenuItem
                                        >
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>
                    </li>
                </ul>
            </aside>
        </div>

        <section class="prism-panel" aria-labelledby="requisition-list-heading">
            <header class="border-b border-border px-4 pt-4 sm:px-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2
                        id="requisition-list-heading"
                        class="prism-section-title flex items-center gap-2"
                    >
                        <ClipboardList
                            class="size-4 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        Request list
                    </h2>
                    <span class="text-sm text-muted-foreground tabular-nums">
                        <template v-if="requisitions.total">
                            Showing {{ requisitions.from }}–{{
                                requisitions.to
                            }}
                            of
                            {{ requisitions.total }}
                        </template>
                    </span>
                </div>
                <div
                    class="scrollbar-thin mt-3 flex max-w-full gap-1 overflow-x-auto overscroll-x-contain"
                    role="tablist"
                    aria-label="Filter by status"
                >
                    <button
                        v-for="(tab, tabIndex) in statusTabs"
                        :key="tab.value"
                        :ref="
                            (el) => {
                                statusTabRefs[tabIndex] =
                                    el as HTMLButtonElement | null;
                            }
                        "
                        type="button"
                        role="tab"
                        :aria-selected="status === tab.value"
                        :tabindex="status === tab.value ? 0 : -1"
                        class="inline-flex min-h-11 shrink-0 items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors sm:min-h-10"
                        :class="
                            status === tab.value
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground'
                        "
                        @click="status = tab.value"
                        @keydown="onStatusTabKeydown($event, tabIndex)"
                    >
                        {{ tab.label }}
                        <span
                            class="rounded-full bg-muted px-2 text-xs text-foreground tabular-nums"
                            >{{ tab.count }}</span
                        >
                    </button>
                </div>
            </header>

            <fieldset
                class="grid min-w-0 grid-cols-1 gap-3 border-b border-border px-4 py-4 sm:grid-cols-2 sm:px-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]"
            >
                <legend class="sr-only">Filter requests</legend>
                <label
                    class="grid min-w-0 grid-cols-1 gap-1.5 text-xs font-medium text-muted-foreground sm:col-span-2 lg:col-span-1"
                    >Search
                    <Input
                        v-model="search"
                        type="search"
                        name="requisition_search"
                        autocomplete="off"
                        aria-label="Search requests"
                        placeholder="Search by number, name, or product"
                    />
                </label>
                <label
                    class="grid min-w-0 grid-cols-1 gap-1.5 text-xs font-medium text-muted-foreground"
                >
                    Submitted from
                    <Input
                        v-model="dateFrom"
                        name="requisition_date_from"
                        type="date"
                    />
                </label>
                <label
                    class="grid min-w-0 grid-cols-1 gap-1.5 text-xs font-medium text-muted-foreground"
                >
                    Submitted until
                    <Input
                        v-model="dateTo"
                        name="requisition_date_to"
                        type="date"
                        :min="dateFrom || undefined"
                    />
                </label>
            </fieldset>

            <div
                v-if="
                    (props.can.bulkApprove || props.can.bulkIssue) &&
                    hasSelection
                "
                class="prism-toolbar border-b border-primary/20 bg-primary/5 px-4 py-3 text-sm sm:justify-between sm:px-6"
            >
                <span class="font-medium text-primary tabular-nums">
                    {{ selectedIds.size }} selected
                    <span
                        v-if="
                            selectedApprovableRows.length > 0 &&
                            selectedIssuableRows.length > 0
                        "
                        class="text-xs font-normal text-muted-foreground"
                    >
                        ({{ selectedApprovableRows.length }} submitted,
                        {{ selectedIssuableRows.length }} to release)
                    </span>
                </span>
                <div class="prism-actions">
                    <Button
                        v-if="props.can.bulkApprove"
                        variant="outline"
                        size="sm"
                        :disabled="selectedApprovableRows.length === 0"
                        :title="
                            selectedApprovableRows.length === 0
                                ? 'Select a submitted request to approve.'
                                : undefined
                        "
                        @click="runBulkApprove"
                    >
                        Approve{{
                            selectedApprovableRows.length > 0
                                ? ` (${selectedApprovableRows.length})`
                                : ''
                        }}
                    </Button>
                    <Button
                        v-if="props.can.bulkIssue"
                        variant="outline"
                        size="sm"
                        :disabled="selectedIssuableRows.length === 0"
                        :title="
                            selectedIssuableRows.length === 0
                                ? 'Select an approved request to release.'
                                : undefined
                        "
                        @click="runBulkIssue"
                    >
                        Release{{
                            selectedIssuableRows.length > 0
                                ? ` (${selectedIssuableRows.length})`
                                : ''
                        }}
                    </Button>
                </div>
            </div>

            <div
                v-if="requisitions.data.length === 0"
                class="px-4 py-12 text-center"
            >
                <p class="text-sm font-medium">
                    {{
                        hasActiveFilters
                            ? 'No matching requests'
                            : 'No requests yet'
                    }}
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        hasActiveFilters
                            ? 'Try a different search or clear your filters.'
                            : 'Use the form above to submit your first request.'
                    }}
                </p>
                <Button
                    v-if="hasActiveFilters"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="mt-4"
                    @click="clearFilters"
                    >Clear filters</Button
                >
            </div>

            <ul v-else class="divide-y divide-border md:hidden">
                <li
                    v-for="r in requisitions.data"
                    :key="r.id"
                    class="min-w-0 p-4 text-sm wrap-break-word sm:px-6"
                    :class="{ 'bg-primary/5': selectedIds.has(r.id) }"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <div class="flex items-center gap-2">
                            <Checkbox
                                v-if="
                                    props.can.bulkApprove || props.can.bulkIssue
                                "
                                :model-value="selectedIds.has(r.id)"
                                :disabled="!isRowActionable(r)"
                                :title="getRowDisabledReason(r) ?? undefined"
                                @update:model-value="
                                    () =>
                                        isRowActionable(r) && toggleSelect(r.id)
                                "
                                :aria-label="
                                    isRowActionable(r)
                                        ? `Select request #${r.id}`
                                        : `Request #${r.id} can't be selected: ${getRowDisabledReason(r)}`
                                "
                            />
                            <span class="font-semibold tabular-nums"
                                >#{{ r.id }}</span
                            >
                        </div>
                        <span
                            class="prism-pill"
                            :class="statusBadgeClass(r.status)"
                            >{{ statusLabel(r.status) }}</span
                        >
                    </div>
                    <p class="mt-2 text-sm text-foreground">
                        {{ itemsSummary(r) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                        {{ r.requester.name ?? r.requester.email ?? '—' }} ·
                        {{ formatDateTime(r.created_at) }}
                    </p>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            class="flex-1 sm:flex-none"
                            as-child
                            data-testid="open-requisition-button"
                            ><Link :href="requisitionsShow(r.id)"
                                >View details</Link
                            ></Button
                        ><Button
                            v-if="r.can_delete"
                            variant="ghost"
                            size="sm"
                            class="flex-1 text-status-danger hover:text-status-danger sm:flex-none"
                            @click="openDeleteDialog(r)"
                            >Move to trash</Button
                        >
                    </div>
                </li>
            </ul>

            <div
                v-if="requisitions.data.length"
                class="prism-table-scroll hidden md:block"
            >
                <table class="min-w-[880px] text-sm">
                    <caption class="sr-only">
                        Requests with items, who requested them, date submitted,
                        status, release progress, and actions
                    </caption>
                    <thead class="text-left">
                        <tr class="[&>th]:px-3 [&>th]:py-2.5">
                            <th
                                v-if="
                                    props.can.bulkApprove || props.can.bulkIssue
                                "
                                class="w-8"
                            >
                                <Checkbox
                                    :model-value="
                                        allSelected
                                            ? true
                                            : someSelected
                                              ? 'indeterminate'
                                              : false
                                    "
                                    :disabled="
                                        actionableRequisitions.length === 0
                                    "
                                    :title="
                                        actionableRequisitions.length === 0
                                            ? 'No requests on this page need your action'
                                            : 'Select all requests on this page that need your action'
                                    "
                                    @update:model-value="toggleSelectAll"
                                    aria-label="Select all requests on this page that need your action"
                                />
                            </th>
                            <th scope="col">Request</th>
                            <th scope="col">Requested by</th>
                            <th scope="col">Date submitted</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="w-32">Released</th>
                            <th scope="col" class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="r in requisitions.data"
                            :key="r.id"
                            class="align-top transition-colors hover:bg-muted/30 [&>td]:px-3 [&>td]:py-3"
                            :class="{ 'bg-primary/5': selectedIds.has(r.id) }"
                        >
                            <td
                                v-if="
                                    props.can.bulkApprove || props.can.bulkIssue
                                "
                            >
                                <Checkbox
                                    :model-value="selectedIds.has(r.id)"
                                    :disabled="!isRowActionable(r)"
                                    :title="
                                        getRowDisabledReason(r) ?? undefined
                                    "
                                    @update:model-value="
                                        () =>
                                            isRowActionable(r) &&
                                            toggleSelect(r.id)
                                    "
                                    :aria-label="
                                        isRowActionable(r)
                                            ? `Select request #${r.id}`
                                            : `Request #${r.id} can't be selected: ${getRowDisabledReason(r)}`
                                    "
                                />
                            </td>
                            <td class="max-w-56 min-w-40">
                                <div class="font-semibold tabular-nums">
                                    #{{ r.id }}
                                </div>
                                <div
                                    class="line-clamp-2 text-xs text-muted-foreground"
                                    :title="itemsSummary(r)"
                                >
                                    {{ itemsSummary(r) }}
                                </div>
                            </td>
                            <td class="min-w-36">
                                <div>
                                    {{
                                        r.requester.name ??
                                        r.requester.email ??
                                        '—'
                                    }}
                                </div>
                                <div
                                    v-if="r.requester_position"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ r.requester_position.title
                                    }}{{
                                        r.requester_position.department
                                            ? `, ${r.requester_position.department}`
                                            : ''
                                    }}
                                </div>
                            </td>
                            <td
                                class="min-w-28 text-xs text-muted-foreground tabular-nums"
                            >
                                {{ formatDateTime(r.created_at) }}
                            </td>
                            <td>
                                <span
                                    class="prism-pill"
                                    :class="statusBadgeClass(r.status)"
                                    >{{ statusLabel(r.status) }}</span
                                >
                            </td>
                            <td>
                                <template v-if="r.totals">
                                    <div
                                        class="h-1.5 overflow-hidden rounded-full bg-muted"
                                        role="progressbar"
                                        :aria-valuenow="issuedPercent(r)"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                        :aria-label="`Release progress for request #${r.id}`"
                                    >
                                        <div
                                            class="h-full rounded-full bg-primary transition-all"
                                            :style="{
                                                width: `${issuedPercent(r)}%`,
                                            }"
                                        />
                                    </div>
                                    <div
                                        class="mt-1 text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                                    >
                                        {{ r.totals.qty_issued }} of
                                        {{ r.totals.qty_requested }}
                                        {{
                                            r.totals.qty_requested === 1
                                                ? 'unit'
                                                : 'units'
                                        }}
                                    </div>
                                </template>
                            </td>
                            <td class="text-right">
                                <div
                                    class="flex flex-col items-end gap-1 2xl:flex-row 2xl:items-center 2xl:justify-end"
                                >
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        as-child
                                        data-testid="open-requisition-button"
                                    >
                                        <Link :href="requisitionsShow(r.id)"
                                            >View details</Link
                                        >
                                    </Button>
                                    <Button
                                        v-if="r.can_delete"
                                        variant="ghost"
                                        size="sm"
                                        class="text-status-danger hover:text-status-danger"
                                        @click="openDeleteDialog(r)"
                                    >
                                        Move to trash
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="requisitions.links?.length"
                class="min-w-0 px-4 py-4 sm:px-6 xl:px-4"
            >
                <AdminPagination :links="requisitions.links" />
            </div>
        </section>

        <Dialog v-model:open="saveTemplateDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Save as template</DialogTitle>
                    <DialogDescription>
                        Save these items and notes so you can reuse them in
                        future requests.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid min-w-0 grid-cols-1 gap-4">
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label for="template-name" required
                            >Template name</Label
                        >
                        <Input
                            id="template-name"
                            v-model="saveTemplateForm.name"
                            placeholder="For example: Monthly office supplies"
                        />
                        <InputError :message="saveTemplateForm.errors.name" />
                    </div>
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button
                        :disabled="
                            saveTemplateForm.processing ||
                            saveTemplateForm.name.trim() === ''
                        "
                        @click="saveCurrentTemplate"
                    >
                        {{
                            saveTemplateForm.processing
                                ? 'Saving…'
                                : 'Save template'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="templateEditorDialogOpen">
            <DialogContent
                class="pr-(--prism-card-space) sm:max-w-[min(48rem,calc(100%-2rem))] sm:pr-(--prism-card-space)"
            >
                <DialogHeader class="pr-8">
                    <DialogTitle>Edit template</DialogTitle>
                    <DialogDescription>
                        Changes apply to future requests that use this template.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid min-w-0 grid-cols-1 gap-4">
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label for="edit-template-name" required
                            >Template name</Label
                        >
                        <Input
                            id="edit-template-name"
                            v-model="templateEditorForm.name"
                        />
                        <InputError :message="templateEditorForm.errors.name" />
                    </div>

                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label for="edit-template-notes"
                            >Purpose or notes (optional)</Label
                        >
                        <Input
                            id="edit-template-notes"
                            v-model="templateEditorForm.notes"
                            placeholder="For example: Supplies for enrollment week"
                        />
                        <InputError
                            :message="templateEditorForm.errors.notes"
                        />
                    </div>

                    <div class="grid gap-3">
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <Label>Items</Label>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="rounded-lg"
                                @click="addTemplateEditorLine"
                                >Add item</Button
                            >
                        </div>

                        <div
                            v-for="(line, index) in templateEditorForm.lines"
                            :key="line.key"
                            class="min-w-0 rounded-xl border border-border p-3 sm:p-4"
                        >
                            <div
                                class="grid grid-cols-1 items-start gap-3 sm:grid-cols-[minmax(0,1fr)_8rem_auto]"
                            >
                                <div
                                    class="grid min-w-0 grid-cols-1 content-start gap-2"
                                >
                                    <Label
                                        :for="`template-line-sku-${line.key}`"
                                        >Product code</Label
                                    >
                                    <Input
                                        :id="`template-line-sku-${line.key}`"
                                        v-model="line.sku"
                                        placeholder="Enter a product code"
                                        @input="clearLineAvailability(line)"
                                    />
                                    <div
                                        v-if="line.availabilityMessage"
                                        class="text-xs text-status-warning"
                                    >
                                        {{ line.availabilityMessage }}
                                    </div>
                                    <InputError
                                        :message="editorLineError(index, 'sku')"
                                    />
                                </div>
                                <div
                                    class="grid min-w-0 grid-cols-1 content-start gap-2"
                                >
                                    <Label
                                        :for="`template-line-qty-${line.key}`"
                                        >Quantity</Label
                                    >
                                    <Input
                                        :id="`template-line-qty-${line.key}`"
                                        v-model="line.qty_requested"
                                        type="number"
                                        min="1"
                                        class="tabular-nums"
                                    />
                                    <InputError
                                        :message="
                                            editorLineError(
                                                index,
                                                'qty_requested',
                                            )
                                        "
                                    />
                                </div>
                                <div class="flex items-end sm:pt-5.5">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        class="w-full text-muted-foreground sm:w-auto"
                                        :disabled="
                                            templateEditorForm.lines.length ===
                                            1
                                        "
                                        @click="removeTemplateEditorLine(index)"
                                    >
                                        Remove
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button
                        :disabled="
                            templateEditorForm.processing ||
                            templateEditorForm.name.trim() === ''
                        "
                        @click="updateTemplate"
                    >
                        {{
                            templateEditorForm.processing
                                ? 'Saving…'
                                : 'Save changes'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="templateDeleteDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Delete this template permanently?</DialogTitle>
                    <DialogDescription class="wrap-break-word"
                        ><strong>{{ templatePendingDeletion?.name }}</strong>
                        will be removed for good. You can't undo
                        this.</DialogDescription
                    >
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button variant="destructive" @click="confirmTemplateDelete"
                        >Delete permanently</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <RequisitionDeleteDialog
            v-model:open="deleteDialogOpen"
            v-model:reason="deleteReason"
            v-model:custom-reason="deleteReasonCustom"
            :requisition-id="selectedRequisition?.id ?? null"
            :deletion-reasons="deletionReasons"
            :is-other-reason="isOtherReason"
            :can-confirm-delete="canConfirmDelete"
            @confirm="confirmDelete"
        />

        <RequisitionBulkActionDialog
            v-model:open="bulkActionDialogOpen"
            :pending-bulk-action="pendingBulkAction"
            :selected-count="selectedIds.size"
            :approvable-count="selectedApprovableRows.length"
            :issuable-count="selectedIssuableRows.length"
            :processing="bulkActionProcessing"
            @confirm="confirmBulkAction"
        />

        <ProductSelectDialog
            v-model:open="catalogDialogOpen"
            title="Browse products for this request"
            description="Choose the supplies you need. If a product is already in your request, we'll add to its quantity."
            type-filter="consumable"
            :exclude-skus="
                requisitionForm.lines.map((l) => l.sku).filter(Boolean)
            "
            @select="onProductSelectedFromCatalog"
        />

        <div
            v-if="undoManager.pendingActions.value.length > 0"
            class="fixed inset-x-3 bottom-3 z-50 flex flex-col gap-2 sm:right-4 sm:bottom-4 sm:left-auto sm:w-full sm:max-w-sm"
        >
            <ToastUndo
                v-for="action in undoManager.pendingActions.value"
                :id="action.id"
                :key="action.id"
                :resource-type="action.resourceType"
                :resource-id="action.resourceId"
                :resource-name="
                    String(action.data.label ?? `#${action.resourceId}`)
                "
                :on-undo="undoManager.undo"
                :on-dismiss="undoManager.cancel"
            />
        </div>
    </div>
</template>
