<script setup lang="ts">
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
    requisitionId: number | null;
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
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Move this request to trash?</DialogTitle>
                <DialogDescription>
                    Request <strong>#{{ requisitionId }}</strong> will be
                    removed from the list. It can be restored later if needed.
                </DialogDescription>
            </DialogHeader>
            <div class="grid min-w-0 grid-cols-1 gap-4">
                <div class="grid min-w-0 grid-cols-1 gap-2">
                    <Label for="delete-reason"
                        >Reason
                        <span class="text-status-danger" aria-hidden="true"
                            >*</span
                        ></Label
                    >
                    <Select
                        :model-value="reason"
                        @update:model-value="
                            emit('update:reason', String($event ?? ''))
                        "
                    >
                        <SelectTrigger
                            id="delete-reason"
                            class="w-full min-w-0"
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
                <div v-if="isOtherReason" class="grid min-w-0 gap-2">
                    <Label for="delete-reason-custom"
                        >Your reason
                        <span class="text-status-danger" aria-hidden="true"
                            >*</span
                        ></Label
                    >
                    <textarea
                        id="delete-reason-custom"
                        :value="customReason"
                        placeholder="Tell us why this request should be removed"
                        rows="3"
                        class="prism-field min-h-20 sm:min-h-20"
                        @input="
                            emit(
                                'update:customReason',
                                ($event.target as HTMLTextAreaElement).value,
                            )
                        "
                    ></textarea>
                </div>
            </div>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary">Cancel</Button>
                </DialogClose>
                <Button
                    variant="destructive"
                    :disabled="!canConfirmDelete"
                    @click="emit('confirm')"
                    >Move to trash</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
