<script setup lang="ts">
import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    RotateCcw,
    Send,
    XCircle,
} from 'lucide-vue-next';
import { computed, defineAsyncComponent, reactive, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import OcrAssistButton from '@/components/inventory/OcrAssistButton.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDisplayDate } from '@/lib/dateFormatting';
import { statusLabel } from '@/lib/statusLabels';
import {
    approve,
    cancel,
    complete,
    index,
    show,
    submit,
} from '@/routes/inventory/counts';
import { review, update } from '@/routes/inventory/counts/lines';

const QrScannerDialog = defineAsyncComponent(
    () => import('@/components/inventory/QrScannerDialog.vue'),
);

type Person = { id: number; name: string };
type CountLine = {
    id: number;
    expected_qty_snapshot: number;
    expected_qty_at_count: number | null;
    counted_qty: number | null;
    variance_qty: number | null;
    count_notes: string | null;
    review_status: string;
    review_notes: string | null;
    counted_by: Person | null;
    reviewed_by: Person | null;
    adjustment_movement: {
        id: number;
        qty_delta: number;
        qty_before: number;
        qty_after: number;
        performed_at: string;
    } | null;
    product: { id: number; sku: string; name: string } | null;
    stock_lot: {
        id: number;
        reference_no: string | null;
        qty_remaining: number;
        expires_at: string | null;
    } | null;
    asset: {
        id: number;
        tag_code: string;
        status: string;
        lifecycle_status: string;
        condition_status: string;
    } | null;
};
type CountSession = {
    id: number;
    reference_no: string;
    scope: string;
    status: string;
    counting_date: string;
    snapshot_at: string;
    remarks: string | null;
    location: {
        code: string;
        name: string;
        building: string | null;
        room: string | null;
    } | null;
    creator: Person;
    assigned_user: Person;
    approver: Person | null;
    lines: CountLine[];
};

const props = defineProps<{
    session: CountSession;
    observationVersions: Record<number, string>;
    can: {
        update: boolean;
        review: boolean;
        complete: boolean;
        cancel: boolean;
    };
}>();

defineOptions({
    name: 'InventoryCountShowPage',
});

watch(
    () => [props.session.id, props.session.reference_no] as const,
    ([id, referenceNo]) => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Physical counts', href: index() },
                { title: referenceNo || 'Details', href: show(id) },
            ],
        });
    },
    { immediate: true },
);

const countValues = reactive<Record<number, string>>({});
const countNotes = reactive<Record<number, string>>({});
const reviewNotes = reactive<Record<number, string>>({});

const draftObservationVersions = reactive<Record<number, string>>({});

function loadSavedCount(line: CountLine): void {
    countValues[line.id] =
        line.counted_qty === null ? '' : String(line.counted_qty);
    countNotes[line.id] = line.count_notes ?? '';
    reviewNotes[line.id] = line.review_notes ?? '';
    draftObservationVersions[line.id] = props.observationVersions[line.id];
}

watch(
    () => [props.session.lines, props.observationVersions] as const,
    ([lines], previous) => {
        const priorLines = new Map(
            previous?.[0].map((line) => [line.id, line]),
        );

        for (const line of lines) {
            const prior = priorLines.get(line.id);
            const wasEdited =
                prior !== undefined &&
                (draftObservationVersions[line.id] !== previous?.[1][line.id] ||
                    countValues[line.id] !==
                        (prior.counted_qty === null
                            ? ''
                            : String(prior.counted_qty)) ||
                    countNotes[line.id] !== (prior.count_notes ?? '') ||
                    reviewNotes[line.id] !== (prior.review_notes ?? ''));

            if (!wasEdited) {
                loadSavedCount(line);
            }
        }
    },
    { immediate: true },
);
const busyLine = ref<number | null>(null);
const busyAction = ref('');
const page = usePage();
const errors = computed(() => page.props.errors as Record<string, string>);

function saveCount(line: CountLine): void {
    busyLine.value = line.id;
    router.put(
        update([props.session.id, line.id]).url,
        {
            observation_version: draftObservationVersions[line.id],
            counted_qty: Number(countValues[line.id]),
            count_notes: countNotes[line.id] || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                const saved = props.session.lines.find(
                    (item) => item.id === line.id,
                );

                if (saved) {
                    loadSavedCount(saved);
                }
            },
            onFinish: () => (busyLine.value = null),
        },
    );
}

