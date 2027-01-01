<script setup lang="ts">
import {
    AlertTriangle,
    Check,
    Loader2,
    Package,
    Plus,
    Search,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { statusLabel } from '@/lib/statusLabels';
import { lookup as productLookupRoute } from '@/routes/inventory/products';

export type ProductLookupItem = {
    id: number;
    sku: string;
    name: string;
    variant: string | null;
    brand: string | null;
    model: string | null;
    color: string | null;
    size: string | null;
    unit: string | null;
    type: 'consumable' | 'asset';
    category_id: number | null;
    category: string | null;
    on_hand_qty: number;
    reorder_threshold: number;
    unit_price: number | null;
    is_active: boolean;
};

const props = withDefaults(
    defineProps<{
        open: boolean;
        title?: string;
        description?: string;
        typeFilter?: 'consumable' | 'asset' | 'all';
        onlyInStockDefault?: boolean;
        excludeSkus?: string[];
        closeOnSelect?: boolean;
    }>(),
    {
        title: 'Browse products',
        description: 'Find the products you need and add them here.',
        typeFilter: 'all',
        onlyInStockDefault: false,
        excludeSkus: () => [],
        closeOnSelect: false,
    },
);

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
    (e: 'select', product: ProductLookupItem, quantity: number): void;
}>();

const searchTerm = ref('');
const onlyInStock = ref(props.onlyInStockDefault);
const selectedType = ref<'consumable' | 'asset' | 'all'>(props.typeFilter);
const isLoading = ref(false);
const isLoadingMore = ref(false);
const products = ref<ProductLookupItem[]>([]);
const categoryOptions = ref<Array<{ id: number; name: string }>>([]);
const selectedCategory = ref('all');
const currentPage = ref(1);
const lastPage = ref(1);
const totalProducts = ref(0);
const errorMessage = ref('');
const itemQuantities = ref<Record<number, number>>({});
const addedFeedback = ref<Record<number, boolean>>({});

let searchDebounceTimer: ReturnType<typeof setTimeout> | undefined;
let activeRequest: AbortController | null = null;

async function fetchProducts(append = false): Promise<void> {
    if (!props.open) {
        return;
    }

    activeRequest?.abort();
    const controller = new AbortController();
    activeRequest = controller;
    errorMessage.value = '';
    isLoading.value = !append;
    isLoadingMore.value = append;

    try {
        const queryParams = new URLSearchParams();

        if (searchTerm.value.trim()) {
            queryParams.set('query', searchTerm.value.trim());
        }

        if (selectedType.value !== 'all') {
            queryParams.set('type', selectedType.value);
        }

        if (onlyInStock.value) {
            queryParams.set('in_stock_only', '1');
        }

        if (selectedCategory.value !== 'all') {
            queryParams.set('category_id', selectedCategory.value);
        }

        queryParams.set('limit', '30');
        queryParams.set('page', String(append ? currentPage.value + 1 : 1));

        const url = `${productLookupRoute.url()}?${queryParams.toString()}`;
        const response = await fetch(url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: controller.signal,
        });

        if (!response.ok) {
            throw new Error('Product lookup failed.');
        }

        const data = await response.json();
        const nextProducts = (data.products ?? []) as ProductLookupItem[];
        products.value = append
            ? [...products.value, ...nextProducts]
            : nextProducts;
        categoryOptions.value = data.category_options ?? [];
        currentPage.value = data.pagination?.current_page ?? 1;
        lastPage.value = data.pagination?.last_page ?? 1;
        totalProducts.value = data.pagination?.total ?? products.value.length;

        for (const item of products.value) {
            if (!itemQuantities.value[item.id]) {
                itemQuantities.value[item.id] = 1;
            }
        }
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        if (!append) {
            products.value = [];
        }

        errorMessage.value = "We couldn't load products. Please try again.";
    } finally {
        if (activeRequest === controller) {
            isLoading.value = false;
            isLoadingMore.value = false;
        }
    }
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            selectedType.value = props.typeFilter;
            void fetchProducts();
        } else {
            activeRequest?.abort();
        }
    },
);

