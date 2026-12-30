<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { formatDisplayDate } from '@/lib/dateFormatting';
import { index, mine, receipt, review } from '@/routes/inventory/handover';

defineOptions({
    name: 'PersonalHandoverPage',
    layout: { breadcrumbs: [{ title: 'My handovers', href: mine() }] },
});

type PersonalHandoverStatus = 'pending' | 'verified' | 'returned' | 'cancelled';

defineProps<{
    view: 'pending' | 'all';
    can_manage: boolean;
    handovers: {
        data: Array<{
            id: number;
            asset_name: string | null;
            tag_code: string | null;
            from_name: string | null;
            initiated_at: string;
            status: PersonalHandoverStatus;
        }>;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
}>();

const statusMeta: Record<
    PersonalHandoverStatus,
    { label: string; classes: string }
> = {
    pending: {
        label: 'Waiting for Approval',
        classes:
            'border-status-warning/30 bg-status-warning/10 text-status-warning',
    },
    verified: {
        label: 'With Recipient',
        classes:
            'border-status-success/30 bg-status-success/10 text-status-success',
    },
    returned: {
        label: 'Returned',
        classes: 'border-primary/25 bg-primary/10 text-primary',
    },
    cancelled: {
        label: 'Cancelled',
        classes: 'border-border bg-muted text-muted-foreground',
    },
};
</script>

<template>
    <div class="prism-page" data-testid="my-handovers-page">
        <Head title="My handovers" />
        <Heading
            variant="small"
            title="My handovers"
            description="Review assets being handed over to you and sign to accept responsibility. You don't need an email link."
        />
        <div class="prism-toolbar gap-2">
            <Button
                as-child
                :variant="view === 'pending' ? 'default' : 'outline'"
            >
                <Link
                    :href="mine()"
                    :aria-current="view === 'pending' ? 'page' : undefined"
                    >Waiting for Approval</Link
                >
            </Button>
            <Button as-child :variant="view === 'all' ? 'default' : 'outline'">
                <Link
                    :href="mine({ query: { view: 'all' } })"
                    :aria-current="view === 'all' ? 'page' : undefined"
                    >All statuses</Link
                >
            </Button>
            <Button
                v-if="can_manage"
                as-child
                variant="ghost"
                class="sm:ml-auto"
            >
                <Link :href="index()">Manage handovers</Link>
            </Button>
        </div>
        <p class="max-w-3xl text-sm leading-relaxed text-muted-foreground">
            Only you can accept these handovers. You have 15 minutes to finish a
            review. If it expires, come back here to start again.
        </p>
        <section
            v-if="handovers.data.length === 0"
            class="prism-panel px-4 py-10 text-center sm:p-10"
            aria-label="No handovers"
        >
            <h2 class="prism-section-title">
                {{
                    view === 'pending'
                        ? 'No pending handovers'
                        : 'No handovers yet'
                }}
            </h2>
            <p class="mt-2 text-sm text-muted-foreground">
                {{
                    view === 'pending'
                        ? 'New handovers sent to you will appear here. Select “All statuses” to see past handovers.'
                        : 'Handovers sent to you will appear here.'
                }}
            </p>
        </section>
        <ul
            v-else
            class="grid grid-cols-1 gap-4 xl:grid-cols-2"
            aria-label="Your handovers"
        >
            <li
                v-for="handover in handovers.data"
                :key="handover.id"
                class="prism-panel prism-panel-body flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="min-w-0 space-y-2">
                    <span
                        class="prism-pill whitespace-nowrap"
                        :class="statusMeta[handover.status].classes"
                        >{{ statusMeta[handover.status].label }}</span
                    >
                    <h2 class="font-semibold wrap-break-word">
                        {{ handover.asset_name ?? 'Asset' }}
                    </h2>
                    <p class="text-sm wrap-break-word text-muted-foreground">
                        {{ handover.tag_code ?? 'No asset tag' }} · From
                        {{ handover.from_name ?? 'Property office' }}
                    </p>
                    <p class="text-xs text-muted-foreground tabular-nums">
                        Handover #{{ handover.id }} ·
                        {{ formatDisplayDate(handover.initiated_at) }}
                    </p>
                </div>
                <Form
                    v-if="handover.status === 'pending'"
                    v-bind="review.form(handover.id)"
                    v-slot="{ processing }"
                    class="shrink-0"
                >
                    <Button
                        type="submit"
                        :disabled="processing"
                        class="w-full sm:w-auto"
                        >{{
                            processing ? 'Opening…' : 'Review and accept'
                        }}</Button
                    >
                </Form>
                <Button
                    v-else-if="
                        handover.status === 'verified' ||
                        handover.status === 'returned'
                    "
                    as-child
                    variant="outline"
                    class="shrink-0"
                >
                    <a :href="receipt(handover.id).url"
                        >Download receipt (PDF)</a
                    >
                </Button>
            </li>
        </ul>
        <AdminPagination :links="handovers.links" />
    </div>
</template>
