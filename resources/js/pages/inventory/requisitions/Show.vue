<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { AlertTriangle, CheckCircle2, XCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import RequisitionController from '@/actions/App/Http/Controllers/Inventory/RequisitionController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { statusLabel } from '@/lib/statusLabels';
import {
    index as requisitionsIndex,
    trash as requisitionsTrash,
} from '@/routes/inventory/requisitions';

type Line = {
    id: number;
    sku: string | null;
    name: string | null;
    variant: string | null;
    unit: string | null;
    type: string | null;
    qty_requested: number;
    qty_issued: number;
    qty_remaining: number;
};

type Person = { id: number; name: string };
type PositionSummary = {
    title: string;
    code: string;
    department: string | null;
};

const props = defineProps<{
    requisition: {
        id: number;
        status: string;
        created_at: string | null;
        notes: string | null;
        approved_at: string | null;
        issued_at: string | null;
        requested_ip_address: string | null;
        approved_ip_address: string | null;
        issued_ip_address: string | null;
        requester: Person | null;
        requester_position: PositionSummary | null;
        approver: Person | null;
        approver_position: PositionSummary | null;
        issuer: Person | null;
        issued_position: PositionSummary | null;
        lines: Line[];
    };
    can: { approve: boolean; reject: boolean; issue: boolean };
    isDeleted?: boolean;
}>();

const rejectDialogOpen = ref(false);
const approveDialogOpen = ref(false);

const workflowSteps = computed(() => {
    const currentStatus = requisitionStatus.value;

    return [
        {
            key: 'submitted',
            title: 'Submitted',
            completed: true,
            current: currentStatus === 'Submitted',
            timestamp: props.requisition.created_at,
            actor: props.requisition.requester?.name ?? 'Name unavailable',
            detail: props.requisition.requester_position?.title ?? null,
        },
        {
            key: 'approved',
            title: currentStatus === 'Rejected' ? 'Not approved' : 'Approved',
            completed: props.requisition.approved_at !== null,
            current: currentStatus === 'Approved',
            timestamp: props.requisition.approved_at,
            actor:
                props.requisition.approver?.name ??
                (currentStatus === 'Rejected'
                    ? 'This request was rejected'
                    : 'Waiting for approval'),
            detail: props.requisition.approver_position?.title ?? null,
        },
        {
            key: 'issued',
            title:
                currentStatus === 'Backordered' ||
                currentStatus === 'PartiallyIssued'
                    ? statusLabel(currentStatus)
                    : 'Released',
            completed: props.requisition.issued_at !== null,
            current:
                currentStatus === 'Issued' ||
                currentStatus === 'PartiallyIssued' ||
                currentStatus === 'Backordered',
            timestamp: props.requisition.issued_at,
            actor:
                props.requisition.issuer?.name ??
                (currentStatus === 'Rejected'
                    ? 'No items released'
                    : currentStatus === 'Backordered'
                      ? 'Remaining items will be released when stock arrives'
                      : 'Waiting for release'),
            detail: props.requisition.issued_position?.title ?? null,
        },
    ];
});

const requisitionStatus = computed(() => props.requisition.status);

const statusBadgeClass = computed(() => {
    switch (requisitionStatus.value) {
        case 'Submitted':
        case 'Backordered':
            return 'border-status-warning/25 bg-status-warning/10 text-status-warning';
        case 'Approved':
            return 'border-status-info/25 bg-status-info/10 text-status-info';
        case 'PartiallyIssued':
            return 'border-primary/25 bg-primary/10 text-primary';
        case 'Issued':
        case 'Closed':
            return 'border-status-success/25 bg-status-success/10 text-status-success';
        case 'Rejected':
            return 'border-status-danger/25 bg-status-danger/10 text-status-danger';
        default:
            return 'border-border bg-muted/60 text-muted-foreground';
    }
});

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    const date = new Date(iso);

    return date.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

defineOptions({
    name: 'RequisitionShowPage',
    layout: {
        breadcrumbs: [
            { title: 'Requests', href: requisitionsIndex() },
            { title: 'Details', href: requisitionsIndex() },
        ],
    },
});
</script>

<template>
    <Head :title="`Request #${requisition.id}`" />

    <div class="prism-page" data-testid="requisition-show-page">
        <div
            v-if="isDeleted"
            class="rounded-xl border border-status-danger/25 bg-status-danger/10 p-4"
        >
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <span
                        class="size-2 shrink-0 rounded-full bg-status-danger"
                    />
                    <span class="text-sm font-medium text-foreground"
                        >This request is in the trash.</span
                    >
                </div>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="requisitionsTrash.url()"
                        >View deleted requests</Link
                    >
                </Button>
            </div>
        </div>

        <div class="prism-page-header">
            <div class="flex min-w-0 flex-col gap-3 sm:flex-1 sm:basis-72">
                <Heading
                    variant="small"
                    :title="`Request #${requisition.id}`"
                    description="See what was requested, where it is in the process, and how much has been released."
                />
                <div
                    class="prism-pill"
                    :class="statusBadgeClass"
                    data-testid="requisition-status-value"
                >
                    {{ statusLabel(requisition.status) }}
                </div>
            </div>

            <div class="prism-actions">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="requisitionsIndex()">Back to requests</Link>
                </Button>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <div class="prism-panel prism-panel-body wrap-break-word">
                <div class="text-sm text-muted-foreground">Requested by</div>
                <div class="mt-1 font-medium">
                    {{ requisition.requester?.name ?? '—' }}
                </div>
                <div
                    v-if="requisition.requester_position"
                    class="text-sm text-muted-foreground"
                >
                    {{ requisition.requester_position.title
                    }}{{
                        requisition.requester_position.department
                            ? `, ${requisition.requester_position.department}`
                            : ''
                    }}
                </div>
            </div>
            <div class="prism-panel prism-panel-body wrap-break-word">
                <div class="text-sm text-muted-foreground">
                    Purpose or notes
                </div>
                <div class="mt-1 font-medium">
                    {{ requisition.notes ?? '—' }}
                </div>
            </div>
            <div class="prism-panel prism-panel-body wrap-break-word">
                <div class="text-sm text-muted-foreground">IP addresses</div>
                <div class="mt-1 space-y-1 text-sm tabular-nums">
                    <div>
                        Submitted:
                        {{ requisition.requested_ip_address ?? '—' }}
                    </div>
                    <div>
                        Approved:
                        {{ requisition.approved_ip_address ?? '—' }}
                    </div>
                    <div>
                        Released: {{ requisition.issued_ip_address ?? '—' }}
                    </div>
                </div>
            </div>
        </div>

        <div class="prism-panel prism-panel-body">
            <div
                class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between sm:gap-4"
            >
                <div class="min-w-0">
                    <h2 class="prism-section-title">Progress</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Follow this request from submission to release.
                    </p>
                </div>
                <div class="shrink-0 text-sm text-muted-foreground">
                    Current status:
                    <span class="font-medium text-foreground">{{
                        statusLabel(requisition.status)
                    }}</span>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                <div
                    v-for="step in workflowSteps"
                    :key="step.key"
                    class="min-w-0 rounded-xl border p-4 wrap-break-word"
                    :class="
                        step.completed
                            ? 'border-status-success/25 bg-status-success/5'
                            : step.current
                              ? 'border-status-warning/25 bg-status-warning/5'
                              : 'border-border bg-background/60'
                    "
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums"
                            :class="
                                step.completed
                                    ? 'bg-status-success text-background'
                                    : step.current
                                      ? 'bg-status-warning text-background'
                                      : 'bg-muted text-muted-foreground'
                            "
                        >
                            {{
                                step.completed
                                    ? '✓'
                                    : step.key === 'submitted'
                                      ? '1'
                                      : step.key === 'approved'
                                        ? '2'
                                        : '3'
                            }}
                        </span>
                        <div class="min-w-0">
                            <div class="font-medium">{{ step.title }}</div>
                            <div class="text-xs text-muted-foreground">
                                {{
                                    step.completed
                                        ? 'Completed'
                                        : step.current
                                          ? 'In progress'
                                          : 'Pending'
                                }}
                            </div>
                        </div>
                    </div>
                    <div class="mt-4 space-y-1 text-sm">
                        <div>{{ step.actor }}</div>
                        <div v-if="step.detail" class="text-muted-foreground">
                            {{ step.detail }}
                        </div>
                        <div class="text-muted-foreground tabular-nums">
                            {{ formatDateTime(step.timestamp) }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div class="prism-panel prism-panel-body wrap-break-word">
                <div class="text-sm text-muted-foreground">Approved by</div>
                <div class="mt-1 font-medium">
                    {{
                        requisition.approver?.name ??
                        (requisition.status === 'Rejected'
                            ? '—'
                            : 'Not approved yet')
                    }}
                </div>
                <div
                    v-if="requisition.approver_position"
                    class="text-sm text-muted-foreground"
                >
                    {{ requisition.approver_position.title
                    }}{{
                        requisition.approver_position.department
                            ? `, ${requisition.approver_position.department}`
                            : ''
                    }}
                </div>
            </div>
            <div class="prism-panel prism-panel-body wrap-break-word">
                <div class="text-sm text-muted-foreground">Released by</div>
                <div class="mt-1 font-medium">
                    {{
                        requisition.issuer?.name ??
                        (requisition.status === 'Rejected'
                            ? '—'
                            : 'Not released yet')
                    }}
                </div>
                <div
                    v-if="requisition.issued_position"
                    class="text-sm text-muted-foreground"
                >
                    {{ requisition.issued_position.title
                    }}{{
                        requisition.issued_position.department
                            ? `, ${requisition.issued_position.department}`
                            : ''
                    }}
                </div>
            </div>
            <div
                class="prism-panel prism-panel-body sm:col-span-2 lg:col-span-1"
            >
                <div class="text-sm text-muted-foreground">Dates</div>
                <div class="mt-1 space-y-1 text-sm tabular-nums">
                    <div>
                        Date approved:
                        {{ formatDateTime(requisition.approved_at) }}
                    </div>
                    <div>
                        Date released:
                        {{ formatDateTime(requisition.issued_at) }}
                    </div>
                </div>
            </div>
        </div>

        <div class="prism-panel prism-panel-body">
            <div class="mb-4">
                <h2 class="prism-section-title">Requested items</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    See the requested, released, and remaining quantity for each
                    item.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:hidden">
                <div
                    v-for="l in requisition.lines"
                    :key="l.id"
                    class="min-w-0 rounded-xl border border-border p-4 text-sm wrap-break-word"
                >
                    <div class="font-medium">{{ l.name ?? '—' }}</div>
                    <div class="mt-0.5 text-xs text-muted-foreground">
                        {{ l.sku ?? '—'
                        }}<template v-if="l.variant">
                            · {{ l.variant }}</template
                        >
                    </div>
                    <div class="mt-3 grid gap-2 tabular-nums">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-muted-foreground">Type</span>
                            <span>{{
                                l.type ? statusLabel(l.type) : '—'
                            }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-muted-foreground">Unit</span>
                            <span class="min-w-0 text-right">{{
                                l.unit ?? '—'
                            }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-muted-foreground">Requested</span>
                            <span>{{ l.qty_requested }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-muted-foreground">Released</span>
                            <span
                                :data-testid="`requisition-line-issued-mobile-${l.sku ?? l.id}`"
                                >{{ l.qty_issued }}</span
                            >
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-muted-foreground">Remaining</span>
                            <span>{{ l.qty_remaining }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="prism-table-scroll hidden rounded-lg md:block">
                <table class="min-w-[720px] text-sm">
                    <caption class="sr-only">
                        Requested, released, and remaining quantities for each
                        item
                    </caption>
                    <thead class="text-left">
                        <tr
                            class="border-b border-border [&>th]:px-3 [&>th]:py-2.5"
                        >
                            <th scope="col">Product code</th>
                            <th scope="col">Product</th>
                            <th scope="col">Type</th>
                            <th scope="col">Unit</th>
                            <th scope="col" class="text-right">Requested</th>
                            <th scope="col" class="text-right">Released</th>
                            <th scope="col" class="text-right">Remaining</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="l in requisition.lines"
                            :key="l.id"
                            class="border-b border-border [&>td]:px-3 [&>td]:py-3"
                        >
                            <td class="font-medium whitespace-nowrap">
                                {{ l.sku ?? '—' }}
                            </td>
                            <td>
                                <div>{{ l.name ?? '—' }}</div>
                                <div
                                    v-if="l.variant"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ l.variant }}
                                </div>
                            </td>
                            <td class="text-muted-foreground">
                                {{ l.type ? statusLabel(l.type) : '—' }}
                            </td>
                            <td class="text-muted-foreground">
                                {{ l.unit ?? '—' }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ l.qty_requested }}
                            </td>
                            <td
                                :data-testid="`requisition-line-issued-${l.sku ?? l.id}`"
                                class="text-right tabular-nums"
                            >
                                {{ l.qty_issued }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ l.qty_remaining }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Review and decision -->
        <div
            v-if="can.approve || can.reject"
            class="prism-panel overflow-hidden"
        >
            <div
                class="flex flex-col gap-2 border-b border-border bg-muted/20 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-6"
            >
                <div class="min-w-0">
                    <h2 class="prism-section-title">Review this request</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Approve this request so the items can be released, or
                        reject it and give a reason.
                    </p>
                </div>
                <span
                    class="prism-pill border-status-warning/25 bg-status-warning/10 text-status-warning"
                >
                    <span class="size-1.5 rounded-full bg-status-warning" />
                    Waiting for approval
                </span>
            </div>

            <div class="prism-panel-body">
                <Form
                    v-if="can.approve"
                    v-bind="RequisitionController.approve.form(requisition.id)"
                    :preserve-state="false"
                    v-slot="{ errors, processing }"
                    id="approve-requisition-form"
                    @success="approveDialogOpen = false"
                    class="space-y-4"
                >
                    <div class="grid max-w-3xl gap-2">
                        <Label for="approval-notes">
                            Approval notes (optional)
                        </Label>
                        <Input
                            id="approval-notes"
                            name="notes"
                            aria-label="Approval notes (optional)"
                            placeholder="Add instructions for the supply office"
                            :aria-invalid="Boolean(errors.notes)"
                            :aria-describedby="
                                errors.notes
                                    ? 'approval-notes-error'
                                    : undefined
                            "
                            @keydown.enter.prevent="approveDialogOpen = true"
                        />
                        <InputError
                            id="approval-notes-error"
                            :message="errors.notes"
                        />
                    </div>

                    <div
                        class="flex flex-col-reverse gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-end"
                    >
                        <Dialog
                            v-if="can.reject"
                            v-model:open="rejectDialogOpen"
                        >
                            <DialogTrigger as-child>
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="border-status-danger/40 text-status-danger hover:border-status-danger hover:bg-status-danger/10 hover:text-status-danger dark:border-status-danger/40 dark:hover:border-status-danger dark:hover:bg-status-danger/10"
                                    data-testid="reject-requisition-button"
                                >
                                    <XCircle
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    <span>Reject</span>
                                </Button>
                            </DialogTrigger>
                            <DialogContent class="sm:max-w-md">
                                <DialogHeader>
                                    <DialogTitle
                                        class="flex items-center gap-2 text-status-danger"
                                    >
                                        <AlertTriangle
                                            class="size-5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>Reject this request?</span>
                                    </DialogTitle>
                                    <DialogDescription class="wrap-break-word">
                                        This request will be stopped for good.
                                        <strong class="text-foreground">{{
                                            requisition.requester?.name ??
                                            'The person who made this request'
                                        }}</strong>
                                        will be notified and shown your reason.
                                    </DialogDescription>
                                </DialogHeader>

                                <Form
                                    v-bind="
                                        RequisitionController.reject.form(
                                            requisition.id,
                                        )
                                    "
                                    :preserve-state="false"
                                    v-slot="{
                                        errors: rejectErrors,
                                        processing: rejectProcessing,
                                    }"
                                    @success="rejectDialogOpen = false"
                                    class="grid min-w-0 grid-cols-1 gap-4"
                                >
                                    <div class="grid gap-2">
                                        <Label for="reject_notes">
                                            Reason for rejection
                                            <span
                                                class="text-status-danger"
                                                aria-hidden="true"
                                                >*</span
                                            >
                                        </Label>
                                        <textarea
                                            id="reject_notes"
                                            name="notes"
                                            rows="3"
                                            placeholder="For example: Not enough stock this month"
                                            required
                                            class="prism-field min-h-24 sm:min-h-24"
                                        />
                                        <InputError
                                            :message="rejectErrors.notes"
                                        />
                                    </div>

                                    <DialogFooter class="gap-2 sm:justify-end">
                                        <DialogClose as-child>
                                            <Button
                                                variant="outline"
                                                type="button"
                                            >
                                                Cancel
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            type="submit"
                                            :disabled="rejectProcessing"
                                            variant="destructive"
                                        >
                                            <XCircle
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            <span>{{
                                                rejectProcessing
                                                    ? 'Rejecting…'
                                                    : 'Reject'
                                            }}</span>
                                        </Button>
                                    </DialogFooter>
                                </Form>
                            </DialogContent>
                        </Dialog>

                        <Dialog v-model:open="approveDialogOpen">
                            <DialogTrigger as-child>
                                <Button
                                    type="button"
                                    :disabled="processing"
                                    data-test="approve-requisition-button"
                                    data-testid="approve-requisition-button"
                                >
                                    <CheckCircle2
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    <span>Approve</span>
                                </Button>
                            </DialogTrigger>
                            <DialogContent class="sm:max-w-md">
                                <DialogHeader>
                                    <DialogTitle
                                        class="flex items-center gap-2 text-primary"
                                    >
                                        <CheckCircle2
                                            class="size-5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>Approve this request?</span>
                                    </DialogTitle>
                                    <DialogDescription>
                                        The supply office will be able to
                                        release the requested items. Stock is
                                        deducted only when items are released.
                                    </DialogDescription>
                                </DialogHeader>
                                <DialogFooter class="gap-2 sm:justify-end">
                                    <DialogClose as-child>
                                        <Button variant="outline" type="button">
                                            Cancel
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        form="approve-requisition-form"
                                        :disabled="processing"
                                    >
                                        <CheckCircle2
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            processing
                                                ? 'Approving…'
                                                : 'Approve'
                                        }}</span>
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    </div>
                </Form>
            </div>
        </div>

        <Form
            v-if="can.issue"
            v-bind="RequisitionController.issue.form(requisition.id)"
            :preserve-state="false"
            v-slot="{ errors, processing }"
            class="grid min-w-0 grid-cols-1 gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)] xl:items-start"
        >
            <div class="prism-panel prism-panel-body grid grid-cols-1 gap-4">
                <div>
                    <h2 class="prism-section-title">Items to release</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Enter how many to release now. You can't release more
                        than the remaining quantity.
                    </p>
                </div>
                <div
                    v-for="(line, index) in requisition.lines"
                    :key="line.id"
                    class="grid min-w-0 grid-cols-1 gap-3 rounded-lg border border-border p-3 sm:p-4 md:grid-cols-[minmax(0,1fr)_9rem_8rem] md:items-center md:gap-4"
                >
                    <div class="min-w-0 wrap-break-word">
                        <div class="font-medium">
                            {{ line.name ?? line.sku ?? 'Item' }}
                        </div>
                        <div
                            class="mt-0.5 text-xs text-muted-foreground tabular-nums"
                        >
                            {{ line.sku ?? '—' }} · {{ line.qty_remaining }}
                            {{ line.unit ?? '' }}
                            remaining
                        </div>
                    </div>
                    <input
                        type="hidden"
                        :name="`lines[${index}][id]`"
                        :value="line.id"
                    />
                    <div class="grid min-w-0 gap-1.5">
                        <label class="text-xs font-medium text-muted-foreground"
                            >Release now</label
                        >
                        <Input
                            :name="`lines[${index}][qty_to_issue]`"
                            type="number"
                            min="0"
                            :max="line.qty_remaining"
                            inputmode="numeric"
                            class="tabular-nums"
                            :aria-label="`Quantity to release for ${line.name ?? line.sku ?? 'item'}`"
                            :default-value="line.qty_remaining"
                        />
                    </div>
                    <div class="text-xs text-muted-foreground tabular-nums">
                        Requested: {{ line.qty_requested }}<br />
                        Released: {{ line.qty_issued }}
                    </div>
                </div>
                <InputError :message="errors.lines" />
            </div>

            <div class="prism-panel prism-panel-body grid grid-cols-1 gap-4">
                <label class="flex min-h-11 items-start gap-3 sm:min-h-0">
                    <input
                        name="mark_as_backordered"
                        type="checkbox"
                        value="1"
                        class="mt-0.5 size-4 shrink-0 rounded border border-input accent-primary"
                    />
                    <span class="text-sm text-muted-foreground">
                        Mark any remaining quantity as waiting for stock so it
                        can be released later.
                    </span>
                </label>

                <div class="grid gap-2">
                    <label for="issue-notes" class="text-sm font-medium"
                        >Release notes (optional)</label
                    >
                    <Input
                        id="issue-notes"
                        name="notes"
                        placeholder="For example: Picked up today"
                    />
                    <InputError :message="errors.notes" />
                </div>
            </div>

            <Button
                type="submit"
                :disabled="processing"
                data-test="issue-requisition-button"
                data-testid="issue-requisition-button"
                class="w-full sm:w-auto sm:justify-self-end xl:col-span-2"
                >{{ processing ? 'Releasing…' : 'Release items' }}</Button
            >
        </Form>
    </div>
</template>
