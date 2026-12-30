<script setup lang="ts">
import { PackageCheck } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';

defineProps<{
    populatedLines: number;
    totalConsumableQty: number;
    totalAssetTags: number;
    processing: boolean;
}>();
</script>

<template>
    <div
        class="mt-6 flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-muted/30 p-4 sm:flex-row sm:items-center sm:justify-between"
    >
        <div
            class="flex min-w-0 flex-wrap items-center gap-x-5 gap-y-2 text-sm text-muted-foreground tabular-nums"
        >
            <span>
                Items:
                <strong class="text-foreground">{{ populatedLines }}</strong>
            </span>
            <span>
                Supply quantity:
                <strong class="text-foreground">{{
                    totalConsumableQty
                }}</strong>
            </span>
            <span>
                Asset tags:
                <strong class="text-foreground">{{ totalAssetTags }}</strong>
            </span>
        </div>

        <Button type="submit" :disabled="processing" class="w-full sm:w-auto">
            <PackageCheck aria-hidden="true" class="size-4" />
            {{ processing ? 'Receiving items…' : 'Receive all items' }}
        </Button>
    </div>
</template>
