<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    Boxes,
    Building2,
    Eye,
    Package,
    Save,
    Tag,
    Trash2,
} from 'lucide-vue-next';
import { ref } from 'vue';
import ProductController from '@/actions/App/Http/Controllers/Inventory/ProductController';
import AdminCodeBadge from '@/components/admin/AdminCodeBadge.vue';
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
    index as productsIndex,
    show as productsShow,
} from '@/routes/inventory/products';

type Option = { id: number; name: string };
type UnitOption = Option & { abbreviation: string };

type Product = {
    id: number;
    sku: string;
    name: string;
    category_id: number | null;
    origin_id: number | null;
    supplier_id: number | null;
    unit_of_measurement_id: number | null;
    variant: string | null;
    brand: string | null;
    model: string | null;
    color: string | null;
    size: string | null;
    type: 'asset' | 'consumable';
    reorder_threshold: number;
    lead_time_days: number | null;
    unit_price: number | null;
    is_active: boolean;
    is_bookable: boolean;
};

const props = defineProps<{
    product: Product;
    productVersion: string;
    categories: Option[];
    origins: Option[];
    suppliers: Option[];
    unitsOfMeasurement: UnitOption[];
    can: {
        delete: boolean;
    };
}>();

const editVersion = ref(props.productVersion);

function reviewSavedProduct(): void {
    router.visit(ProductController.edit(props.product.id).url, {
        replace: true,
        preserveScroll: true,
    });
}

defineOptions({
    name: 'InventoryProductEditPage',
    layout: {
        breadcrumbs: [
            { title: 'Products', href: productsIndex() },
            { title: 'Edit', href: productsIndex() },
        ],
    },
});

const reason = ref('');
const dialogOpen = ref(false);

