<script setup lang="ts">
import { Trash2 } from 'lucide-vue-next';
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

type DeletionReasonOption = {
    value: string;
    label: string;
};

defineProps<{
    open: boolean;
    productName: string | null;
    productSku: string | null;
    reason: string;
    customReason: string;
    deletionReasons: DeletionReasonOption[];
    isOtherReason: boolean;
    canConfirmDelete: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    'update:reason': [value: string];
    'update:customReason': [value: string];
    confirm: [];
}>();
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <DialogHeader class="min-w-0">
                <DialogTitle
                    class="flex items-start gap-2 leading-snug text-status-danger"
                >
                    <Trash2 class="mt-0.5 size-5 shrink-0" />
                    <span>Move this product to trash?</span>
                </DialogTitle>
                <DialogDescription class="wrap-break-word">
                    <strong class="text-foreground tabular-nums">{{
                        productName
                    }}</strong>
                    <span v-if="productSku" class="font-mono text-xs">
                        ({{ productSku }})</span
                    >
                    will be removed from your product list. You can restore it
                    later from Deleted products.
                </DialogDescription>
            </DialogHeader>

            <div class="grid min-w-0 grid-cols-1 gap-4 py-2">
                <div class="grid min-w-0 grid-cols-1 gap-2">
                    <Label for="delete-reason" class="gap-1 leading-snug">
                        Reason
                        <span class="text-status-danger">*</span>
                    </Label>
                    <Select
                        :model-value="reason"
                        @update:model-value="
                            emit('update:reason', String($event ?? ''))
                        "
                    >
                        <SelectTrigger
                            id="delete-reason"
                            class="w-full min-w-0 rounded-lg"
                        >
                            <SelectValue placeholder="Select a reason" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in deletionReasons"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div
                    v-if="isOtherReason"
                    class="grid min-w-0 grid-cols-1 gap-2"
                >
                    <Label
                        for="delete-reason-custom"
                        class="gap-1 leading-snug"
                    >
                        Describe the reason
                        <span class="text-status-danger">*</span>
                    </Label>
                    <textarea
                        id="delete-reason-custom"
                        :value="customReason"
                        placeholder="e.g. Replaced by a newer model"
                        rows="3"
                        class="prism-field min-h-20"
                        @input="
                            emit(
                                'update:customReason',
                                ($event.target as HTMLTextAreaElement).value,
                            )
                        "
                    />
                </div>
            </div>

            <DialogFooter>
                <DialogClose as-child>
                    <Button variant="outline">Cancel</Button>
                </DialogClose>
                <Button
                    variant="destructive"
                    :disabled="!canConfirmDelete"
                    @click="emit('confirm')"
                >
                    Move to trash
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
