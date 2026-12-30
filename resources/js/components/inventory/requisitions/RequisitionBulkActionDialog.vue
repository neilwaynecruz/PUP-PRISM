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

defineProps<{
    open: boolean;
    pendingBulkAction: 'approve' | 'issue' | null;
    selectedCount: number;
    approvableCount: number;
    issuableCount: number;
    processing: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
}>();

function requestCount(count: number, qualifier = ''): string {
    const noun = count === 1 ? 'request' : 'requests';

    return qualifier ? `${count} ${qualifier} ${noun}` : `${count} ${noun}`;
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{
                        pendingBulkAction === 'approve'
                            ? `Approve ${requestCount(approvableCount)}?`
                            : `Release items for ${requestCount(issuableCount)}?`
                    }}
                </DialogTitle>
                <DialogDescription>
                    <template v-if="pendingBulkAction === 'approve'">
                        The supply office will be able to release the items in
                        <strong>{{
                            requestCount(approvableCount, 'submitted')
                        }}</strong
                        >.
                        <span
                            v-if="selectedCount > approvableCount"
                            class="mt-2 block text-xs text-muted-foreground"
                        >
                            We'll skip
                            {{
                                requestCount(
                                    selectedCount - approvableCount,
                                    'selected',
                                )
                            }}
                            that
                            {{
                                selectedCount - approvableCount === 1
                                    ? "isn't"
                                    : "aren't"
                            }}
                            waiting for approval.
                        </span>
                    </template>
                    <template v-else>
                        We'll release items for
                        <strong>{{
                            requestCount(issuableCount, 'approved')
                        }}</strong>
                        based on available stock.
                        <span
                            v-if="selectedCount > issuableCount"
                            class="mt-2 block text-xs text-muted-foreground"
                        >
                            We'll skip
                            {{
                                requestCount(
                                    selectedCount - issuableCount,
                                    'selected',
                                )
                            }}
                            that
                            {{
                                selectedCount - issuableCount === 1
                                    ? "isn't"
                                    : "aren't"
                            }}
                            ready for release.
                        </span>
                    </template>
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary" :disabled="processing"
                        >Cancel</Button
                    >
                </DialogClose>
                <Button
                    :disabled="
                        processing ||
                        (pendingBulkAction === 'approve'
                            ? approvableCount === 0
                            : issuableCount === 0)
                    "
                    class="tabular-nums"
                    @click="emit('confirm')"
                >
                    {{
                        pendingBulkAction === 'approve'
                            ? processing
                                ? 'Approving…'
                                : `Approve (${approvableCount})`
                            : processing
                              ? 'Releasing…'
                              : `Release (${issuableCount})`
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
