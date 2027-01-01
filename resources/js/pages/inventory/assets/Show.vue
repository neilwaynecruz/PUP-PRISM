<script setup lang="ts">
import {
    Head,
    Link,
    router,
    setLayoutProps,
    useForm,
    usePage,
} from '@inertiajs/vue3';
import {
    Activity,
    ArrowLeft,
    CheckCircle2,
    Download,
    FileText,
    MapPin,
    RotateCcw,
    ShieldCheck,
    UserCheck,
    Wrench,
} from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';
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
} from '@/components/ui/dialog';
import { formatDisplayDate } from '@/lib/dateFormatting';
import { statusLabel } from '@/lib/statusLabels';
import {
    approve as approveLifecycle,
    reject as rejectLifecycle,
    store as storeLifecycle,
} from '@/routes/inventory/asset-lifecycle';
import {
    approve as approveTransfer,
    cancel as cancelTransfer,
    reject as rejectTransfer,
    store as storeTransfer,
} from '@/routes/inventory/asset-transfers';
import { index, returnMethod, show } from '@/routes/inventory/assets';
import {
    destroy as destroyAttachment,
    download as downloadAttachment,
    store as storeAttachment,
} from '@/routes/inventory/attachments';
import {
    store as storeMaintenance,
    transition as transitionMaintenance,
} from '@/routes/inventory/maintenance';
import type { Auth } from '@/types';

type Person = { id: number; name: string };
type Location = {
    id: number;
    code: string;
    name: string;
    building?: string | null;
    room?: string | null;
};
type Position = {
    id: number;
    title: string;
    code: string;
    department: { name: string } | null;
};
type Maintenance = {
    id: number;
    maintenance_type: string;
    status: string;
    reported_issue: string;
    description: string | null;
    reported_date: string;
    scheduled_for: string | null;
    completed_at: string | null;
    service_provider: string | null;
    repair_cost: string | null;
    findings: string | null;
    reporter: Person;
    assignee: Person | null;
};
type Transfer = {
    id: number;
    status: string;
    reason: string;
    transfer_date: string;
    notes: string | null;
    from_location: Location | null;
    to_location: Location;
    initiator: Person;
    approver: Person | null;
};
type LifecycleEvent = {
    id: number;
    event_type: string;
    status: string;
    reason: string;
    method: string | null;
    supporting_reference: string | null;
    from_lifecycle_status: string | null;
    to_lifecycle_status: string | null;
    from_condition_status: string | null;
    to_condition_status: string | null;
    proposed_for: string | null;
    occurred_at: string | null;
    initiator: Person;
    approver: Person | null;
};
type Attachment = {
    id: number;
    title: string;
    category: string;
    description: string | null;
    original_name: string;
    mime_type: string;
    size: number;
    created_at: string;
    uploaded_by: number;
    uploader: Person;
};
type MaintenanceDetails = {
    assigned_to: string;
    service_provider: string;
    scheduled_for: string;
    repair_cost: string;
    findings: string;
    notes: string;
};
type Asset = {
    id: number;
    tag_code: string;
    serial_number: string | null;
    status: string;
    lifecycle_status: string;
    condition_status: string;
    acquisition_date: string | null;
    acquisition_cost: number | string | null;
    warranty_expires_at: string | null;
    installed_at: string | null;
    maintenance_interval_days: number | null;
    product: { name: string; sku: string } | null;
    position: (Position & { department: { name: string } | null }) | null;
    current_location: Location | null;
    maintenances: Maintenance[];
    transfers: Transfer[];
    lifecycle_events: LifecycleEvent[];
    attachments: Attachment[];
};

const props = defineProps<{
    asset: Asset;
    locations: Location[];
    positions: Position[];
    users: Person[];
    can: {
        createMaintenance: boolean;
        createTransfer: boolean;
        createLifecycle: boolean;
        returnAsset?: boolean;
    };
}>();
defineOptions({
    name: 'InventoryAssetShowPage',
});

watch(
    () => [props.asset.id, props.asset.tag_code] as const,
    ([id, tagCode]) => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Assets', href: index() },
                { title: tagCode || 'Details', href: show(id) },
            ],
        });
    },
    { immediate: true },
);

const page = usePage();
const auth = computed(() => page.props.auth as Auth);
const isAdmin = computed(() => auth.value.roles.includes('Admin'));
const pendingActions = ref<string[]>([]);
const maintenanceDetails = reactive<Record<number, MaintenanceDetails>>({});
const maintenanceBaselines = reactive<
    Record<number, { status: string; details: string }>
>({});

function loadMaintenanceDetails(record: Maintenance): void {
    const details: MaintenanceDetails = {
        assigned_to: record.assignee?.id ? String(record.assignee.id) : '',
        service_provider: record.service_provider ?? '',
        scheduled_for: record.scheduled_for ?? '',
        repair_cost: record.repair_cost ?? '',
        findings: record.findings ?? '',
        notes: '',
    };
    maintenanceDetails[record.id] = details;
    maintenanceBaselines[record.id] = {
        status: record.status,
        details: JSON.stringify(details),
    };
}

function maintenanceChanged(record: Maintenance): boolean {
    return maintenanceBaselines[record.id]?.status !== record.status;
}

watch(
    () => props.asset.maintenances,
    (records) => {
        const activeIds = new Set(records.map((record) => record.id));

        for (const existingId of Object.keys(maintenanceDetails)) {
            if (!activeIds.has(Number(existingId))) {
                delete maintenanceDetails[Number(existingId)];
                delete maintenanceBaselines[Number(existingId)];
            }
        }

        for (const record of records) {
            if (
                !maintenanceBaselines[record.id] ||
                maintenanceBaselines[record.id].details ===
                    JSON.stringify(maintenanceDetails[record.id])
            ) {
                loadMaintenanceDetails(record);
            }
        }
    },
    { immediate: true },
);
const lifecycleOptions = computed(() => {
    if (props.asset.lifecycle_status === 'active') {
        return [
            { value: 'condition_change', label: 'Condition change' },
            { value: 'retirement', label: 'Retirement' },
        ];
    }

    if (props.asset.lifecycle_status === 'retired') {
        return [{ value: 'disposal', label: 'Disposal' }];
    }

    return [];
});

