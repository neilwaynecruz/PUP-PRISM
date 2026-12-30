<script setup lang="ts">
import { useId } from 'vue';
import OcrAssistButton from '@/components/inventory/OcrAssistButton.vue';
import { Input } from '@/components/ui/input';
defineProps<{ tags: string[] }>();
const serials = defineModel<Record<string, string>>({ required: true });
const id = useId();
</script>

<template>
    <div
        v-if="tags.length"
        class="grid min-w-0 grid-cols-1 gap-4 rounded-lg border border-border p-3 sm:p-4"
    >
        <p class="text-sm text-muted-foreground">
            Serial numbers are optional and separate from asset tags. Check each
            one against the actual item.
        </p>
        <div
            v-for="(tag, index) in tags"
            :key="`${tag}-${index}`"
            class="grid min-w-0 grid-cols-1 gap-2"
        >
            <label
                :for="`${id}-${index}`"
                class="text-sm font-medium wrap-break-word"
                >Serial number for {{ tag }} (optional)</label
            >
            <Input
                :id="`${id}-${index}`"
                v-model="serials[tag]"
                :maxlength="120"
                autocomplete="off"
            />
            <OcrAssistButton
                label="Scan serial number"
                :title="`Scan serial number for ${tag}`"
                description="Check the serial number from the label. This won't change the asset tag or receive the item."
                field-label="Serial number"
                submit-label="Use serial number"
                help="Only the serial number for this asset will change. Check it against the actual label before you receive the item."
                @reviewed="serials[tag] = $event.slice(0, 120)"
            />
        </div>
    </div>
</template>
