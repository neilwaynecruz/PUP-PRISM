<script setup lang="ts">
import { AlertTriangle, Printer } from 'lucide-vue-next';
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type CategoryOption = {
    id: number;
    name: string;
};

defineProps<{
    labelScopeDialogOpen: boolean;
    bulkCategoryDialogOpen: boolean;
    bulkCategoryId: string;
    bulkActionDialogOpen: boolean;
    pendingBulkAction: 'activate' | 'deactivate' | null;
    selectedCount: number;
    categories: CategoryOption[];
    bulkActionProcessing: boolean;
}>();

const emit = defineEmits<{
    'update:labelScopeDialogOpen': [value: boolean];
    'update:bulkCategoryDialogOpen': [value: boolean];
    'update:bulkCategoryId': [value: string];
    'update:bulkActionDialogOpen': [value: boolean];
    confirmFilteredLabels: [];
    confirmBulkCategory: [];
    confirmBulkAction: [];
}>();
</script>

<template>
    <div>
        <!-- Print QR Labels for Filtered Products Scope Dialog -->
        <Dialog
            :open="labelScopeDialogOpen"
            @update:open="emit('update:labelScopeDialogOpen', $event)"
        >
            <DialogContent class="sm:max-w-lg">
                <DialogHeader class="min-w-0">
                    <DialogTitle class="flex items-start gap-2 leading-snug">
                        <Printer class="mt-0.5 size-5 shrink-0 text-primary" />
                        <span>Print labels for all matching products?</span>
                    </DialogTitle>
                    <DialogDescription class="wrap-break-word">
                        You haven't selected any products. We'll prepare one QR
                        label for each product that matches your search, type,
                        category, and status filters. Only active products are
                        included unless you filter by status. You can print up
                        to 500 labels at a time.
                    </DialogDescription>
                </DialogHeader>

                <div
                    class="rounded-lg border border-status-warning/25 bg-status-warning/10 p-4 text-sm text-foreground"
                >
                    <div class="flex items-start gap-2">
                        <AlertTriangle
                            class="mt-0.5 h-4 w-4 shrink-0 text-status-warning"
                        />
                        <div>
                            To print labels for specific products, cancel and
                            select them first.
                        </div>
                    </div>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button @click="emit('confirmFilteredLabels')">
                        Preview labels
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Bulk Change Category Dialog -->
        <Dialog
            :open="bulkCategoryDialogOpen"
            @update:open="emit('update:bulkCategoryDialogOpen', $event)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader class="min-w-0">
                    <DialogTitle class="leading-snug"
                        >Change category</DialogTitle
                    >
                    <DialogDescription class="wrap-break-word">
                        The category you select will apply to
                        <strong class="text-foreground"
                            >{{ selectedCount }} selected
                            {{
                                selectedCount === 1 ? 'product' : 'products'
                            }}</strong
                        >.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid min-w-0 grid-cols-1 gap-4 py-2">
                    <div class="grid min-w-0 grid-cols-1 gap-2">
                        <Label for="bulk-category" class="gap-1 leading-snug">
                            Category
                            <span class="text-status-danger">*</span>
                        </Label>
                        <Select
                            :model-value="bulkCategoryId"
                            @update:model-value="
                                emit(
                                    'update:bulkCategoryId',
                                    String($event ?? ''),
                                )
                            "
                        >
                            <SelectTrigger
                                id="bulk-category"
                                class="w-full min-w-0 rounded-lg"
                            >
                                <SelectValue placeholder="Select a category" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="c in categories"
                                    :key="c.id"
                                    :value="String(c.id)"
                                >
                                    {{ c.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button
                            variant="outline"
                            :disabled="bulkActionProcessing"
                        >
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        :disabled="!bulkCategoryId || bulkActionProcessing"
                        @click="emit('confirmBulkCategory')"
                    >
                        {{
                            bulkActionProcessing
                                ? 'Updating…'
                                : 'Change category'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Bulk Activate / Deactivate Confirmation Dialog -->
        <Dialog
            :open="bulkActionDialogOpen"
            @update:open="emit('update:bulkActionDialogOpen', $event)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader class="min-w-0">
                    <DialogTitle class="leading-snug">
                        {{
                            pendingBulkAction === 'activate'
                                ? 'Activate selected products?'
                                : 'Deactivate selected products?'
                        }}
                    </DialogTitle>
                    <DialogDescription class="wrap-break-word">
                        <strong class="text-foreground"
                            >{{ selectedCount }} selected
                            {{
                                selectedCount === 1 ? 'product' : 'products'
                            }}</strong
                        >
                        {{
                            pendingBulkAction === 'activate'
                                ? 'will be available to select across PRISM.'
                                : 'will be hidden when people select products. Existing records stay, and you can activate inactive products again later.'
                        }}
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button
                            variant="outline"
                            :disabled="bulkActionProcessing"
                        >
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        :disabled="bulkActionProcessing"
                        @click="emit('confirmBulkAction')"
                    >
                        {{
                            bulkActionProcessing
                                ? 'Updating…'
                                : pendingBulkAction === 'activate'
                                  ? 'Activate'
                                  : 'Deactivate'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