function reviewLine(
    line: CountLine,
    status: 'approved' | 'recount_requested' | 'rejected',
): void {
    busyLine.value = line.id;
    router.put(
        review([props.session.id, line.id]).url,
        {
            observation_version: draftObservationVersions[line.id],
            review_status: status,
            review_notes: reviewNotes[line.id] || null,
        },
        { preserveScroll: true, onFinish: () => (busyLine.value = null) },
    );
}

type CountActionName = 'submit' | 'approve' | 'complete' | 'cancel';

const confirmActionDialog = ref<{
    open: boolean;
    action: CountActionName | null;
    title: string;
    description: string;
    confirmLabel: string;
    destructive: boolean;
}>({
    open: false,
    action: null,
    title: '',
    description: '',
    confirmLabel: 'Confirm',
    destructive: false,
});

function runAction(name: CountActionName): void {
    const config: Record<
        CountActionName,
        {
            title: string;
            description: string;
            confirmLabel: string;
            destructive: boolean;
        }
    > = {
        submit: {
            title: 'Submit this count for review?',
            description:
                'You will not be able to change the counted quantities unless a reviewer requests a recount.',
            confirmLabel: 'Submit for review',
            destructive: false,
        },
        approve: {
            title: 'Apply approved differences?',
            description:
                'This approves the count and updates your stock levels with the differences you approved.',
            confirmLabel: 'Apply differences',
            destructive: false,
        },
        complete: {
            title: 'Complete this count?',
            description: 'This marks the count as completed and closes it.',
            confirmLabel: 'Complete count',
            destructive: false,
        },
        cancel: {
            title: 'Cancel this count?',
            description:
                'Stock levels will not change. The quantities you saved will stay in the count history.',
            confirmLabel: 'Cancel count',
            destructive: true,
        },
    };

    confirmActionDialog.value = {
        open: true,
        action: name,
        ...config[name],
    };
}

function executeConfirmedAction(): void {
    const name = confirmActionDialog.value.action;

    if (!name) {
        return;
    }

    const actionRoute =
        name === 'submit'
            ? submit(props.session.id)
            : name === 'approve'
              ? approve(props.session.id)
              : name === 'complete'
                ? complete(props.session.id)
                : cancel(props.session.id);

    busyAction.value = name;
    router.post(
        actionRoute.url,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                confirmActionDialog.value.open = false;
                confirmActionDialog.value.action = null;
            },
            onFinish: () => {
                busyAction.value = '';
            },
        },
    );
}

function formatDateTime(value: string): string {
    return new Intl.DateTimeFormat('en-PH', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Manila',
    }).format(new Date(value));
}

function varianceClass(value: number | null): string {
    if (value === null || value === 0) {
        return 'text-status-success';
    }

    return value > 0 ? 'text-status-info' : 'text-status-danger';
}

const editable = computed(
    () =>
        props.can.update &&
        ['draft', 'in_progress'].includes(props.session.status),
);
const submitted = computed(() => props.session.status === 'submitted');
const identifierSearch = ref('');
const visibleLines = computed(() => {
    const query = identifierSearch.value.trim().toLowerCase();

    return props.session.lines.filter(
        (line) =>
            !query ||
            [
                line.asset?.tag_code,
                line.product?.sku,
                line.stock_lot?.reference_no,
                line.product?.name,
            ].some((value) => value?.toLowerCase().includes(query)),
    );
});
</script>

