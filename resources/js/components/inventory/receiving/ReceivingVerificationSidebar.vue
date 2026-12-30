<script setup lang="ts">
import { PackageCheck } from 'lucide-vue-next';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export type ReceivingProductSummary = {
    id: number;
    sku: string;
    name: string;
    type?: 'consumable' | 'asset' | string | null;
    on_hand_qty?: number;
};

defineProps<{
    sku: string;
    referenceNo: string;
    qty: string;
    processing: boolean;
    matchedProduct: ReceivingProductSummary | null;
}>();
</script>

<template>
    <aside
        class="flex min-w-0 flex-col gap-4 xl:sticky xl:top-20 xl:self-start"
    >
        <div class="prism-panel prism-panel-body">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="prism-section-title">Summary</span>
                <Badge variant="outline">Single item</Badge>
            </div>

            <dl class="mt-4 space-y-3 border-b border-border pb-4 text-sm">
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="shrink-0 text-muted-foreground">Product code</dt>
                    <dd
                        class="min-w-0 text-right font-mono font-semibold wrap-break-word"
                    >
                        {{ sku.trim() || '—' }}
                    </dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="shrink-0 text-muted-foreground">Product</dt>
                    <dd
                        class="min-w-0 truncate font-medium text-foreground"
                        :title="matchedProduct?.name || undefined"
                    >
                        {{
                            matchedProduct?.name ||
                            (sku.trim() ? 'No match found' : 'Not selected')
                        }}
                    </dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="shrink-0 text-muted-foreground">
                        Reference number
                    </dt>
                    <dd
                        class="min-w-0 text-right font-medium wrap-break-word text-foreground"
                    >
                        {{ referenceNo.trim() || '—' }}
                    </dd>
                </div>
                <div
                    v-if="matchedProduct"
                    class="flex items-baseline justify-between gap-4"
                >
                    <dt class="text-muted-foreground">In stock</dt>
                    <dd class="font-mono font-semibold tabular-nums">
                        {{ matchedProduct.on_hand_qty ?? 0 }}
                    </dd>
                </div>
                <div
                    v-if="
                        matchedProduct &&
                        matchedProduct.type === 'consumable' &&
                        Number(qty || 0) > 0
                    "
                    class="flex items-baseline justify-between gap-4"
                >
                    <dt class="text-muted-foreground">Stock after receiving</dt>
                    <dd
                        class="text-right font-mono font-bold text-status-success tabular-nums"
                    >
                        {{
                            (matchedProduct.on_hand_qty ?? 0) + Number(qty || 0)
                        }}
                        (+{{ Number(qty || 0) }})
                    </dd>
                </div>
            </dl>

            <Button
                type="submit"
                :disabled="processing"
                data-testid="receive-stock-button"
                class="mt-4 w-full"
            >
                <PackageCheck aria-hidden="true" class="size-4" />
                {{ processing ? 'Receiving stock…' : 'Receive stock' }}
            </Button>
        </div>
    </aside>
</template>