function todayInManila(): string {
    const parts = new Intl.DateTimeFormat('en-US', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        timeZone: 'Asia/Manila',
    }).formatToParts();
    const values = Object.fromEntries(
        parts.map((part) => [part.type, part.value]),
    );

    return `${values.year}-${values.month}-${values.day}`;
}

const maintenanceForm = useForm({
    asset_id: props.asset.id,
    maintenance_type: 'inspection',
    reported_issue: '',
    description: '',
    reported_date: todayInManila(),
    assigned_to: '',
    service_provider: '',
    scheduled_for: '',
    repair_cost: '',
    notes: '',
});
const transferForm = useForm({
    asset_id: props.asset.id,
    to_location_id: '',
    to_position_id: '',
    reason: '',
    transfer_date: todayInManila(),
    notes: '',
});
const lifecycleForm = useForm({
    asset_id: props.asset.id,
    event_type:
        props.asset.lifecycle_status === 'retired'
            ? 'disposal'
            : 'condition_change',
    condition_status: '',
    reason: '',
    method: '',
    supporting_reference: '',
    proposed_for: '',
    notes: '',
});
const attachmentForm = useForm<{
    title: string;
    category: string;
    description: string;
    file: File | null;
}>({ title: '', category: 'other', description: '', file: null });

const returnDialogOpen = ref(false);
const returnForm = useForm({
    location_id: props.asset.current_location?.id
        ? String(props.asset.current_location.id)
        : '',
    condition_status: props.asset.condition_status || 'serviceable',
    notes: '',
});

function openReturnDialog(): void {
    returnForm.location_id = props.asset.current_location?.id
        ? String(props.asset.current_location.id)
        : '';
    returnForm.condition_status = props.asset.condition_status || 'serviceable';
    returnForm.notes = '';
    returnForm.clearErrors();
    returnDialogOpen.value = true;
}

function submitReturnToStock(): void {
    returnForm
        .transform((data) => ({
            location_id: data.location_id ? Number(data.location_id) : null,
            condition_status: data.condition_status || null,
            notes: data.notes.trim() || null,
        }))
        .post(returnMethod(props.asset.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                returnDialogOpen.value = false;
                returnForm.reset('notes');
            },
        });
}

function submitMaintenance(): void {
    maintenanceForm.post(storeMaintenance().url, {
        preserveScroll: true,
        onSuccess: () =>
            maintenanceForm.reset('reported_issue', 'description', 'notes'),
    });
}
function submitTransfer(): void {
    transferForm.post(storeTransfer().url, {
        preserveScroll: true,
        onSuccess: () =>
            transferForm.reset(
                'to_location_id',
                'to_position_id',
                'reason',
                'notes',
            ),
    });
}
function submitLifecycle(): void {
    lifecycleForm.post(storeLifecycle().url, {
        preserveScroll: true,
        onSuccess: () =>
            lifecycleForm.reset(
                'condition_status',
                'reason',
                'method',
                'supporting_reference',
                'proposed_for',
                'notes',
            ),
    });
}
function submitAttachment(): void {
    attachmentForm.post(storeAttachment(['asset', props.asset.id]).url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => attachmentForm.reset(),
    });
}