<template>
    <Head :title="`Physical count ${session.reference_no}`" />
    <div class="prism-page">
        <div class="prism-page-header">
            <div class="min-w-0 wrap-break-word">
                <Link
                    :href="index()"
                    class="mb-2 inline-flex min-h-11 items-center gap-2 text-sm text-muted-foreground hover:text-foreground sm:min-h-9"
                    ><ArrowLeft
                        aria-hidden="true"
                        class="size-4 shrink-0"
                    />Back to physical counts</Link
                >
                <Heading
                    variant="small"
                    :title="session.reference_no"
                    :description="session.scope"
                />
            </div>
            <div class="prism-actions">
                <Button
                    v-if="editable"
                    variant="outline"
                    :disabled="busyAction !== ''"
                    @click="runAction('submit')"
                    ><Send aria-hidden="true" />Submit for review</Button
                >
                <Button
                    v-if="can.review && submitted"
                    :disabled="busyAction !== ''"
                    @click="runAction('approve')"
                    ><CheckCircle2 aria-hidden="true" />Apply approved
                    differences</Button
                >
                <Button
                    v-if="can.complete && session.status === 'approved'"
                    :disabled="busyAction !== ''"
                    @click="runAction('complete')"
                    >Complete count</Button
                >
                <Button
                    v-if="
                        can.cancel &&
                        ['draft', 'in_progress', 'submitted'].includes(
                            session.status,
                        )
                    "
                    variant="destructive"
                    :disabled="busyAction !== ''"
                    @click="runAction('cancel')"
                    >Cancel count</Button
                >
            </div>
        </div>

        <div
            v-if="errors.session || errors.counted_qty || errors.review_status"
            role="alert"
            class="rounded-lg border border-status-danger/30 bg-status-danger/10 p-3 text-sm wrap-break-word text-status-danger"
        >
            {{ errors.session || errors.counted_qty || errors.review_status }}
        </div>

        <section
            aria-label="Count summary"
            class="grid grid-cols-1 gap-3 min-[360px]:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 xl:gap-4"
        >
            <div class="prism-panel p-4">
                <p class="text-xs text-muted-foreground">Status</p>
                <p class="mt-1 font-semibold wrap-break-word">
                    {{ statusLabel(session.status) }}
                </p>
            </div>
            <div class="prism-panel p-4">
                <p class="text-xs text-muted-foreground">Count date</p>
                <p class="mt-1 font-semibold tabular-nums">
                    {{ formatDisplayDate(session.counting_date) }}
                </p>
            </div>
            <div class="prism-panel p-4">
                <p class="text-xs text-muted-foreground">Assigned to</p>
                <p class="mt-1 font-semibold wrap-break-word">
                    {{ session.assigned_user.name }}
                </p>
            </div>
            <div class="prism-panel p-4">
                <p class="text-xs text-muted-foreground">Location</p>
                <p class="mt-1 font-semibold wrap-break-word">
                    {{ session.location?.name ?? 'Not specified' }}
                </p>
            </div>
            <div class="prism-panel p-4 min-[360px]:col-span-2 xl:col-span-1">
                <p class="text-xs text-muted-foreground">Date started</p>
                <p class="mt-1 font-semibold tabular-nums">
                    {{ formatDateTime(session.snapshot_at) }}
                </p>
            </div>
        </section>

        <section aria-labelledby="count-lines-title" class="min-w-0 space-y-4">
            <div class="prism-panel prism-panel-body grid grid-cols-1 gap-3">
                <label for="count-identifier-search" class="text-sm font-medium"
                    >Search items in this count</label
                >
                <div class="prism-toolbar">
                    <Input
                        id="count-identifier-search"
                        v-model="identifierSearch"
                        type="search"
                        placeholder="Search by name, product code, asset tag, or batch number"
                        class="rounded-lg sm:min-w-64 sm:flex-1"
                    />
                    <div class="prism-actions max-sm:[&_button]:w-full">
                        <QrScannerDialog
                            button-label="Scan QR code"
                            title="Find an item by QR code"
                            @scanned="identifierSearch = $event"
                        />
                        <OcrAssistButton
                            label="Scan text from label"
                            title="Scan text from label"
                            description="Check the asset tag, product code, or batch number we scanned. We'll only search items in this count. Scanning text does not count items for you."
                            field-label="Asset tag, product code, or batch number"
                            submit-label="Find item"
                            help="Find the matching item, then enter the quantity you counted. Scanning text never changes saved quantities."
                            @reviewed="identifierSearch = $event"
                        />
                        <Button
                            v-if="identifierSearch"
                            type="button"
                            variant="outline"
                            @click="identifierSearch = ''"
                            >Clear search</Button
                        >
                    </div>
                </div>
                <p
                    role="status"
                    class="text-sm text-muted-foreground tabular-nums"
                >
                    {{
                        identifierSearch && !visibleLines.length
                            ? 'No matching items in this count. Try a different search or clear it.'
                            : `Showing ${visibleLines.length} ${visibleLines.length === 1 ? 'item' : 'items'}. Quantities you saved earlier are kept.`
                    }}
                </p>
            </div>
            <div>
                <h2 id="count-lines-title" class="prism-section-title">
                    Items to count
                </h2>
                <p class="max-w-3xl text-sm text-muted-foreground">
                    “At start” is the stock recorded when this count began.
                    “Expected” also includes stock received or released before
                    each item was counted.
                </p>
            </div>
            <article
                v-for="line in visibleLines"
                :key="line.id"
                class="prism-panel prism-panel-body"
            >
                <div
                    class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between xl:gap-6"
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="min-w-0 font-semibold wrap-break-word">
                                {{
                                    line.product?.name ?? 'Product unavailable'
                                }}
                            </h3>
                            <span
                                class="max-w-full rounded-lg bg-muted px-2 py-0.5 font-mono text-xs leading-5 wrap-anywhere"
                                >{{
                                    line.asset?.tag_code ??
                                    line.stock_lot?.reference_no ??
                                    'No batch number'
                                }}</span
                            >
                            <span
                                class="prism-pill border-border bg-muted text-foreground"
                                >{{
                                    line.asset ? 'Asset' : 'Supply batch'
                                }}</span
                            >
                        </div>
                        <p
                            class="mt-1 text-sm wrap-break-word text-muted-foreground"
                        >
                            Product code: {{ line.product?.sku ?? 'Unavailable'
                            }}<template v-if="line.stock_lot?.expires_at">
                                · Expiry date:
                                {{
                                    formatDisplayDate(line.stock_lot.expires_at)
                                }}</template
                            >
                        </p>
                    </div>
                    <dl
                        class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-lg bg-muted/40 p-3 text-sm sm:grid-cols-4 xl:w-[28rem] xl:shrink-0"
                    >
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-foreground">
                                At start
                            </dt>
                            <dd class="font-mono font-semibold tabular-nums">
                                {{ line.expected_qty_snapshot }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-foreground">
                                Expected
                            </dt>
                            <dd class="font-mono font-semibold tabular-nums">
                                {{ line.expected_qty_at_count ?? '—' }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-foreground">
                                Counted
                            </dt>
                            <dd class="font-mono font-semibold tabular-nums">
                                {{ line.counted_qty ?? '—' }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-foreground">
                                Difference
                            </dt>
                            <dd
                                class="font-mono font-semibold tabular-nums"
                                :class="varianceClass(line.variance_qty)"
                            >
                                {{
                                    line.variance_qty === null
                                        ? '—'
                                        : line.variance_qty > 0
                                          ? `+${line.variance_qty}`
                                          : line.variance_qty
                                }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <form
                    v-if="editable"
                    class="mt-4 grid grid-cols-1 gap-3 border-t border-border pt-4 sm:grid-cols-[11rem_minmax(0,1fr)] sm:items-end lg:grid-cols-[11rem_minmax(0,1fr)_auto]"
                    @submit.prevent="saveCount(line)"
                >
                    <div
                        v-if="
                            draftObservationVersions[line.id] !==
                            props.observationVersions[line.id]
                        "
                        class="text-sm sm:col-span-full"
                        role="status"
                    >
                        This line changed in another session. Load the saved
                        count before saving a new observation.
                        <Button
                            type="button"
                            variant="outline"
                            @click="loadSavedCount(line)"
                        >
                            Load saved count
                        </Button>
                    </div>
                    <label
                        class="grid min-w-0 grid-cols-1 gap-1.5 text-sm font-medium"
                        >Counted quantity
                        <Input
                            v-model="countValues[line.id]"
                            type="number"
                            min="0"
                            :max="line.asset ? 1 : undefined"
                            required
                            inputmode="numeric"
                            :placeholder="
                                line.asset ? '1 present, 0 missing' : undefined
                            "
                            class="rounded-lg font-normal tabular-nums"
                        />
                    </label>
                    <label
                        class="grid min-w-0 grid-cols-1 gap-1.5 text-sm font-medium"
                        >Notes (optional)
                        <Input
                            v-model="countNotes[line.id]"
                            type="text"
                            placeholder="Add a note about this item"
                            class="rounded-lg font-normal"
                        />
                    </label>
                    <Button
                        type="submit"
                        :disabled="
                            busyLine === line.id ||
                            draftObservationVersions[line.id] !==
                                props.observationVersions[line.id]
                        "
                        class="sm:col-span-2 sm:justify-self-end lg:col-span-1"
                        >{{
                            busyLine === line.id ? 'Saving…' : 'Save count'
                        }}</Button
                    >
                </form>

                <div
                    v-else
                    class="mt-4 flex flex-col gap-4 border-t border-border pt-4 xl:flex-row xl:items-end xl:justify-between xl:gap-6"
                >
                    <div
                        class="min-w-0 space-y-1 text-sm wrap-break-word xl:flex-1"
                    >
                        <p>
                            <span class="text-muted-foreground"
                                >Counted by:</span
                            >
                            {{ line.counted_by?.name ?? 'Not recorded' }}
                        </p>
                        <p>
                            <span class="text-muted-foreground">Review:</span>
                            {{ statusLabel(line.review_status)
                            }}<template v-if="line.reviewed_by">
                                by {{ line.reviewed_by.name }}</template
                            >
                        </p>
                        <p
                            v-if="line.adjustment_movement"
                            class="text-status-success tabular-nums"
                        >
                            Applied
                            {{
                                line.adjustment_movement.qty_delta > 0
                                    ? '+'
                                    : ''
                            }}{{ line.adjustment_movement.qty_delta }}
                            {{
                                Math.abs(line.adjustment_movement.qty_delta) ===
                                1
                                    ? 'unit'
                                    : 'units'
                            }}
                            ({{ line.adjustment_movement.qty_before }} →
                            {{ line.adjustment_movement.qty_after }}).
                        </p>
                    </div>
                    <form
                        v-if="
                            can.review && submitted && line.variance_qty !== 0
                        "
                        class="grid w-full min-w-0 grid-cols-1 gap-3 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end xl:max-w-3xl"
                        @submit.prevent
                    >
                        <label
                            class="grid min-w-0 grid-cols-1 gap-1.5 text-sm font-medium"
                            >Review notes (optional)
                            <Input
                                v-model="reviewNotes[line.id]"
                                type="text"
                                placeholder="Explain your decision"
                                class="rounded-lg font-normal"
                            />
                        </label>
                        <div class="prism-actions">
                            <Button
                                type="button"
                                :disabled="
                                    busyLine === line.id ||
                                    draftObservationVersions[line.id] !==
                                        props.observationVersions[line.id]
                                "
                                @click="reviewLine(line, 'approved')"
                                ><CheckCircle2
                                    aria-hidden="true"
                                />Approve</Button
                            >
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="
                                    busyLine === line.id ||
                                    draftObservationVersions[line.id] !==
                                        props.observationVersions[line.id]
                                "
                                @click="reviewLine(line, 'recount_requested')"
                                ><RotateCcw aria-hidden="true" />Request
                                recount</Button
                            >
                            <Button
                                type="button"
                                variant="destructive"
                                :disabled="
                                    busyLine === line.id ||
                                    draftObservationVersions[line.id] !==
                                        props.observationVersions[line.id]
                                "
                                @click="reviewLine(line, 'rejected')"
                                ><XCircle aria-hidden="true" />Reject</Button
                            >
                        </div>
                    </form>
                </div>
            </article>
        </section>

        <Dialog v-model:open="confirmActionDialog.open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ confirmActionDialog.title }}</DialogTitle>
                    <DialogDescription>{{
                        confirmActionDialog.description
                    }}</DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="busyAction !== ''"
                        @click="confirmActionDialog.open = false"
                    >
                        {{
                            confirmActionDialog.destructive
                                ? 'Keep count'
                                : 'Cancel'
                        }}
                    </Button>
                    <Button
                        type="button"
                        data-testid="confirm-count-action-button"
                        :variant="
                            confirmActionDialog.destructive
                                ? 'destructive'
                                : 'default'
                        "
                        :disabled="busyAction !== ''"
                        @click="executeConfirmedAction"
                    >
                        {{
                            busyAction !== ''
                                ? 'Saving…'
                                : confirmActionDialog.confirmLabel
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
