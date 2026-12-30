<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    Building2,
    Info,
    Package,
    Plus,
    Tag,
} from 'lucide-vue-next';
import { ref } from 'vue';
import ProductController from '@/actions/App/Http/Controllers/Inventory/ProductController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    create as productsCreate,
    index as productsIndex,
} from '@/routes/inventory/products';

type Option = { id: number; name: string };
type UnitOption = Option & { abbreviation: string };

defineProps<{
    categories: Option[];
    origins: Option[];
    suppliers: Option[];
    unitsOfMeasurement: UnitOption[];
}>();

defineOptions({
    name: 'InventoryProductCreatePage',
    inheritAttrs: false,
    layout: {
        breadcrumbs: [
            { title: 'Products', href: productsIndex() },
            { title: 'Add', href: productsCreate() },
        ],
    },
});

const selectedType = ref<'consumable' | 'asset'>('consumable');
</script>

<template>
    <Head title="Add product" />

    <div class="prism-page" data-testid="product-create-page">
        <!-- Header -->
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Add product"
                description="Add an asset or supply to your product list. You'll record stock separately when you receive it."
                class="min-w-0"
            />
            <div class="prism-actions">
                <Button variant="outline" as-child>
                    <Link :href="productsIndex()">
                        <ArrowLeft />
                        <span>Back to products</span>
                    </Link>
                </Button>
            </div>
        </div>

        <Form
            v-bind="ProductController.store.form()"
            class="flex w-full max-w-5xl min-w-0 flex-col gap-5 sm:gap-6"
            v-slot="{ errors, processing }"
        >
            <!-- Form Validation Summary Banner -->
            <div
                v-if="Object.keys(errors).length > 0"
                class="rounded-xl border border-status-danger/30 bg-status-danger/10 p-4 text-sm wrap-break-word text-status-danger"
                role="alert"
            >
                <div class="flex items-start gap-2 font-semibold">
                    <AlertCircle class="mt-0.5 size-4 shrink-0" />
                    <span
                        >We couldn't add this product. Please fix the errors
                        below and try again.</span
                    >
                </div>
                <ul class="mt-2 list-inside list-disc space-y-1 text-sm">
                    <li v-for="(errMsg, errField) in errors" :key="errField">
                        {{ errMsg }}
                    </li>
                </ul>
            </div>

            <!-- Section 1: Product Identity -->
            <div class="prism-panel overflow-hidden">
                <div
                    class="border-b border-border bg-muted/30 px-4 py-4 sm:px-6"
                >
                    <div class="flex items-center gap-2">
                        <Package class="size-4 shrink-0 text-primary" />
                        <h2 class="prism-section-title">1. Product details</h2>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Enter a unique code and a clear name for this product.
                    </p>
                </div>

                <div
                    class="prism-panel-body grid grid-cols-1 gap-5 lg:grid-cols-2"
                >
                    <!-- SKU / QR Identifier -->
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label
                            for="sku"
                            class="gap-1 leading-snug text-foreground"
                        >
                            Product code
                            <span class="text-status-danger">*</span>
                        </Label>
                        <Input
                            id="sku"
                            name="sku"
                            data-testid="product-sku-input"
                            required
                            autocomplete="off"
                            aria-describedby="sku-help sku-error"
                            placeholder="e.g. PAP-A4-70G"
                            class="rounded-lg font-mono uppercase placeholder:font-sans placeholder:normal-case"
                        />
                        <p id="sku-help" class="text-xs text-muted-foreground">
                            Each product needs its own code. PRISM uses this
                            code in QR labels.
                        </p>
                        <InputError id="sku-error" :message="errors.sku" />
                    </div>

                    <!-- Product Name -->
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label
                            for="name"
                            class="gap-1 leading-snug text-foreground"
                        >
                            Product name
                            <span class="text-status-danger">*</span>
                        </Label>
                        <Input
                            id="name"
                            name="name"
                            data-testid="product-name-input"
                            required
                            aria-describedby="product-name-error"
                            placeholder="e.g. Bond paper, A4, 70 gsm"
                            class="rounded-lg"
                        />
                        <p class="text-xs text-muted-foreground">
                            Use a name that sets this product apart from similar
                            ones.
                        </p>
                        <InputError
                            id="product-name-error"
                            :message="errors.name"
                        />
                    </div>
                </div>
            </div>

            <!-- Section 2: Classification -->
            <div class="prism-panel overflow-hidden">
                <div
                    class="border-b border-border bg-muted/30 px-4 py-4 sm:px-6"
                >
                    <div class="flex items-center gap-2">
                        <Tag class="size-4 shrink-0 text-primary" />
                        <h2 class="prism-section-title">
                            2. Type and category
                        </h2>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Choose how PRISM tracks this product and where it
                        belongs.
                    </p>
                </div>

                <div class="prism-panel-body grid grid-cols-1 gap-5">
                    <!-- Product type -->
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label
                            for="type"
                            class="gap-1 leading-snug text-foreground"
                        >
                            Product type
                            <span class="text-status-danger">*</span>
                        </Label>
                        <select
                            id="type"
                            name="type"
                            v-model="selectedType"
                            data-testid="product-type-input"
                            aria-describedby="type-help type-error"
                            class="prism-field truncate"
                            required
                        >
                            <option value="consumable">
                                Supply (released by quantity)
                            </option>
                            <option value="asset">
                                Asset (tracked by asset tag)
                            </option>
                        </select>

                        <!-- Type Guidance Banner -->
                        <div
                            class="flex items-start gap-3 rounded-lg border border-status-info/25 bg-status-info/10 p-4 text-sm text-foreground"
                        >
                            <Info
                                class="mt-0.5 size-4 shrink-0 text-status-info"
                            />
                            <div id="type-help" class="min-w-0">
                                <span v-if="selectedType === 'consumable'">
                                    <strong class="font-semibold"
                                        >Supplies:</strong
                                    >
                                    Released by quantity through requests, such
                                    as paper, toner, and lab supplies. PRISM
                                    tracks available stock and warns you when it
                                    runs low.
                                </span>
                                <span v-else>
                                    <strong class="font-semibold"
                                        >Assets:</strong
                                    >
                                    Tracked one by one, such as laptops,
                                    projectors, and lab equipment. Each asset
                                    has its own asset tag, serial number, person
                                    responsible, and service status.
                                </span>
                            </div>
                        </div>
                        <InputError id="type-error" :message="errors.type" />
                    </div>

                    <!-- Category & Origin Grid -->
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label
                                for="category_id"
                                class="gap-1 leading-snug text-foreground"
                            >
                                Category (optional)
                            </Label>
                            <select
                                id="category_id"
                                name="category_id"
                                data-testid="product-category-input"
                                class="prism-field truncate"
                            >
                                <option value="">Select a category</option>
                                <option
                                    v-for="c in categories"
                                    :key="c.id"
                                    :value="c.id"
                                >
                                    {{ c.name }}
                                </option>
                            </select>
                            <InputError :message="errors.category_id" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label
                                for="origin_id"
                                class="gap-1 leading-snug text-foreground"
                            >
                                Source (optional)
                            </Label>
                            <select
                                id="origin_id"
                                name="origin_id"
                                data-testid="product-origin-input"
                                class="prism-field truncate"
                            >
                                <option value="">Select a source</option>
                                <option
                                    v-for="s in origins"
                                    :key="s.id"
                                    :value="s.id"
                                >
                                    {{ s.name }}
                                </option>
                            </select>
                            <InputError :message="errors.origin_id" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label
                                for="unit_of_measurement_id"
                                class="gap-1 leading-snug text-foreground"
                            >
                                Unit (optional)
                            </Label>
                            <select
                                id="unit_of_measurement_id"
                                name="unit_of_measurement_id"
                                class="prism-field truncate"
                            >
                                <option value="">Select a unit</option>
                                <option
                                    v-for="unit in unitsOfMeasurement"
                                    :key="unit.id"
                                    :value="unit.id"
                                >
                                    {{ unit.name }} ({{ unit.abbreviation }})
                                </option>
                            </select>
                            <InputError
                                :message="errors.unit_of_measurement_id"
                            />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label
                                for="variant"
                                class="gap-1 leading-snug text-foreground"
                                >Variant or specification (optional)</Label
                            >
                            <Input
                                id="variant"
                                name="variant"
                                placeholder="e.g. A4, 80 gsm, 500 sheets"
                                class="rounded-lg"
                            />
                            <InputError :message="errors.variant" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label
                                for="brand"
                                class="gap-1 leading-snug text-foreground"
                                >Brand (optional)</Label
                            >
                            <Input
                                id="brand"
                                name="brand"
                                autocomplete="organization"
                                placeholder="e.g. Epson"
                                class="rounded-lg"
                            />
                            <InputError :message="errors.brand" />
                        </div>
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label
                                for="model"
                                class="gap-1 leading-snug text-foreground"
                                >Model (optional)</Label
                            >
                            <Input
                                id="model"
                                name="model"
                                autocomplete="off"
                                placeholder="e.g. L3210"
                                class="rounded-lg"
                            />
                            <InputError :message="errors.model" />
                        </div>
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label
                                for="color"
                                class="gap-1 leading-snug text-foreground"
                                >Color (optional)</Label
                            >
                            <Input
                                id="color"
                                name="color"
                                autocomplete="off"
                                placeholder="e.g. Black"
                                class="rounded-lg"
                            />
                            <InputError :message="errors.color" />
                        </div>
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label
                                for="size"
                                class="gap-1 leading-snug text-foreground"
                                >Size or capacity (optional)</Label
                            >
                            <Input
                                id="size"
                                name="size"
                                autocomplete="off"
                                placeholder="e.g. 500 ml"
                                class="rounded-lg"
                            />
                            <InputError :message="errors.size" />
                        </div>
                    </div>

                    <label
                        v-if="selectedType === 'asset'"
                        class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-border bg-muted/30 px-4 py-3 text-sm"
                    >
                        <input type="hidden" name="is_bookable" value="0" />
                        <input
                            type="checkbox"
                            name="is_bookable"
                            value="1"
                            class="size-4 shrink-0 accent-primary"
                        />
                        <span
                            ><strong class="font-medium"
                                >Available for booking</strong
                            ><span
                                class="mt-0.5 block text-xs text-muted-foreground"
                                >Let users book these assets when they are
                                usable and available.</span
                            ></span
                        >
                    </label>

                    <!-- Status -->
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label
                            for="is_active"
                            class="gap-1 leading-snug text-foreground"
                        >
                            Status
                            <span class="text-status-danger">*</span>
                        </Label>
                        <select
                            id="is_active"
                            name="is_active"
                            data-testid="product-status-input"
                            class="prism-field truncate"
                            required
                        >
                            <option value="1" selected>
                                Active (available to select)
                            </option>
                            <option value="0">
                                Inactive (hidden from selection)
                            </option>
                        </select>
                        <InputError :message="errors.is_active" />
                    </div>
                </div>
            </div>

            <!-- Section 3: Inventory & Replenishment -->
            <div class="prism-panel overflow-hidden">
                <div
                    class="border-b border-border bg-muted/30 px-4 py-4 sm:px-6"
                >
                    <div class="flex items-center gap-2">
                        <Building2 class="size-4 shrink-0 text-primary" />
                        <h2 class="prism-section-title">
                            3. Purchasing and restocking
                        </h2>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Set a reorder level, choose a supplier, and add a
                        default price.
                    </p>
                </div>

                <div class="prism-panel-body grid grid-cols-1 gap-5">
                    <!-- Reorder level (optional) -->
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label
                            for="reorder_threshold"
                            class="gap-1 leading-snug text-foreground"
                        >
                            Reorder level (optional)
                        </Label>
                        <div class="relative">
                            <Input
                                id="reorder_threshold"
                                name="reorder_threshold"
                                data-testid="product-reorder-threshold-input"
                                type="number"
                                min="0"
                                inputmode="numeric"
                                aria-describedby="reorder-threshold-help reorder-threshold-error"
                                placeholder="0"
                                class="rounded-lg tabular-nums"
                            />
                        </div>
                        <p
                            id="reorder-threshold-help"
                            class="text-xs text-muted-foreground"
                        >
                            PRISM marks this supply as low stock when available
                            stock is at or below this number.
                        </p>
                        <InputError
                            id="reorder-threshold-error"
                            :message="errors.reorder_threshold"
                        />
                    </div>

                    <!-- Preferred supplier (optional) & Lead Time -->
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label
                                for="supplier_id"
                                class="gap-1 leading-snug text-foreground"
                            >
                                Preferred supplier (optional)
                            </Label>
                            <select
                                id="supplier_id"
                                name="supplier_id"
                                class="prism-field truncate"
                            >
                                <option value="">Select a supplier</option>
                                <option
                                    v-for="supplier in suppliers"
                                    :key="supplier.id"
                                    :value="supplier.id"
                                >
                                    {{ supplier.name }}
                                </option>
                            </select>
                            <InputError :message="errors.supplier_id" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label
                                for="lead_time_days"
                                class="gap-1 leading-snug text-foreground"
                            >
                                Delivery time in days (optional)
                            </Label>
                            <div class="relative">
                                <Input
                                    id="lead_time_days"
                                    name="lead_time_days"
                                    type="number"
                                    min="0"
                                    inputmode="numeric"
                                    placeholder="e.g. 5"
                                    class="rounded-lg pr-14 tabular-nums"
                                />
                                <span
                                    class="pointer-events-none absolute top-1/2 right-4 -translate-y-1/2 text-xs text-muted-foreground"
                                >
                                    days
                                </span>
                            </div>
                            <InputError :message="errors.lead_time_days" />
                        </div>
                    </div>

                    <!-- Default Unit Price -->
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label
                            for="unit_price"
                            class="gap-1 leading-snug text-foreground"
                        >
                            Default unit price in PHP (optional)
                        </Label>
                        <div class="relative">
                            <span
                                class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground"
                            >
                                ₱
                            </span>
                            <Input
                                id="unit_price"
                                name="unit_price"
                                type="number"
                                min="0"
                                step="0.01"
                                inputmode="decimal"
                                placeholder="0.00"
                                class="rounded-lg pl-8 tabular-nums"
                            />
                        </div>
                        <p class="text-xs text-muted-foreground">
                            An estimated or agreed price to use in purchase
                            orders.
                        </p>
                        <InputError :message="errors.unit_price" />
                    </div>
                </div>
            </div>

            <!-- Form Actions -->
            <div
                class="prism-actions border-t border-border pt-4 sm:justify-end"
            >
                <Button variant="outline" as-child>
                    <Link :href="productsIndex()">Cancel</Link>
                </Button>
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="create-product-submit"
                    data-testid="create-product-submit"
                    class="px-6"
                >
                    <Plus class="h-4 w-4" />
                    <span>{{
                        processing ? 'Adding product…' : 'Add product'
                    }}</span>
                </Button>
            </div>
        </Form>
    </div>
</template>