function setFile(event: Event): void {
    attachmentForm.file = (event.target as HTMLInputElement).files?.[0] ?? null;
}
function label(value: string | null): string {
    return value ? statusLabel(value) : 'Not specified';
}
function formatCurrency(value: number | string | null): string {
    if (value === null || value === '') {
        return 'Not recorded';
    }

    const numeric = Number(value);

    if (!Number.isFinite(numeric)) {
        return 'Not recorded';
    }

    return `₱${numeric.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
type AssetConfirmAction = {
    actionKey: string;
    title: string;
    description: string;
    confirmLabel: string;
    destructive: boolean;
    onConfirm: () => void;
};

const confirmActionDialog = ref<{
    open: boolean;
    actionKey: string;
    title: string;
    description: string;
    confirmLabel: string;
    destructive: boolean;
    onConfirm: (() => void) | null;
}>({
    open: false,
    actionKey: '',
    title: '',
    description: '',
    confirmLabel: 'Confirm',
    destructive: false,
    onConfirm: null,
});

function openAssetConfirmDialog(config: AssetConfirmAction): void {
    if (
        config.actionKey !== '' &&
        pendingActions.value.includes(config.actionKey)
    ) {
        return;
    }

    confirmActionDialog.value = {
        open: true,
        ...config,
    };
}

function executeAssetConfirmedAction(): void {
    const callback = confirmActionDialog.value.onConfirm;
    confirmActionDialog.value.open = false;
    confirmActionDialog.value.onConfirm = null;
    callback?.();
}

const maintenanceTransitions: Record<
    string,
    { title: string; description: string; confirmLabel: string }
> = {
    scheduled: {
        title: 'Schedule this maintenance?',
        description:
            'This maintenance will be marked as scheduled for the date you chose.',
        confirmLabel: 'Schedule',
    },
    in_progress: {
        title: 'Start this maintenance work?',
        description:
            'The asset will be marked as unusable while the work is in progress.',
        confirmLabel: 'Start work',
    },
    completed: {
        title: 'Mark this maintenance as completed?',
        description:
            'This closes the maintenance record and returns an active asset to usable condition.',
        confirmLabel: 'Mark as completed',
    },
    cancelled: {
        title: 'Cancel this maintenance?',
        description:
            'This closes the maintenance record. You will need a new request to do this work later.',
        confirmLabel: 'Cancel maintenance',
    },
};

function transitionMaintenanceStatus(
    record: Maintenance,
    status: string,
): void {
    if (maintenanceChanged(record)) {
        return;
    }

    const actionKey = `maintenance-${record.id}`;

    openAssetConfirmDialog({
        actionKey,
        ...(maintenanceTransitions[status] ?? {
            title: `Mark this maintenance as ${label(status).toLowerCase()}?`,
            description: 'The status of this maintenance record will change.',
            confirmLabel: 'Update status',
        }),
        destructive: status === 'cancelled',
        onConfirm: () => {
            pendingActions.value.push(actionKey);
            router.put(
                transitionMaintenance(record.id).url,
                {
                    status,
                    expected_status: record.status,
                    ...maintenanceDetails[record.id],
                },
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        const saved = props.asset.maintenances.find(
                            (item) => item.id === record.id,
                        );

                        if (saved) {
                            loadMaintenanceDetails(saved);
                        }
                    },
                    onFinish: () => {
                        pendingActions.value = pendingActions.value.filter(
                            (key) => key !== actionKey,
                        );
                    },
                },
            );
        },
    });
}
function reviewTransfer(record: Transfer, action: 'approve' | 'reject'): void {
    const actionKey = `transfer-${record.id}`;

    openAssetConfirmDialog({
        actionKey,
        title:
            action === 'approve'
                ? 'Approve this transfer?'
                : 'Reject this transfer?',
        description:
            action === 'approve'
                ? `The asset will be moved to ${record.to_location.name}.`
                : 'The asset will stay in its current location.',
        confirmLabel: action === 'approve' ? 'Approve' : 'Reject',
        destructive: action === 'reject',
        onConfirm: () => {
            pendingActions.value.push(actionKey);
            router.post(
                (action === 'approve'
                    ? approveTransfer(record.id)
                    : rejectTransfer(record.id)
                ).url,
                {},
                {
                    preserveScroll: true,
                    onFinish: () => {
                        pendingActions.value = pendingActions.value.filter(
                            (key) => key !== actionKey,
                        );
                    },
                },
            );
        },
    });
}
function cancelPendingTransfer(record: Transfer): void {
    const actionKey = `transfer-${record.id}`;

    openAssetConfirmDialog({
        actionKey,
        title: 'Cancel this transfer?',
        description:
            'The request will be withdrawn and the asset will stay in its current location.',
        confirmLabel: 'Cancel transfer',
        destructive: true,
        onConfirm: () => {
            pendingActions.value.push(actionKey);
            router.post(
                cancelTransfer(record.id).url,
                {},
                {
                    preserveScroll: true,
                    onFinish: () => {
                        pendingActions.value = pendingActions.value.filter(
                            (key) => key !== actionKey,
                        );
                    },
                },
            );
        },
    });
}
function reviewLifecycle(
    record: LifecycleEvent,
    action: 'approve' | 'reject',
): void {
    const actionKey = `lifecycle-${record.id}`;

    openAssetConfirmDialog({
        actionKey,
        title:
            action === 'approve'
                ? 'Approve this change?'
                : 'Reject this change?',
        description:
            action === 'approve'
                ? 'The requested change will be applied to this asset right away.'
                : "The asset's condition and service status will stay the same.",
        confirmLabel: action === 'approve' ? 'Approve' : 'Reject',
        destructive: action === 'reject',
        onConfirm: () => {
            pendingActions.value.push(actionKey);
            router.post(
                (action === 'approve'
                    ? approveLifecycle(record.id)
                    : rejectLifecycle(record.id)
                ).url,
                {},
                {
                    preserveScroll: true,
                    onFinish: () => {
                        pendingActions.value = pendingActions.value.filter(
                            (key) => key !== actionKey,
                        );
                    },
                },
            );
        },
    });
}
function removeAttachment(record: Attachment): void {
    openAssetConfirmDialog({
        actionKey: `attachment-${record.id}`,
        title: 'Remove this document?',
        description: `“${record.title}” will no longer be available on this page.`,
        confirmLabel: 'Remove',
        destructive: true,
        onConfirm: () => {
            router.delete(destroyAttachment(record.id).url, {
                preserveScroll: true,
            });
        },
    });
}
</script>

<template>
    <Head :title="`Asset ${asset.tag_code}`" />
    <div class="prism-page">
        <div class="prism-page-header">
            <div class="min-w-0 wrap-break-word">
                <Link
                    :href="index()"
                    class="mb-2 inline-flex min-h-11 items-center gap-2 text-sm text-muted-foreground hover:text-foreground sm:min-h-9"
                    ><ArrowLeft aria-hidden="true" class="h-4 w-4" />Back to
                    assets</Link
                ><Heading
                    variant="small"
                    :title="asset.tag_code"
                    :description="
                        asset.product
                            ? `${asset.product.name} · ${asset.product.sku}`
                            : 'Product unavailable'
                    "
                />
            </div>

            <Button
                v-if="can.returnAsset && asset.status === 'Checked_Out'"
                type="button"
                variant="outline"
                data-testid="return-asset-button"
                class="shrink-0"
                @click="openReturnDialog"
            >
                <RotateCcw aria-hidden="true" class="h-4 w-4" />
                Return to stock
            </Button>
        </div>

        <Dialog v-model:open="returnDialogOpen">
            <DialogContent class="grid-cols-1 p-4 sm:p-6">
                <DialogHeader class="min-w-0 pr-10">
                    <DialogTitle class="leading-snug"
                        >Return this asset to stock?</DialogTitle
                    >
                    <DialogDescription class="wrap-break-word">
                        The person responsible for
                        <strong>{{ asset.tag_code }}</strong> will no longer be
                        assigned to it.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="return-asset-form"
                    class="grid min-w-0 grid-cols-1 gap-4"
                    @submit.prevent="submitReturnToStock"
                >
                    <label class="grid min-w-0 gap-1.5 text-sm font-medium">
                        <span>Storage location</span>
                        <select
                            v-model="returnForm.location_id"
                            data-testid="return-asset-location"
                            class="prism-field"
                        >
                            <option value="">Keep current location</option>
                            <option
                                v-for="location in locations"
                                :key="location.id"
                                :value="String(location.id)"
                            >
                                {{ location.name }} ({{ location.code }})
                            </option>
                        </select>
                        <InputError :message="returnForm.errors.location_id" />
                    </label>

                    <label class="grid min-w-0 gap-1.5 text-sm font-medium">
                        <span>Condition</span>
                        <select
                            v-model="returnForm.condition_status"
                            data-testid="return-asset-condition"
                            class="prism-field"
                        >
                            <option value="serviceable">Usable</option>
                            <option value="unserviceable">Unusable</option>
                            <option value="damaged">Damaged</option>
                        </select>
                        <InputError
                            :message="returnForm.errors.condition_status"
                        />
                    </label>

                    <label class="grid min-w-0 gap-1.5 text-sm font-medium">
                        <span>Notes (optional)</span>
                        <textarea
                            v-model="returnForm.notes"
                            rows="3"
                            placeholder="Add any notes about the condition of the asset"
                            data-testid="return-asset-notes"
                            class="prism-field font-normal"
                        />
                        <InputError :message="returnForm.errors.notes" />
                        <InputError
                            :message="
                                (
                                    returnForm.errors as Record<
                                        string,
                                        string | undefined
                                    >
                                ).return
                            "
                        />
                    </label>
                </form>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        form="return-asset-form"
                        data-testid="confirm-return-asset-button"
                        :disabled="returnForm.processing"
                    >
                        {{
                            returnForm.processing
                                ? 'Returning…'
                                : 'Return to stock'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <section
            aria-label="Asset summary"
            class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3 xl:grid-cols-5 [&>*:last-child]:col-span-2 xl:[&>*:last-child]:col-span-1"
        >
            <div class="prism-panel p-4">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-medium text-muted-foreground">
                        Availability
                    </p>
                    <Activity
                        aria-hidden="true"
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                </div>
                <p
                    class="mt-2 text-base font-semibold wrap-break-word text-foreground"
                >
                    {{ label(asset.status) }}
                </p>
            </div>
            <div class="prism-panel p-4">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-medium text-muted-foreground">
                        Condition
                    </p>
                    <CheckCircle2
                        aria-hidden="true"
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                </div>
                <p
                    class="mt-2 text-base font-semibold wrap-break-word text-foreground"
                >
                    {{ label(asset.condition_status) }}
                </p>
            </div>
            <div class="prism-panel p-4">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-medium text-muted-foreground">
                        Service status
                    </p>
                    <ShieldCheck
                        aria-hidden="true"
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                </div>
                <p
                    class="mt-2 text-base font-semibold wrap-break-word text-foreground"
                >
                    {{ label(asset.lifecycle_status) }}
                </p>
            </div>
            <div class="prism-panel p-4">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-medium text-muted-foreground">
                        Location
                    </p>
                    <MapPin
                        aria-hidden="true"
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                </div>
                <p
                    class="mt-2 text-base font-semibold wrap-break-word text-foreground"
                    :title="asset.current_location?.name ?? 'Not recorded'"
                >
                    {{ asset.current_location?.name ?? 'Not recorded' }}
                </p>
            </div>
            <div class="prism-panel p-4">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-medium text-muted-foreground">
                        Assigned to
                    </p>
                    <UserCheck
                        aria-hidden="true"
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                </div>
                <p
                    class="mt-2 text-base font-semibold wrap-break-word text-foreground"
                    :title="asset.position?.title ?? 'No one assigned'"
                >
                    {{ asset.position?.title ?? 'No one assigned' }}
                </p>
            </div>
        </section>

        <section
            aria-label="Purchase and service details"
            class="prism-panel prism-panel-body"
        >
            <dl
                class="grid grid-cols-2 gap-4 text-sm lg:grid-cols-3 xl:grid-cols-5 [&>*:last-child]:col-span-2 xl:[&>*:last-child]:col-span-1"
            >
                <div>
                    <dt class="mt-1 text-sm text-muted-foreground">
                        Serial number
                    </dt>
                    <dd
                        class="mt-1 font-medium wrap-break-word text-foreground tabular-nums"
                    >
                        {{ asset.serial_number ?? 'Not recorded' }}
                    </dd>
                </div>
                <div>
                    <dt class="mt-1 text-sm text-muted-foreground">
                        Date acquired
                    </dt>
                    <dd
                        class="mt-1 font-medium wrap-break-word text-foreground tabular-nums"
                    >
                        {{
                            formatDisplayDate(
                                asset.acquisition_date,
                                'Not recorded',
                            )
                        }}
                    </dd>
                </div>
                <div>
                    <dt class="mt-1 text-sm text-muted-foreground">Cost</dt>
                    <dd
                        class="mt-1 font-medium wrap-break-word text-foreground tabular-nums"
                    >
                        {{ formatCurrency(asset.acquisition_cost) }}
                    </dd>
                </div>
                <div>
                    <dt class="mt-1 text-sm text-muted-foreground">
                        Warranty expiry date
                    </dt>
                    <dd
                        class="mt-1 font-medium wrap-break-word text-foreground tabular-nums"
                    >
                        {{
                            formatDisplayDate(
                                asset.warranty_expires_at,
                                'Not recorded',
                            )
                        }}
                    </dd>
                </div>
                <div>
                    <dt class="mt-1 text-sm text-muted-foreground">
                        Maintenance schedule
                    </dt>
                    <dd
                        class="mt-1 font-medium wrap-break-word text-foreground tabular-nums"
                    >
                        {{
                            asset.maintenance_interval_days
                                ? `Every ${asset.maintenance_interval_days} days`
                                : 'As needed'
                        }}
                    </dd>
                </div>
            </dl>
        </section>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <section
                class="min-w-0 space-y-4 xl:col-span-2"
                aria-labelledby="maintenance-title"
            >
                <div>
                    <h2
                        id="maintenance-title"
                        class="prism-section-title flex scroll-mt-20 items-center gap-2"
                    >
                        <Wrench
                            aria-hidden="true"
                            class="size-5 shrink-0 text-primary"
                        />Maintenance and repairs
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Record maintenance and repairs for this asset. Resolve
                        any existing bookings before work starts.
                    </p>
                </div>
                <details
                    v-if="
                        can.createMaintenance &&
                        asset.lifecycle_status === 'active'
                    "
                    class="prism-panel overflow-hidden"
                    open
                >
                    <summary
                        class="min-h-11 cursor-pointer px-4 py-3 text-sm font-medium transition hover:bg-muted/40 sm:px-6"
                    >
                        New maintenance request
                    </summary>
                    <form
                        class="prism-panel-body grid w-full min-w-0 grid-cols-1 gap-4 border-t border-border sm:grid-cols-2"
                        @submit.prevent="submitMaintenance"
                    >
                        <label
                            class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                        >
                            <span>Maintenance type</span>
                            <select
                                v-model="maintenanceForm.maintenance_type"
                                class="prism-field"
                            >
                                <option value="preventive">
                                    Preventive maintenance
                                </option>
                                <option value="corrective">
                                    Corrective repair
                                </option>
                                <option value="inspection">Inspection</option>
                                <option value="repair">Repair</option>
                                <option value="other">Other</option>
                            </select>
                        </label>
                        <label
                            class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                        >
                            <span>Date reported</span>
                            <input
                                v-model="maintenanceForm.reported_date"
                                required
                                type="date"
                                class="prism-field"
                            />
                        </label>
                        <label
                            class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground sm:col-span-2"
                        >
                            <span>Issue or work needed</span>
                            <textarea
                                v-model="maintenanceForm.reported_issue"
                                required
                                rows="3"
                                placeholder="Describe the problem or the work needed"
                                class="prism-field"
                            />
                            <InputError
                                :message="
                                    maintenanceForm.errors.reported_issue ||
                                    maintenanceForm.errors.asset_id
                                "
                            />
                        </label>
                        <label
                            class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                        >
                            <span>Person doing the work (optional)</span>
                            <select
                                v-model="maintenanceForm.assigned_to"
                                class="prism-field"
                            >
                                <option value="">Assign later</option>
                                <option
                                    v-for="user in users"
                                    :key="user.id"
                                    :value="String(user.id)"
                                >
                                    {{ user.name }}
                                </option>
                            </select>
                        </label>
                        <label
                            class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                        >
                            <span>Scheduled date (optional)</span>
                            <input
                                v-model="maintenanceForm.scheduled_for"
                                type="date"
                                class="prism-field"
                            />
                        </label>
                        <div class="prism-actions sm:col-span-2 sm:justify-end">
                            <Button
                                type="submit"
                                :disabled="maintenanceForm.processing"
                            >
                                {{
                                    maintenanceForm.processing
                                        ? 'Submitting…'
                                        : 'Submit maintenance request'
                                }}
                            </Button>
                        </div>
                    </form>
                </details>
                <article
                    v-for="record in asset.maintenances"
                    :key="record.id"
                    class="prism-panel prism-panel-body"
                >
                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                    >
                        <div class="min-w-0 wrap-break-word">
                            <h3 class="font-semibold">
                                {{ label(record.maintenance_type) }}
                            </h3>
                            <p class="mt-1 text-sm">
                                {{ record.reported_issue }}
                            </p>
                            <p class="mt-2 text-xs text-muted-foreground">
                                Reported on
                                {{ formatDisplayDate(record.reported_date) }} by
                                {{ record.reporter.name
                                }}<template v-if="record.scheduled_for">
                                    · Scheduled for
                                    {{
                                        formatDisplayDate(record.scheduled_for)
                                    }}</template
                                >
                            </p>
                        </div>
                        <span
                            class="prism-pill border-border bg-muted text-foreground"
                            >{{ label(record.status) }}</span
                        >
                    </div>
                    <p
                        v-if="record.findings"
                        class="mt-4 rounded-lg bg-muted/50 p-3 text-sm wrap-break-word"
                    >
                        <strong>Findings:</strong> {{ record.findings }}
                    </p>
                    <details
                        v-if="
                            (maintenanceChanged(record) ||
                                [
                                    'reported',
                                    'scheduled',
                                    'in_progress',
                                ].includes(record.status)) &&
                            (isAdmin ||
                                auth.roles.includes('Property Custodian'))
                        "
                        class="mt-4 overflow-hidden rounded-lg border border-border bg-muted/20"
                    >
                        <summary
                            class="min-h-11 cursor-pointer px-4 py-3 text-sm font-medium text-foreground transition hover:bg-muted/40"
                        >
                            Service details
                        </summary>
                        <div
                            v-if="maintenanceChanged(record)"
                            role="status"
                            class="flex flex-wrap items-center gap-2 p-3 text-sm"
                        >
                            Maintenance changed in another session. Review the
                            saved details before updating the status. Your draft
                            is still shown below.
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="loadMaintenanceDetails(record)"
                            >
                                Load saved details
                            </Button>
                        </div>
                        <div
                            class="grid w-full min-w-0 grid-cols-1 gap-4 border-t border-border p-3 sm:grid-cols-2 sm:p-4"
                        >
                            <label
                                class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                            >
                                <span>Person doing the work</span>
                                <select
                                    v-model="
                                        maintenanceDetails[record.id]
                                            .assigned_to
                                    "
                                    class="prism-field"
                                >
                                    <option value="">Not assigned</option>
                                    <option
                                        v-for="user in users"
                                        :key="user.id"
                                        :value="String(user.id)"
                                    >
                                        {{ user.name }}
                                    </option>
                                </select>
                            </label>
                            <label
                                class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                            >
                                <span>Scheduled date</span>
                                <input
                                    v-model="
                                        maintenanceDetails[record.id]
                                            .scheduled_for
                                    "
                                    type="date"
                                    class="prism-field"
                                />
                            </label>
                            <label
                                class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                            >
                                <span>Service provider</span>
                                <input
                                    v-model="
                                        maintenanceDetails[record.id]
                                            .service_provider
                                    "
                                    placeholder="Campus team or outside provider"
                                    class="prism-field"
                                />
                            </label>
                            <label
                                class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                            >
                                <span>Repair cost (₱)</span>
                                <input
                                    v-model="
                                        maintenanceDetails[record.id]
                                            .repair_cost
                                    "
                                    min="0"
                                    step="0.01"
                                    type="number"
                                    placeholder="0.00"
                                    class="prism-field tabular-nums"
                                />
                            </label>
                            <label
                                class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground sm:col-span-2"
                            >
                                <span>Findings</span>
                                <textarea
                                    v-model="
                                        maintenanceDetails[record.id].findings
                                    "
                                    rows="2"
                                    placeholder="Describe what was found or repaired"
                                    class="prism-field"
                                />
                            </label>
                            <label
                                class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground sm:col-span-2"
                            >
                                <span>Notes</span>
                                <textarea
                                    v-model="
                                        maintenanceDetails[record.id].notes
                                    "
                                    rows="2"
                                    placeholder="Add details for the maintenance history"
                                    class="prism-field"
                                />
                            </label>
                            <p
                                class="text-xs text-muted-foreground sm:col-span-2"
                            >
                                These details are saved when you update the
                                status below.
                            </p>
                        </div>
                    </details>
                    <div
                        v-if="
                            ['reported', 'scheduled', 'in_progress'].includes(
                                record.status,
                            ) &&
                            (isAdmin ||
                                auth.roles.includes('Property Custodian'))
                        "
                        class="prism-actions mt-4"
                    >
                        <Button
                            v-if="record.status === 'reported'"
                            size="sm"
                            variant="outline"
                            :disabled="
                                pendingActions.includes(
                                    `maintenance-${record.id}`,
                                )
                            "
                            @click="
                                transitionMaintenanceStatus(record, 'scheduled')
                            "
                            >Schedule</Button
                        ><Button
                            v-if="
                                ['reported', 'scheduled'].includes(
                                    record.status,
                                )
                            "
                            size="sm"
                            :disabled="
                                pendingActions.includes(
                                    `maintenance-${record.id}`,
                                )
                            "
                            @click="
                                transitionMaintenanceStatus(
                                    record,
                                    'in_progress',
                                )
                            "
                            >Start work</Button
                        ><Button
                            v-if="record.status === 'in_progress'"
                            size="sm"
                            :disabled="
                                pendingActions.includes(
                                    `maintenance-${record.id}`,
                                )
                            "
                            @click="
                                transitionMaintenanceStatus(record, 'completed')
                            "
                            >Mark as completed</Button
                        ><Button
                            size="sm"
                            variant="destructive"
                            :disabled="
                                pendingActions.includes(
                                    `maintenance-${record.id}`,
                                )
                            "
                            @click="
                                transitionMaintenanceStatus(record, 'cancelled')
                            "
                            >Cancel maintenance</Button
                        >
                    </div>
                </article>
                <p
                    v-if="asset.maintenances.length === 0"
                    class="rounded-xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    <strong class="block font-semibold text-foreground"
                        >No maintenance records yet</strong
                    >
                    <span class="mt-1 block">{{
                        can.createMaintenance &&
                        asset.lifecycle_status === 'active'
                            ? 'Submit a maintenance request to record an inspection or repair.'
                            : 'Inspections and repairs for this asset will appear here.'
                    }}</span>
                </p>
            </section>

            <aside class="min-w-0 space-y-6">
                <section
                    class="min-w-0 space-y-4"
                    aria-labelledby="transfer-title"
                >
                    <div class="min-w-0">
                        <h2
                            id="transfer-title"
                            class="prism-section-title flex scroll-mt-20 items-center gap-2"
                        >
                            <MapPin
                                aria-hidden="true"
                                class="size-5 shrink-0 text-primary"
                            />Location transfers
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            A transfer only moves the asset to another location.
                            To change the person responsible, use Handover.
                        </p>
                    </div>
                    <form
                        v-if="
                            can.createTransfer &&
                            asset.lifecycle_status === 'active'
                        "
                        class="prism-panel prism-panel-body w-full"
                        @submit.prevent="submitTransfer"
                    >
                        <div
                            class="grid w-full min-w-0 grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-1"
                        >
                            <label
                                class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                            >
                                <span>New location</span>
                                <select
                                    v-model="transferForm.to_location_id"
                                    required
                                    class="prism-field"
                                >
                                    <option value="" disabled>
                                        Select a location
                                    </option>
                                    <option
                                        v-for="location in locations"
                                        :key="location.id"
                                        :value="String(location.id)"
                                    >
                                        {{ location.code }} —
                                        {{ location.name }}
                                    </option>
                                </select>
                                <InputError
                                    :message="
                                        transferForm.errors.to_location_id
                                    "
                                />
                            </label>
                            <label
                                class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                            >
                                <span>Reason</span>
                                <textarea
                                    v-model="transferForm.reason"
                                    required
                                    rows="2"
                                    placeholder="Why is this asset moving?"
                                    class="prism-field"
                                />
                            </label>
                            <label
                                class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                            >
                                <span>Transfer date</span>
                                <input
                                    v-model="transferForm.transfer_date"
                                    type="date"
                                    required
                                    class="prism-field"
                                />
                            </label>
                            <Button
                                type="submit"
                                class="w-full sm:col-span-2 xl:col-span-1"
                                :disabled="transferForm.processing"
                            >
                                {{
                                    transferForm.processing
                                        ? 'Submitting…'
                                        : 'Submit transfer request'
                                }}
                            </Button>
                        </div>
                    </form>
                    <article
                        v-for="record in asset.transfers"
                        :key="record.id"
                        class="prism-panel w-full p-4 text-sm"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <strong
                                class="min-w-0 leading-tight font-semibold wrap-break-word text-foreground"
                            >
                                {{
                                    record.from_location?.name ??
                                    'Unknown location'
                                }}
                                → {{ record.to_location.name }}
                            </strong>
                            <span
                                class="prism-pill border-border bg-muted text-foreground"
                            >
                                {{ label(record.status) }}
                            </span>
                        </div>
                        <p
                            class="mt-2 text-sm leading-relaxed wrap-break-word text-muted-foreground"
                        >
                            {{ record.reason }}
                        </p>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Requested by {{ record.initiator.name }} for
                            {{ formatDisplayDate(record.transfer_date) }}
                        </p>
                        <div
                            v-if="
                                record.status === 'pending' &&
                                (isAdmin ||
                                    record.initiator.id === auth.user.id)
                            "
                            class="prism-actions mt-4"
                        >
                            <Button
                                v-if="
                                    isAdmin &&
                                    record.initiator.id !== auth.user.id
                                "
                                size="sm"
                                :disabled="
                                    pendingActions.includes(
                                        `transfer-${record.id}`,
                                    )
                                "
                                @click="reviewTransfer(record, 'approve')"
                                >Approve</Button
                            ><Button
                                v-if="
                                    isAdmin &&
                                    record.initiator.id !== auth.user.id
                                "
                                size="sm"
                                variant="destructive"
                                :disabled="
                                    pendingActions.includes(
                                        `transfer-${record.id}`,
                                    )
                                "
                                @click="reviewTransfer(record, 'reject')"
                                >Reject</Button
                            ><Button
                                size="sm"
                                variant="outline"
                                :disabled="
                                    pendingActions.includes(
                                        `transfer-${record.id}`,
                                    )
                                "
                                @click="cancelPendingTransfer(record)"
                                >Cancel transfer</Button
                            >
                        </div>
                    </article>
                    <p
                        v-if="
                            asset.transfers.length === 0 &&
                            !(
                                can.createTransfer &&
                                asset.lifecycle_status === 'active'
                            )
                        "
                        class="rounded-xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted-foreground"
                    >
                        <strong class="block font-semibold text-foreground"
                            >No transfers yet</strong
                        >
                        <span class="mt-1 block"
                            >Moves to another location will appear here.</span
                        >
                    </p>
                </section>
            </aside>
        </div>

        <section class="min-w-0 space-y-4" aria-labelledby="lifecycle-title">
            <div>
                <h2
                    id="lifecycle-title"
                    class="prism-section-title flex scroll-mt-20 items-center gap-2"
                >
                    <ShieldCheck
                        aria-hidden="true"
                        class="size-5 shrink-0 text-primary"
                    />Service status and condition history
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Review past changes to this asset. New changes need approval
                    before they take effect.
                </p>
            </div>
            <details
                v-if="can.createLifecycle && lifecycleOptions.length > 0"
                class="prism-panel overflow-hidden"
            >
                <summary
                    class="min-h-11 cursor-pointer px-4 py-3 text-sm font-medium transition hover:bg-muted/40 sm:px-6"
                >
                    Request a change
                </summary>
                <form
                    class="prism-panel-body grid w-full min-w-0 grid-cols-1 gap-4 border-t border-border sm:grid-cols-2 lg:grid-cols-3"
                    @submit.prevent="submitLifecycle"
                >
                    <label
                        class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                    >
                        <span>Change type</span>
                        <select
                            v-model="lifecycleForm.event_type"
                            class="prism-field"
                        >
                            <option
                                v-for="option in lifecycleOptions"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </label>
                    <label
                        v-if="lifecycleForm.event_type === 'condition_change'"
                        class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                    >
                        <span>New condition</span>
                        <select
                            v-model="lifecycleForm.condition_status"
                            required
                            class="prism-field"
                        >
                            <option value="" disabled>
                                Select a condition
                            </option>
                            <option value="serviceable">Usable</option>
                            <option value="unserviceable">Unusable</option>
                            <option value="damaged">Damaged</option>
                        </select>
                    </label>
                    <label
                        class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                    >
                        <span>Proposed date (optional)</span>
                        <input
                            v-model="lifecycleForm.proposed_for"
                            type="date"
                            class="prism-field"
                        />
                    </label>
                    <label
                        v-if="
                            ['retirement', 'disposal'].includes(
                                lifecycleForm.event_type,
                            )
                        "
                        class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                    >
                        <span>Method (optional)</span>
                        <input
                            v-model="lifecycleForm.method"
                            placeholder="Example: Transfer to disposal committee"
                            class="prism-field"
                        />
                    </label>
                    <label
                        v-if="
                            ['retirement', 'disposal'].includes(
                                lifecycleForm.event_type,
                            )
                        "
                        class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground sm:col-span-2"
                    >
                        <span>Supporting document (optional)</span>
                        <input
                            v-model="lifecycleForm.supporting_reference"
                            placeholder="Document, resolution, or inspection report number"
                            class="prism-field"
                        />
                    </label>
                    <label
                        class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground sm:col-span-2 lg:col-span-3"
                    >
                        <span>Reason</span>
                        <textarea
                            v-model="lifecycleForm.reason"
                            required
                            rows="3"
                            placeholder="Explain why this change is needed"
                            class="prism-field"
                        />
                        <InputError
                            :message="
                                lifecycleForm.errors.event_type ||
                                lifecycleForm.errors.reason
                            "
                        />
                    </label>
                    <label
                        class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground sm:col-span-2 lg:col-span-3"
                    >
                        <span>Notes for the reviewer (optional)</span>
                        <textarea
                            v-model="lifecycleForm.notes"
                            rows="2"
                            placeholder="Add any details the reviewer should know"
                            class="prism-field"
                        />
                    </label>
                    <div
                        class="prism-actions sm:col-span-2 sm:justify-end lg:col-span-3"
                    >
                        <Button
                            type="submit"
                            :disabled="lifecycleForm.processing"
                        >
                            {{
                                lifecycleForm.processing
                                    ? 'Submitting…'
                                    : 'Submit for approval'
                            }}
                        </Button>
                    </div>
                </form>
            </details>
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <article
                    v-for="record in asset.lifecycle_events"
                    :key="record.id"
                    class="prism-panel p-4"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <h3 class="font-semibold text-foreground">
                                {{ label(record.event_type) }}
                            </h3>
                            <p
                                class="mt-1 text-sm wrap-break-word text-muted-foreground"
                            >
                                {{ record.reason }}
                            </p>
                        </div>
                        <span
                            class="prism-pill border-border bg-muted text-foreground"
                            >{{ label(record.status) }}</span
                        >
                    </div>
                    <p class="mt-3 text-xs text-muted-foreground">
                        Requested by {{ record.initiator.name
                        }}<template v-if="record.approver">
                            · Reviewed by {{ record.approver.name }}</template
                        >
                    </p>
                    <div
                        v-if="
                            isAdmin &&
                            record.status === 'pending' &&
                            record.initiator.id !== auth.user.id
                        "
                        class="prism-actions mt-4"
                    >
                        <Button
                            size="sm"
                            :disabled="
                                pendingActions.includes(
                                    `lifecycle-${record.id}`,
                                )
                            "
                            @click="reviewLifecycle(record, 'approve')"
                            >Approve</Button
                        ><Button
                            size="sm"
                            variant="destructive"
                            :disabled="
                                pendingActions.includes(
                                    `lifecycle-${record.id}`,
                                )
                            "
                            @click="reviewLifecycle(record, 'reject')"
                            >Reject</Button
                        >
                    </div>
                </article>
            </div>
            <p
                v-if="asset.lifecycle_events.length === 0"
                class="rounded-xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted-foreground"
            >
                <strong class="block font-semibold text-foreground"
                    >No history yet</strong
                >
                <span class="mt-1 block"
                    >Changes to this asset's condition or service status will
                    appear here.</span
                >
            </p>
        </section>

        <section class="min-w-0 space-y-4" aria-labelledby="documents-title">
            <div>
                <h2
                    id="documents-title"
                    class="prism-section-title flex scroll-mt-20 items-center gap-2"
                >
                    <FileText
                        aria-hidden="true"
                        class="size-5 shrink-0 text-primary"
                    />Supporting documents
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Keep receipts, reports, and other files for this asset. Only
                    authorized users signed in to PRISM can download them.
                </p>
            </div>
            <form
                class="prism-panel prism-panel-body grid w-full grid-cols-1 gap-4 sm:grid-cols-2 sm:items-end xl:grid-cols-4"
                enctype="multipart/form-data"
                @submit.prevent="submitAttachment"
            >
                <label
                    class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                >
                    <span>Document title</span>
                    <input
                        v-model="attachmentForm.title"
                        required
                        class="prism-field"
                    />
                </label>
                <label
                    class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                >
                    <span>Category</span>
                    <select
                        v-model="attachmentForm.category"
                        class="prism-field"
                    >
                        <option value="receipt">Receipt</option>
                        <option value="acknowledgment">Acknowledgment</option>
                        <option value="maintenance">Maintenance</option>
                        <option value="inspection">Inspection</option>
                        <option value="transfer">Transfer</option>
                        <option value="disposal">Disposal</option>
                        <option value="other">Other</option>
                    </select>
                </label>
                <label
                    class="grid w-full min-w-0 content-start gap-1.5 text-sm font-medium text-foreground"
                >
                    <span>File (up to 10 MB)</span>
                    <input
                        required
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                        class="prism-field py-1.5 text-sm file:mr-2 file:rounded-md file:border-0 file:bg-muted file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-foreground hover:file:bg-muted/80"
                        @change="setFile"
                    />
                    <InputError :message="attachmentForm.errors.file" />
                </label>
                <Button
                    type="submit"
                    class="w-full"
                    :disabled="attachmentForm.processing"
                >
                    {{
                        attachmentForm.processing
                            ? 'Uploading…'
                            : 'Upload document'
                    }}
                </Button>
            </form>
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <article
                    v-for="record in asset.attachments"
                    :key="record.id"
                    class="prism-panel flex flex-col justify-between gap-3 p-4 sm:flex-row sm:items-center"
                >
                    <div class="min-w-0">
                        <h3
                            class="truncate font-semibold text-foreground"
                            :title="record.title"
                        >
                            {{ record.title }}
                        </h3>
                        <p
                            class="truncate text-sm text-muted-foreground tabular-nums"
                            :title="record.original_name"
                        >
                            {{ record.original_name }} ·
                            {{ Math.ceil(record.size / 1024) }} KB
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Uploaded by {{ record.uploader.name }}
                        </p>
                    </div>
                    <div class="prism-actions shrink-0">
                        <Button size="sm" variant="outline" as-child
                            ><a :href="downloadAttachment(record.id).url"
                                ><Download
                                    aria-hidden="true"
                                    class="size-3.5"
                                />Download</a
                            ></Button
                        ><Button
                            v-if="
                                isAdmin || record.uploaded_by === auth.user.id
                            "
                            size="sm"
                            variant="destructive"
                            @click="removeAttachment(record)"
                            >Remove</Button
                        >
                    </div>
                </article>
            </div>
            <p
                v-if="asset.attachments.length === 0"
                class="rounded-xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted-foreground"
            >
                <strong class="block font-semibold text-foreground"
                    >No documents yet</strong
                >
                <span class="mt-1 block"
                    >Upload a file above to keep it with this asset.</span
                >
            </p>
        </section>

        <Dialog v-model:open="confirmActionDialog.open">
            <DialogContent class="grid-cols-1 p-4 sm:p-6">
                <DialogHeader class="min-w-0 pr-10">
                    <DialogTitle class="leading-snug">{{
                        confirmActionDialog.title
                    }}</DialogTitle>
                    <DialogDescription class="wrap-break-word">{{
                        confirmActionDialog.description
                    }}</DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="confirmActionDialog.open = false"
                    >
                        {{
                            confirmActionDialog.confirmLabel.startsWith(
                                'Cancel',
                            )
                                ? 'Go back'
                                : 'Cancel'
                        }}
                    </Button>
                    <Button
                        type="button"
                        data-testid="confirm-asset-action-button"
                        :variant="
                            confirmActionDialog.destructive
                                ? 'destructive'
                                : 'default'
                        "
                        @click="executeAssetConfirmedAction"
                    >
                        {{ confirmActionDialog.confirmLabel }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