watch([searchTerm, onlyInStock, selectedType, selectedCategory], () => {
    if (!props.open) {
        return;
    }

    clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        void fetchProducts();
    }, 280);
});

function handleSelect(product: ProductLookupItem): void {
    const enteredQuantity = Number(itemQuantities.value[product.id]);
    const qty = Number.isFinite(enteredQuantity)
        ? Math.min(1_000_000, Math.max(1, Math.trunc(enteredQuantity)))
        : 1;
    itemQuantities.value[product.id] = qty;
    emit('select', product, qty);

    if (props.closeOnSelect) {
        emit('update:open', false);

        return;
    }

    // Provide instant visual confirmation checkmark
    addedFeedback.value[product.id] = true;
    setTimeout(() => {
        addedFeedback.value[product.id] = false;
    }, 1800);
}

function stockBadgeClass(qty: number, reorderThreshold: number): string {
    if (qty <= 0) {
        return 'border-status-danger/25 bg-status-danger/10 text-status-danger';
    }

    if (qty <= reorderThreshold) {
        return 'border-status-warning/25 bg-status-warning/10 text-status-warning';
    }

    return 'border-status-success/25 bg-status-success/10 text-status-success';
}

const hasActiveFilters = computed(
    () =>
        Boolean(searchTerm.value) ||
        onlyInStock.value ||
        selectedType.value !== props.typeFilter ||
        selectedCategory.value !== 'all',
);

function isAlreadySelected(sku: string): boolean {
    return props.excludeSkus.includes(sku);
}

function resetFilters(): void {
    searchTerm.value = '';
    onlyInStock.value = props.onlyInStockDefault;
    selectedType.value = props.typeFilter;
    selectedCategory.value = 'all';
}

function refreshProducts(): void {
    if (props.open) {
        void fetchProducts();
    }
}

onMounted(() =>
    window.addEventListener('app:refresh-product-options', refreshProducts),
);
onBeforeUnmount(() => {
    window.removeEventListener('app:refresh-product-options', refreshProducts);
    clearTimeout(searchDebounceTimer);
    activeRequest?.abort();
});
</script>

