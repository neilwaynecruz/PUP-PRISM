<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Building2,
    CheckCircle2,
    Clock,
    CreditCard,
    Eye,
    Globe,
    Mail,
    MapPin,
    Phone,
    Trash2,
    User,
} from 'lucide-vue-next';
import { ref } from 'vue';
import SupplierController from '@/actions/App/Http/Controllers/Inventory/SupplierController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    edit as suppliersEdit,
    index as suppliersIndex,
} from '@/routes/inventory/suppliers';

type SupplierPayload = {
    id: number;
    name: string;
    contact_person?: string | null;
    email?: string | null;
    phone?: string | null;
    address?: string | null;
    website?: string | null;
    payment_terms?: string | null;
    lead_time_days?: number | null;
    is_active: boolean;
    notes?: string | null;
};

const props = defineProps<{
    supplier: SupplierPayload;
    can: {
        delete: boolean;
    };
}>();

defineOptions({
    name: 'InventorySupplierEditPage',
    layout: {
        breadcrumbs: [
            { title: 'Suppliers', href: suppliersIndex() },
            { title: 'Edit', href: suppliersEdit(0) },
        ],
    },
});

const name = ref(props.supplier.name ?? '');
const contactPerson = ref(props.supplier.contact_person ?? '');
const email = ref(props.supplier.email ?? '');
const phone = ref(props.supplier.phone ?? '');
const website = ref(props.supplier.website ?? '');
const paymentTerms = ref(props.supplier.payment_terms ?? '');
const leadTimeDays = ref(
    props.supplier.lead_time_days !== null &&
        props.supplier.lead_time_days !== undefined
        ? String(props.supplier.lead_time_days)
        : '',
);
const isActive = ref(props.supplier.is_active ? '1' : '0');
const address = ref(props.supplier.address ?? '');
const notes = ref(props.supplier.notes ?? '');

const paymentTermPresets = [
    'COD',
    'Net 15',
    'Net 30',
    'Net 45',
    'Net 60',
    'Gov. Terms',
];

const leadTimePresets = [
    { label: '3 days', value: '3' },
    { label: '7 days', value: '7' },
    { label: '14 days', value: '14' },
    { label: '30 days', value: '30' },
];

function normalizeWebsite(): void {
    const trimmed = website.value.trim();

    if (trimmed !== '' && !/^https?:\/\//i.test(trimmed)) {
        website.value = `https://${trimmed}`;
    }
}
</script>