function confirmDelete(): void {
    router.delete(ProductController.destroy(props.product.id).url, {
        data: { deletion_reason: reason.value },
        onSuccess: () => {
            reason.value = '';
            dialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="`Edit ${product.name}`" />

    <div class="prism-page" data-testid="product-edit-page">
        <!-- Header & Identity Context -->
        <div class="prism-page-header">
            <div class="min-w-0 space-y-3 wrap-break-word">
                <div class="flex flex-wrap items-center gap-2">
                    <Heading
                        variant="small"
                        title="Edit product"
                        description="Update the details below, then save your changes."
                    />
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="min-w-0 text-sm font-medium wrap-break-word text-foreground"
                        >{{ product.name }}</span
                    >
                    <AdminCodeBadge
                        :value="product.sku"
                        class="max-w-full break-all"
                    />
                    <span
                        class="prism-pill"
                        :class="
                            product.type === 'consumable'
                                ? 'border-border bg-muted text-foreground'
                                : 'border-status-info/25 bg-status-info/10 text-status-info'
                        "
                    >
                        <Boxes
                            v-if="product.type === 'consumable'"
                            class="h-3 w-3"
                        />
                        <Tag v-else class="h-3 w-3" />
                        {{ statusLabel(product.type) }}
                    </span>
                    <span
                        class="prism-pill"
                        :class="
                            product.is_active
                                ? 'border-status-success/25 bg-status-success/10 text-status-success'
                                : 'border-border bg-muted text-muted-foreground'
                        "
                    >
                        <span
                            class="h-1.5 w-1.5 rounded-full"
                            :class="
                                product.is_active
                                    ? 'bg-status-success'
                                    : 'bg-muted-foreground'
                            "
                        />
                        {{ product.is_active ? 'Active' : 'Inactive' }}
                    </span>
                </div>
            </div>

            <!-- Quick Navigation -->
            <div class="prism-actions">
                <Button variant="outline" as-child>
                    <Link :href="productsShow(product.id)">
                        <Eye class="h-3.5 w-3.5" />
                        <span>View details</span>
                    </Link>
                </Button>
                <Button variant="ghost" as-child>
                    <Link :href="productsIndex()">
                        <ArrowLeft class="h-3.5 w-3.5" />
                        <span>Back to products</span>
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Edit Form -->
        <Form
            v-bind="ProductController.update.form(product.id)"
            class="flex w-full max-w-5xl min-w-0 flex-col gap-5 sm:gap-6"
            @success="editVersion = productVersion"
            v-slot="{ errors, processing }"
        >
            <input type="hidden" name="edit_version" :value="editVersion" />
            <div
                v-if="editVersion !== productVersion"
                class="rounded-xl border border-border bg-muted p-4 text-sm"
                role="status"
            >
                This product changed in another session. Loading the latest
                record will replace the values in this form.
                <Button
                    type="button"
                    variant="outline"
                    class="mt-2"
                    @click="reviewSavedProduct"
                >
                    Load latest product
                </Button>
            </div>

            <!-- Form Validation Summary Banner -->
            <div
                v-if="Object.keys(errors).length > 0"
                class="rounded-xl border border-status-danger/30 bg-status-danger/10 p-4 text-sm wrap-break-word text-status-danger"
                role="alert"
            >
                <div class="flex items-start gap-2 font-semibold">
                    <AlertCircle class="mt-0.5 size-4 shrink-0" />
                    <span
                        >We couldn't save your changes. Please fix the errors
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
                        Update the product code or name.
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
                            :default-value="product.sku"
                            class="rounded-lg font-mono uppercase"
                        />
                        <p class="text-xs text-muted-foreground">
                            Each product needs its own code. If you change it,
                            print new QR labels so scanning keeps working.
                        </p>
                        <InputError :message="errors.sku" />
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
                            :default-value="product.name"
                            class="rounded-lg"
                        />
                        <InputError :message="errors.name" />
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
                        Update where this product belongs and whether it is
                        available.
                    </p>
                </div>

                <div class="prism-panel-body grid grid-cols-1 gap-5">
                    <!-- Type (Disabled with clear explanation) -->
                    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
                        <Label
                            for="type-disabled"
                            class="gap-1 leading-snug text-foreground"
                        >
                            Product type
                        </Label>
                        <input
                            type="hidden"
                            name="type"
                            :value="product.type"
                        />
                        <Input
                            id="type-disabled"
                            :default-value="statusLabel(product.type)"
                            data-testid="product-type-input"
                            disabled
                            class="cursor-not-allowed rounded-lg bg-muted/50 font-medium text-foreground opacity-90"
                        />
                        <p class="text-xs text-muted-foreground">
                            You can't change the product type after adding a
                            product, because its stock batches and asset tags
                            depend on it.
                        </p>
                        <InputError :message="errors.type" />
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
                                :value="product.category_id ?? ''"
                            >
                                <option
                                    value=""
                                    :selected="!product.category_id"
                                >
                                    Select a category
                                </option>
                                <option
                                    v-for="c in categories"
                                    :key="c.id"
                                    :value="c.id"
                                    :selected="c.id === product.category_id"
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
                                :value="product.origin_id ?? ''"
                            >
                                <option value="" :selected="!product.origin_id">
                                    Select a source
                                </option>
                                <option
                                    v-for="s in origins"
                                    :key="s.id"
                                    :value="s.id"
                                    :selected="s.id === product.origin_id"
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
                                >Unit (optional)</Label
                            >
                            <select
                                id="unit_of_measurement_id"
                                name="unit_of_measurement_id"
                                :value="product.unit_of_measurement_id ?? ''"
                                class="prism-field truncate"
                            >
                                <option
                                    value=""
                                    :selected="!product.unit_of_measurement_id"
                                >
                                    Select a unit
                                </option>
                                <option
                                    v-for="unit in unitsOfMeasurement"
                                    :key="unit.id"
                                    :value="unit.id"
                                    :selected="
                                        unit.id ===
                                        product.unit_of_measurement_id
                                    "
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
                                :default-value="product.variant ?? ''"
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
                                :default-value="product.brand ?? ''"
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
                                :default-value="product.model ?? ''"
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
                                :default-value="product.color ?? ''"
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
                                :default-value="product.size ?? ''"
                                class="rounded-lg"
                            />
                            <InputError :message="errors.size" />
                        </div>
                    </div>

                    <label
                        v-if="product.type === 'asset'"
                        class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-border bg-muted/30 px-4 py-3 text-sm"
                    >
                        <input type="hidden" name="is_bookable" value="0" />
                        <input
                            type="checkbox"
                            name="is_bookable"
                            value="1"
                            :checked="product.is_bookable"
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
                            :value="product.is_active ? '1' : '0'"
                            required
                        >
                            <option value="1" :selected="product.is_active">
                                Active (available to select)
                            </option>
                            <option value="0" :selected="!product.is_active">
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
                        <Input
                            id="reorder_threshold"
                            name="reorder_threshold"
                            data-testid="product-reorder-threshold-input"
                            type="number"
                            min="0"
                            :default-value="
                                String(product.reorder_threshold ?? 0)
                            "
                            class="rounded-lg tabular-nums"
                        />
                        <p class="text-xs text-muted-foreground">
                            PRISM marks this supply as low stock when available
                            stock is at or below this number.
                        </p>
                        <InputError :message="errors.reorder_threshold" />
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
                                :value="product.supplier_id ?? ''"
                            >
                                <option
                                    value=""
                                    :selected="!product.supplier_id"
                                >
                                    Select a supplier
                                </option>
                                <option
                                    v-for="supplier in suppliers"
                                    :key="supplier.id"
                                    :value="supplier.id"
                                    :selected="
                                        supplier.id === product.supplier_id
                                    "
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
                                    :default-value="
                                        product.lead_time_days !== null
                                            ? String(product.lead_time_days)
                                            : ''
                                    "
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
                                :default-value="
                                    product.unit_price !== null
                                        ? String(product.unit_price)
                                        : ''
                                "
                                class="rounded-lg pl-8 tabular-nums"
                            />
                        </div>
                        <InputError :message="errors.unit_price" />
                    </div>
                </div>
            </div>

            <!-- Primary Form Actions -->
            <div
                class="prism-actions border-t border-border pt-4 sm:justify-end"
            >
                <Button variant="outline" as-child>
                    <Link :href="productsIndex()">Cancel</Link>
                </Button>
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="save-product-button"
                    data-testid="save-product-button"
                    class="px-6"
                >
                    <Save class="h-4 w-4" />
                    <span>{{ processing ? 'Saving…' : 'Save changes' }}</span>
                </Button>
            </div>
        </Form>

        <!-- Danger Zone (Visually Separated) -->
        <div
            v-if="can.delete"
            class="prism-panel w-full max-w-5xl overflow-hidden border-status-danger/30"
        >
            <div
                class="border-b border-status-danger/25 bg-status-danger/5 px-4 py-4 sm:px-6"
            >
                <h2 class="prism-section-title text-status-danger">
                    Remove this product
                </h2>
            </div>
            <div
                class="prism-panel-body flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="min-w-0 space-y-1">
                    <p class="text-sm font-medium text-foreground">
                        Move product to trash
                    </p>
                    <p class="text-sm text-muted-foreground">
                        This removes the product from your product list. An
                        administrator can restore it or delete it permanently
                        from Deleted products.
                    </p>
                </div>

                <Dialog v-model:open="dialogOpen">
                    <DialogTrigger as-child>
                        <Button
                            type="button"
                            variant="destructive"
                            data-testid="delete-product-button"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                            <span>Move to trash</span>
                        </Button>
                    </DialogTrigger>
                    <DialogContent class="sm:max-w-md">
                        <DialogHeader class="min-w-0">
                            <DialogTitle
                                class="flex items-start gap-2 leading-snug text-status-danger"
                            >
                                <Trash2 class="mt-0.5 size-5 shrink-0" />
                                <span>Move this product to trash?</span>
                            </DialogTitle>
                            <DialogDescription
                                class="text-sm text-muted-foreground"
                            >
                                <strong class="text-foreground tabular-nums">{{
                                    product.name
                                }}</strong>
                                <span class="font-mono text-xs">
                                    ({{ product.sku }})</span
                                >
                                will be removed from your product list. You can
                                restore it later from Deleted products.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="grid min-w-0 grid-cols-1 gap-4 py-2">
                            <div
                                class="grid min-w-0 grid-cols-1 content-start gap-2"
                            >
                                <Label
                                    for="deletion_reason"
                                    class="leading-snug"
                                >
                                    Reason (optional)
                                </Label>
                                <textarea
                                    id="deletion_reason"
                                    v-model="reason"
                                    placeholder="e.g. Replaced by a newer model"
                                    rows="3"
                                    class="prism-field min-h-20"
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <DialogClose as-child>
                                <Button variant="outline" @click="reason = ''">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button
                                variant="destructive"
                                @click="confirmDelete"
                            >
                                Move to trash
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </div>
    </div>
</template>
