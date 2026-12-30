<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Building2,
    CheckCircle2,
    Clock,
    CreditCard,
    FileText,
    Globe,
    Mail,
    MapPin,
    Phone,
    RotateCcw,
    ShieldCheck,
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
    create as suppliersCreate,
    index as suppliersIndex,
} from '@/routes/inventory/suppliers';

defineOptions({
    name: 'InventorySupplierCreatePage',
    layout: {
        breadcrumbs: [
            { title: 'Suppliers', href: suppliersIndex() },
            { title: 'Add', href: suppliersCreate() },
        ],
    },
});

const name = ref('');
const contactPerson = ref('');
const email = ref('');
const phone = ref('');
const website = ref('');
const websitePlaceholder = 'https://example.com';
const paymentTerms = ref('Net 30');
const leadTimeDays = ref('7');
const isActive = ref('1');
const address = ref('');
const notes = ref('');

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

function resetFormFields(): void {
    name.value = '';
    contactPerson.value = '';
    email.value = '';
    phone.value = '';
    website.value = '';
    paymentTerms.value = 'Net 30';
    leadTimeDays.value = '7';
    isActive.value = '1';
    address.value = '';
    notes.value = '';
}
</script>

<template>
    <div class="prism-page">
        <Head title="Add supplier" />

        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Add supplier"
                description="Enter the supplier's details so you can link products to them and create purchase orders."
            />
            <div class="prism-actions">
                <Button as-child variant="outline">
                    <Link :href="suppliersIndex()">
                        <ArrowLeft class="size-4" />
                        Back to suppliers
                    </Link>
                </Button>
            </div>
        </div>

        <Form
            v-bind="SupplierController.store.form()"
            v-slot="{ errors, processing }"
            class="grid min-w-0 grid-cols-1 gap-5 sm:gap-6 xl:grid-cols-[minmax(0,1fr)_340px]"
        >
            <!-- Left Column: Structured Form Sections -->
            <div class="flex min-w-0 flex-col gap-5 sm:gap-6">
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
                                    placeholder="e.g. National Office and Campus Supplies Inc."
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
                                    placeholder="e.g. Maria Santos"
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
                                    placeholder="e.g. 0917-200-1000"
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
                                    placeholder="sales@example.com"
                                    class="pl-9"
                                />
                            </div>
                            <p class="text-xs text-muted-foreground">
                                We email this address when you send a purchase
                                order.
                            </p>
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
                                    :placeholder="websitePlaceholder"
                                    class="pl-9"
                                    @blur="normalizeWebsite"
                                />
                            </div>
                            <p class="text-xs text-muted-foreground">
                                The supplier's website or online store.
                            </p>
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
                                placeholder="Net 30"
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
                                placeholder="Building, street, barangay, city, and province"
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
                                placeholder="PhilGEPS registration, TIN, minimum order, or delivery instructions"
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
                    <div class="prism-actions">
                        <Button as-child variant="outline" type="button">
                            <Link :href="suppliersIndex()">Cancel</Link>
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            class="text-muted-foreground"
                            @click="resetFormFields"
                        >
                            <RotateCcw class="size-4" />
                            Reset form
                        </Button>
                    </div>

                    <Button
                        type="submit"
                        :disabled="processing"
                        class="w-full sm:w-auto"
                    >
                        <CheckCircle2 class="size-4" />
                        {{ processing ? 'Adding…' : 'Add supplier' }}
                    </Button>
                </div>
            </div>

            <!-- Right Column: Live Vendor Profile Preview & Guidelines -->
            <aside
                class="flex min-w-0 flex-col gap-4 xl:sticky xl:top-6 xl:self-start"
            >
                <div class="prism-panel prism-panel-body">
                    <div class="flex items-start justify-between gap-3">
                        <span class="prism-section-title">
                            Supplier preview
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
                            {{ name.trim() || 'Supplier name' }}
                        </div>
                        <div
                            class="mt-1 text-sm wrap-break-word text-muted-foreground"
                        >
                            {{
                                contactPerson.trim()
                                    ? `Contact person: ${contactPerson.trim()}`
                                    : 'No contact person yet'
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

                <div class="prism-panel prism-panel-body text-sm">
                    <div
                        class="flex items-center gap-2 font-semibold text-primary"
                    >
                        <ShieldCheck class="size-4 shrink-0" />
                        <span>Helpful tips</span>
                    </div>
                    <ul class="mt-3 space-y-3 text-muted-foreground">
                        <li class="flex items-start gap-2">
                            <FileText
                                class="mt-0.5 size-4 shrink-0 text-primary"
                            />
                            <span>
                                An accurate
                                <strong class="text-foreground"
                                    >delivery time</strong
                                >
                                helps set the expected delivery date on purchase
                                orders.
                            </span>
                        </li>
                        <li class="flex items-start gap-2">
                            <Mail class="mt-0.5 size-4 shrink-0 text-primary" />
                            <span>
                                Add an
                                <strong class="text-foreground"
                                    >email address</strong
                                >
                                so the supplier is notified when you send a
                                purchase order.
                            </span>
                        </li>
                    </ul>
                </div>
            </aside>
        </Form>
    </div>
</template>