<template>
    <div class="prism-page">
        <Head :title="`Edit ${supplier.name}`" />

        <div class="prism-page-header">
            <Heading
                variant="small"
                :title="`Edit ${supplier.name}`"
                description="Update this supplier's contact details, payment terms, delivery time, and status."
                class="min-w-0 wrap-break-word"
            />
            <div class="prism-actions">
                <Button as-child variant="outline">
                    <Link :href="SupplierController.show(supplier.id)">
                        <Eye class="size-4" />
                        View details
                    </Link>
                </Button>
                <Button as-child variant="ghost">
                    <Link :href="suppliersIndex()">
                        <ArrowLeft class="size-4" />
                        Back to suppliers
                    </Link>
                </Button>
            </div>
        </div>

        <div
            class="grid min-w-0 grid-cols-1 gap-5 sm:gap-6 xl:grid-cols-[minmax(0,1fr)_340px]"
        >
            <Form
                v-bind="SupplierController.update.form(supplier.id)"
                v-slot="{ errors, processing }"
                class="flex min-w-0 flex-col gap-5 sm:gap-6"
            >
                <!-- Section 1: Company & Primary Contact -->
                <section class="prism-panel prism-panel-body">
                    <div
                        class="mb-4 flex items-center gap-3 border-b border-border pb-4 sm:mb-6"
                    >
                        <div class="prism-icon-box">
                            <User class="size-4" />
                        </div>
                        <div class="min-w-0">
                            <h2 class="prism-section-title">
                                Supplier and contact details
                            </h2>
                            <p class="mt-0.5 text-sm text-muted-foreground">
                                The business name and the person to contact
                                about purchase orders.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2 sm:col-span-2"
                        >
                            <Label for="name" class="font-medium">
                                Supplier name
                                <span class="text-destructive">*</span>
                            </Label>
                            <div class="relative">
                                <Building2
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="name"
                                    v-model="name"
                                    name="name"
                                    required
                                    class="pl-9"
                                />
                            </div>
                            <InputError :message="errors.name" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="contact_person" class="font-medium"
                                >Contact person (optional)</Label
                            >
                            <div class="relative">
                                <User
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="contact_person"
                                    v-model="contactPerson"
                                    name="contact_person"
                                    class="pl-9"
                                />
                            </div>
                            <InputError :message="errors.contact_person" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="phone" class="font-medium"
                                >Phone number (optional)</Label
                            >
                            <div class="relative">
                                <Phone
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="phone"
                                    v-model="phone"
                                    name="phone"
                                    type="tel"
                                    class="pl-9"
                                />
                            </div>
                            <InputError :message="errors.phone" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="email" class="font-medium"
                                >Email address (optional)</Label
                            >
                            <div class="relative">
                                <Mail
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="email"
                                    v-model="email"
                                    name="email"
                                    type="email"
                                    class="pl-9"
                                />
                            </div>
                            <InputError :message="errors.email" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="website" class="font-medium"
                                >Website (optional)</Label
                            >
                            <div class="relative">
                                <Globe
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="website"
                                    v-model="website"
                                    name="website"
                                    type="url"
                                    class="pl-9"
                                    @blur="normalizeWebsite"
                                />
                            </div>
                            <InputError :message="errors.website" />
                        </div>
                    </div>
                </section>

                <!-- Section 2: Procurement & Fulfillment Terms -->
                <section class="prism-panel prism-panel-body">
                    <div
                        class="mb-4 flex items-center gap-3 border-b border-border pb-4 sm:mb-6"
                    >
                        <div class="prism-icon-box">
                            <CreditCard class="size-4" />
                        </div>
                        <div class="min-w-0">
                            <h2 class="prism-section-title">
                                Payment and delivery
                            </h2>
                            <p class="mt-0.5 text-sm text-muted-foreground">
                                How you pay this supplier, how long delivery
                                takes, and whether you can order from them.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="payment_terms" class="font-medium"
                                >Payment terms (optional)</Label
                            >
                            <Input
                                id="payment_terms"
                                v-model="paymentTerms"
                                name="payment_terms"
                            />
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="preset in paymentTermPresets"
                                    :key="preset"
                                    type="button"
                                    class="min-h-11 rounded-lg border px-3 py-1 text-xs font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-8 sm:px-2.5"
                                    :class="
                                        paymentTerms === preset
                                            ? 'border-primary/40 bg-primary/10 text-primary'
                                            : 'border-border bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground'
                                    "
                                    @click="paymentTerms = preset"
                                >
                                    {{ preset }}
                                </button>
                            </div>
                            <InputError :message="errors.payment_terms" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="lead_time_days" class="font-medium">
                                Delivery time in days (optional)
                            </Label>
                            <div class="relative">
                                <Clock
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="lead_time_days"
                                    v-model="leadTimeDays"
                                    name="lead_time_days"
                                    type="number"
                                    min="0"
                                    max="365"
                                    class="pr-14 pl-9 tabular-nums"
                                />
                                <span
                                    class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs font-medium text-muted-foreground"
                                >
                                    days
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="preset in leadTimePresets"
                                    :key="preset.value"
                                    type="button"
                                    class="min-h-11 rounded-lg border px-3 py-1 text-xs font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-8 sm:px-2.5"
                                    :class="
                                        leadTimeDays === preset.value
                                            ? 'border-primary/40 bg-primary/10 text-primary'
                                            : 'border-border bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground'
                                    "
                                    @click="leadTimeDays = preset.value"
                                >
                                    {{ preset.label }}
                                </button>
                            </div>
                            <InputError :message="errors.lead_time_days" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2 sm:col-span-2"
                        >
                            <Label for="is_active" class="font-medium">
                                Status
                            </Label>
                            <select
                                id="is_active"
                                v-model="isActive"
                                name="is_active"
                                class="prism-field sm:h-9 sm:max-w-sm sm:py-1"
                            >
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                            <p class="text-xs text-muted-foreground">
                                You can only create new purchase orders for
                                active suppliers.
                            </p>
                            <InputError :message="errors.is_active" />
                        </div>
                    </div>
                </section>

                <!-- Section 3: Address & Notes -->
                <section class="prism-panel prism-panel-body">
                    <div
                        class="mb-4 flex items-center gap-3 border-b border-border pb-4 sm:mb-6"
                    >
                        <div class="prism-icon-box">
                            <MapPin class="size-4" />
                        </div>
                        <div class="min-w-0">
                            <h2 class="prism-section-title">
                                Address and notes
                            </h2>
                            <p class="mt-0.5 text-sm text-muted-foreground">
                                The office or warehouse address and any notes
                                for your team.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="address" class="font-medium"
                                >Address (optional)</Label
                            >
                            <textarea
                                id="address"
                                v-model="address"
                                name="address"
                                rows="4"
                                class="prism-field"
                            />
                            <InputError :message="errors.address" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="notes" class="font-medium"
                                >Notes (optional)</Label
                            >
                            <textarea
                                id="notes"
                                v-model="notes"
                                name="notes"
                                rows="4"
                                class="prism-field"
                            />
                            <InputError :message="errors.notes" />
                        </div>
                    </div>
                </section>

                <!-- Form Actions Bar -->
                <div
                    class="prism-panel flex flex-col-reverse gap-2 p-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:p-6"
                >
                    <Button as-child variant="outline" type="button">
                        <Link :href="SupplierController.show(supplier.id)">
                            Cancel
                        </Link>
                    </Button>

                    <Button
                        type="submit"
                        :disabled="processing"
                        class="w-full sm:w-auto"
                    >
                        <CheckCircle2 class="size-4" />
                        {{ processing ? 'Saving…' : 'Save changes' }}
                    </Button>
                </div>
            </Form>

            <!-- Right Column: Live Summary & Danger Zone -->
            <aside
                class="flex min-w-0 flex-col gap-4 xl:sticky xl:top-6 xl:self-start"
            >
                <div class="prism-panel prism-panel-body">
                    <div class="flex items-start justify-between gap-3">
                        <span class="prism-section-title">
                            Supplier summary
                        </span>
                        <Badge
                            :variant="
                                isActive === '1' ? 'default' : 'secondary'
                            "
                        >
                            {{ isActive === '1' ? 'Active' : 'Inactive' }}
                        </Badge>
                    </div>

                    <div class="mt-4 border-b border-border pb-4">
                        <div
                            class="font-semibold wrap-break-word text-foreground"
                        >
                            {{ name.trim() || supplier.name }}
                        </div>
                        <div
                            class="mt-1 text-sm wrap-break-word text-muted-foreground"
                        >
                            {{
                                contactPerson.trim()
                                    ? `Contact person: ${contactPerson.trim()}`
                                    : 'No contact person'
                            }}
                        </div>
                    </div>

                    <dl class="mt-4 grid grid-cols-1 gap-3 text-sm">
                        <div class="flex items-start justify-between gap-3">
                            <dt class="shrink-0 text-muted-foreground">
                                Email
                            </dt>
                            <dd
                                class="min-w-0 truncate font-medium text-foreground"
                                :title="email.trim() || undefined"
                            >
                                {{ email.trim() || '—' }}
                            </dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="shrink-0 text-muted-foreground">
                                Phone
                            </dt>
                            <dd
                                class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                            >
                                {{ phone.trim() || '—' }}
                            </dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="shrink-0 text-muted-foreground">
                                Payment terms
                            </dt>
                            <dd
                                class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                            >
                                {{ paymentTerms.trim() || '—' }}
                            </dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="shrink-0 text-muted-foreground">
                                Delivery time
                            </dt>
                            <dd
                                class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                            >
                                {{
                                    leadTimeDays !== ''
                                        ? `${leadTimeDays} ${Number(leadTimeDays) === 1 ? 'day' : 'days'}`
                                        : '—'
                                }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <Form
                    v-if="can.delete"
                    v-bind="SupplierController.destroy.form(supplier.id)"
                    v-slot="{ processing }"
                    class="prism-panel prism-panel-body border-status-danger/30 bg-status-danger/5"
                >
                    <h3 class="prism-section-title text-status-danger">
                        Delete this supplier
                    </h3>
                    <p class="mt-2 text-sm text-muted-foreground">
                        This removes the supplier right away and cannot be
                        undone. If the supplier has products or purchase orders,
                        set its status to Inactive instead.
                    </p>
                    <Button
                        type="submit"
                        variant="destructive"
                        class="mt-4 w-full"
                        :disabled="processing"
                    >
                        <Trash2 class="size-4" />
                        {{ processing ? 'Deleting…' : 'Delete permanently' }}
                    </Button>
                </Form>
            </aside>
        </div>
    </div>
</template>
