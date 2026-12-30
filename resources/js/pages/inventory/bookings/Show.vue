<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import BookingController from '@/actions/App/Http/Controllers/Inventory/BookingController';
import Heading from '@/components/Heading.vue';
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
import { statusLabel } from '@/lib/statusLabels';
import { index as bookingsIndex } from '@/routes/inventory/bookings';

type Person = { id: number; name: string; email: string };
type PositionSummary = { title: string; department: string | null };

defineProps<{
    booking: {
        id: number;
        asset_id: number;
        asset_label: string | null;
        title: string;
        start: string;
        end: string;
        status: string;
        purpose: string | null;
        requester: Person | null;
        requester_position: PositionSummary | null;
        approver: Person | null;
        approver_position: PositionSummary | null;
        requested_ip_address: string | null;
        approved_ip_address: string | null;
        deleted_at: string | null;
        deleted_by: Person | null;
        deletion_reason: string | null;
    };
    can: { approve: boolean; reject: boolean };
    isDeleted?: boolean;
}>();

const rejectDialogOpen = ref(false);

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

defineOptions({
    name: 'BookingShowPage',
    layout: {
        breadcrumbs: [
            { title: 'Bookings', href: bookingsIndex() },
            { title: 'Details' },
        ],
    },
});
</script>

<template>
    <Head :title="`Booking #${booking.id}`" />

    <div class="prism-page">
        <!-- Deleted warning -->
        <div
            v-if="isDeleted"
            class="rounded-xl border border-status-warning/30 bg-status-warning/10 p-4 wrap-break-word text-status-warning"
        >
            <div class="flex items-center gap-2 text-sm font-medium">
                <svg
                    class="size-5 shrink-0"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"
                    />
                </svg>
                This booking is in the trash.
            </div>
            <div v-if="booking.deleted_by" class="mt-1 text-xs">
                Deleted by {{ booking.deleted_by.name }} on
                {{ formatDateTime(booking.deleted_at) }}
                <span v-if="booking.deletion_reason"
                    >— Reason: {{ booking.deletion_reason }}</span
                >
            </div>
        </div>

        <div class="prism-page-header">
            <Heading
                variant="small"
                :title="`Booking #${booking.id}`"
                description="Review the schedule, status, and people involved in this booking."
            />
            <div class="prism-actions">
                <template v-if="!isDeleted">
                    <Form
                        v-if="can.approve"
                        v-bind="BookingController.update.form(booking.id)"
                        class="flex flex-col"
                    >
                        <Button type="submit" name="action" value="approve"
                            >Approve</Button
                        >
                    </Form>
                    <Button
                        v-if="can.reject"
                        variant="outline"
                        @click="rejectDialogOpen = true"
                    >
                        Reject
                    </Button>
                </template>
                <Button variant="outline" as-child>
                    <Link :href="bookingsIndex()">Back to bookings</Link>
                </Button>
            </div>
        </div>

        <div class="grid grid-cols-1 items-start gap-5 sm:gap-6 lg:grid-cols-2">
            <div class="min-w-0">
                <div class="prism-panel prism-panel-body">
                    <div class="prism-section-title mb-4">Booking details</div>
                    <div
                        class="grid grid-cols-1 gap-4 text-sm [&>div]:flex [&>div]:flex-col [&>div]:gap-1 sm:[&>div]:flex-row sm:[&>div]:justify-between sm:[&>div]:gap-6 [&>div>span:first-child]:shrink-0 [&>div>span:last-child]:min-w-0 [&>div>span:last-child]:wrap-break-word sm:[&>div>span:last-child]:text-right"
                    >
                        <div class="sm:items-center">
                            <span class="text-muted-foreground">Status</span>
                            <span
                                class="prism-pill"
                                :class="
                                    booking.status === 'Approved'
                                        ? 'border-status-success/30 bg-status-success/10 text-status-success'
                                        : booking.status === 'Rejected'
                                          ? 'border-status-danger/30 bg-status-danger/10 text-status-danger'
                                          : booking.status === 'Cancelled'
                                            ? 'border-border bg-muted text-muted-foreground'
                                            : 'border-status-warning/30 bg-status-warning/10 text-status-warning'
                                "
                            >
                                {{ statusLabel(booking.status) }}
                            </span>
                        </div>
                        <div>
                            <span class="text-muted-foreground">Asset</span>
                            <span class="font-medium">{{
                                booking.asset_label ?? '—'
                            }}</span>
                        </div>
                        <div>
                            <span class="text-muted-foreground">Start</span>
                            <span class="tabular-nums">{{
                                formatDateTime(booking.start)
                            }}</span>
                        </div>
                        <div>
                            <span class="text-muted-foreground">End</span>
                            <span class="tabular-nums">{{
                                formatDateTime(booking.end)
                            }}</span>
                        </div>
                        <div v-if="booking.purpose">
                            <span class="text-muted-foreground">Purpose</span>
                            <span class="whitespace-pre-line">{{
                                booking.purpose
                            }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="min-w-0">
                <div class="prism-panel prism-panel-body">
                    <div class="prism-section-title mb-4">People</div>
                    <div
                        class="grid grid-cols-1 gap-4 text-sm [&>div]:flex [&>div]:flex-col [&>div]:gap-1 sm:[&>div]:flex-row sm:[&>div]:justify-between sm:[&>div]:gap-6 [&>div>span:first-child]:shrink-0 [&>div>span:last-child]:min-w-0 [&>div>span:last-child]:wrap-break-word sm:[&>div>span:last-child]:text-right"
                    >
                        <div>
                            <span class="text-muted-foreground"
                                >Requested by</span
                            >
                            <span>
                                <span class="font-medium">{{
                                    booking.requester?.name ?? '—'
                                }}</span>
                                <div
                                    v-if="booking.requester_position"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ booking.requester_position.title
                                    }}{{
                                        booking.requester_position.department
                                            ? `, ${booking.requester_position.department}`
                                            : ''
                                    }}
                                </div>
                            </span>
                        </div>
                        <div v-if="booking.approver">
                            <span class="text-muted-foreground">{{
                                booking.status === 'Approved'
                                    ? 'Approved by'
                                    : booking.status === 'Rejected'
                                      ? 'Rejected by'
                                      : 'Reviewed by'
                            }}</span>
                            <span>
                                <span class="font-medium">{{
                                    booking.approver.name
                                }}</span>
                                <div
                                    v-if="booking.approver_position"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ booking.approver_position.title
                                    }}{{
                                        booking.approver_position.department
                                            ? `, ${booking.approver_position.department}`
                                            : ''
                                    }}
                                </div>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Reject dialog -->
        <Dialog v-if="!isDeleted && can.reject" v-model:open="rejectDialogOpen">
            <DialogContent>
                <DialogHeader class="min-w-0">
                    <DialogTitle>Reject this booking?</DialogTitle>
                    <DialogDescription class="wrap-break-word">
                        You'll reject <strong>{{ booking.title }}</strong> and
                        notify the person who booked it. You can't undo this.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Form
                        v-bind="BookingController.update.form(booking.id)"
                        class="flex flex-col"
                    >
                        <Button
                            type="submit"
                            name="action"
                            value="reject"
                            variant="destructive"
                            >Reject</Button
                        >
                    </Form>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