<template>
    <Dialog :open="open" @update:open="$emit('update:open', $event)">
        <DialogContent
            class="flex flex-col gap-0 overflow-hidden p-0 pr-0 sm:max-h-[90dvh] sm:max-w-[min(48rem,calc(100%-2rem))] sm:pr-0"
        >
            <DialogHeader
                class="min-w-0 shrink-0 border-b border-border px-4 py-3 text-left sm:px-6 sm:py-4"
            >
                <div class="flex min-w-0 items-center gap-3 pr-10">
                    <div class="prism-icon-box hidden sm:flex">
                        <Package class="size-5" aria-hidden="true" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <DialogTitle class="prism-section-title">{{
                            title
                        }}</DialogTitle>
                        <DialogDescription
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{ description }}
                        </DialogDescription>
                    </div>
                </div>

                <!-- Search and Filters Bar -->
                <div class="mt-1 grid min-w-0 grid-cols-1 gap-2 sm:mt-2">
                    <div class="relative min-w-0">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            v-model="searchTerm"
                            type="search"
                            aria-label="Search products"
                            placeholder="Name or product code"
                            class="rounded-lg pr-10 pl-9 [&::-webkit-search-cancel-button]:appearance-none"
                            autofocus
                        />
                        <button
                            v-if="searchTerm"
                            type="button"
                            aria-label="Clear search"
                            class="absolute top-1/2 right-0 flex size-11 -translate-y-1/2 items-center justify-center rounded-lg text-muted-foreground hover:text-foreground sm:size-9"
                            @click="searchTerm = ''"
                        >
                            <X class="size-4" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                        <label
                            class="flex min-h-11 flex-auto cursor-pointer items-center justify-center gap-2 rounded-lg border border-input bg-muted/30 px-3 text-sm font-medium whitespace-nowrap transition-colors hover:bg-muted/60 sm:min-h-9 sm:flex-none"
                        >
                            <Checkbox
                                :model-value="onlyInStock"
                                @update:model-value="
                                    onlyInStock = $event === true
                                "
                            />
                            <span>In stock only</span>
                        </label>

                        <select
                            v-if="props.typeFilter === 'all'"
                            v-model="selectedType"
                            aria-label="Filter by product type"
                            class="prism-field flex-1 basis-28 py-1 sm:w-auto sm:flex-none sm:basis-auto"
                        >
                            <option value="all">All types</option>
                            <option value="consumable">Supplies</option>
                            <option value="asset">Assets</option>
                        </select>
                        <Badge
                            v-else
                            variant="outline"
                            class="min-h-11 flex-auto rounded-lg px-3 sm:min-h-9 sm:flex-none"
                        >
                            {{
                                props.typeFilter === 'consumable'
                                    ? 'Supplies only'
                                    : 'Assets only'
                            }}
                        </Badge>

                        <select
                            v-model="selectedCategory"
                            aria-label="Filter by product category"
                            class="prism-field flex-1 basis-40 py-1 sm:w-auto sm:max-w-60 sm:flex-none sm:basis-auto"
                        >
                            <option value="all">All categories</option>
                            <option
                                v-for="category in categoryOptions"
                                :key="category.id"
                                :value="String(category.id)"
                            >
                                {{ category.name }}
                            </option>
                        </select>
                    </div>
                </div>
            </DialogHeader>

            <!-- Results List -->
            <div
                class="max-h-[560px] min-h-0 min-w-0 flex-1 overflow-y-auto overscroll-contain px-4 py-3 sm:px-6 sm:py-4"
            >
                <div
                    v-if="isLoading"
                    class="flex flex-col items-center justify-center py-12 text-muted-foreground"
                >
                    <Loader2
                        class="size-8 animate-spin text-primary"
                        aria-hidden="true"
                    />
                    <span class="mt-3 text-sm">Loading products…</span>
                </div>

                <div
                    v-else-if="errorMessage"
                    role="alert"
                    class="flex flex-col items-center justify-center py-12 text-center"
                >
                    <div
                        class="prism-icon-box border-status-danger/25 bg-status-danger/10 text-status-danger"
                    >
                        <AlertTriangle class="size-5" aria-hidden="true" />
                    </div>
                    <h3 class="mt-3 text-sm font-semibold">
                        Products unavailable
                    </h3>
                    <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                        {{ errorMessage }}
                    </p>
                    <Button
                        variant="outline"
                        size="sm"
                        class="mt-4"
                        @click="fetchProducts()"
                    >
                        Try again
                    </Button>
                </div>

                <div
                    v-else-if="products.length === 0"
                    class="flex flex-col items-center justify-center py-12 text-center"
                >
                    <div class="prism-icon-box text-muted-foreground">
                        <Search class="size-5" aria-hidden="true" />
                    </div>
                    <h3 class="mt-3 text-sm font-semibold">
                        {{
                            hasActiveFilters
                                ? 'No matching products'
                                : 'No products yet'
                        }}
                    </h3>
                    <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                        {{
                            hasActiveFilters
                                ? 'Try a different search or clear your filters.'
                                : 'Active products will appear here once they are added.'
                        }}
                    </p>
                    <Button
                        v-if="hasActiveFilters"
                        variant="ghost"
                        size="sm"
                        class="mt-3 text-primary"
                        @click="resetFilters"
                    >
                        Clear filters
                    </Button>
                </div>

                <div v-else class="space-y-2">
                    <div
                        v-for="product in products"
                        :key="product.id"
                        class="group flex min-w-0 flex-col justify-between gap-3 rounded-xl border border-border p-3 transition-colors hover:border-primary/40 sm:flex-row sm:items-center sm:p-4"
                        :class="
                            product.on_hand_qty <= 0
                                ? 'bg-muted/40'
                                : 'bg-background'
                        "
                    >
                        <div class="min-w-0 flex-1 wrap-break-word">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="min-w-0 text-sm font-medium text-foreground"
                                >
                                    {{ product.name }}
                                </span>
                                <Badge
                                    variant="outline"
                                    class="block max-w-full truncate font-mono font-medium"
                                    :title="`Product code: ${product.sku}`"
                                >
                                    {{ product.sku }}
                                </Badge>
                                <Badge
                                    v-if="product.type === 'asset'"
                                    variant="outline"
                                    class="border-status-info/25 bg-status-info/10 font-medium text-status-info"
                                >
                                    {{ statusLabel(product.type) }}
                                </Badge>
                            </div>

                            <p
                                v-if="
                                    product.variant ||
                                    product.brand ||
                                    product.model
                                "
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{
                                    [
                                        product.variant,
                                        product.brand,
                                        product.model,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}
                            </p>

                            <div
                                class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-muted-foreground"
                            >
                                <span
                                    v-if="product.category"
                                    class="inline-flex min-w-0 flex-wrap items-center gap-1"
                                >
                                    <span>Category:</span>
                                    <span
                                        class="min-w-0 font-medium text-foreground"
                                        >{{ product.category }}</span
                                    >
                                </span>
                                <span
                                    class="inline-flex min-w-0 flex-wrap items-center gap-1.5"
                                >
                                    <span>In stock:</span>
                                    <span
                                        class="prism-pill"
                                        :class="
                                            stockBadgeClass(
                                                product.on_hand_qty,
                                                product.reorder_threshold,
                                            )
                                        "
                                    >
                                        {{ product.on_hand_qty
                                        }}{{
                                            product.unit
                                                ? ` ${product.unit}`
                                                : ''
                                        }}
                                    </span>
                                </span>
                                <span
                                    v-if="isAlreadySelected(product.sku)"
                                    class="text-xs font-medium text-primary"
                                >
                                    Already added. Adding again updates the
                                    quantity.
                                </span>
                            </div>
                        </div>

                        <!-- Action controls: Quantity + Add Button -->
                        <div class="flex shrink-0 items-center gap-2">
                            <div class="flex items-center gap-1">
                                <Label
                                    :for="`qty-${product.id}`"
                                    class="sr-only"
                                    >Quantity</Label
                                >
                                <Input
                                    :id="`qty-${product.id}`"
                                    v-model.number="itemQuantities[product.id]"
                                    type="number"
                                    min="1"
                                    max="1000000"
                                    class="w-20 rounded-lg text-center font-medium tabular-nums"
                                />
                            </div>

                            <Button
                                class="min-w-24 flex-1 sm:flex-none"
                                :variant="
                                    addedFeedback[product.id]
                                        ? 'default'
                                        : 'secondary'
                                "
                                @click="handleSelect(product)"
                            >
                                <template v-if="addedFeedback[product.id]">
                                    <Check class="size-4" aria-hidden="true" />
                                    <span>Added</span>
                                </template>
                                <template v-else>
                                    <Plus class="size-4" aria-hidden="true" />
                                    <span>Add</span>
                                </template>
                            </Button>
                        </div>
                    </div>

                    <div
                        v-if="currentPage < lastPage"
                        class="flex justify-center pt-2"
                    >
                        <Button
                            variant="outline"
                            size="sm"
                            :disabled="isLoadingMore"
                            @click="fetchProducts(true)"
                        >
                            <Loader2
                                v-if="isLoadingMore"
                                class="size-4 animate-spin"
                                aria-hidden="true"
                            />
                            {{
                                isLoadingMore
                                    ? 'Loading…'
                                    : 'Show more products'
                            }}
                        </Button>
                    </div>
                </div>
            </div>

            <DialogFooter
                class="flex shrink-0 flex-row flex-wrap items-center justify-between gap-3 border-t border-border bg-muted/20 px-4 py-3 sm:justify-between sm:px-6"
            >
                <div
                    class="min-w-0 flex-1 text-xs text-muted-foreground tabular-nums"
                    aria-live="polite"
                >
                    Showing {{ products.length }} of {{ totalProducts }}
                    {{ totalProducts === 1 ? 'product' : 'products' }}
                </div>
                <Button
                    variant="outline"
                    class="px-5"
                    @click="$emit('update:open', false)"
                >
                    Done
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
