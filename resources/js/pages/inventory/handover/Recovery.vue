<script setup lang="ts">
defineOptions({ name: 'HandoverRecoveryPage' });

import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { performAccountSwitch } from '@/lib/logout';
import { dashboard } from '@/routes';
import { mine } from '@/routes/inventory/handover';

defineProps<{ title: string; message: string; can_switch: boolean }>();
</script>

<template>
    <div class="prism-page" data-testid="handover-recovery-page">
        <Head :title="title" />
        <section
            class="prism-panel prism-panel-body w-full max-w-2xl space-y-4"
            aria-labelledby="recovery-title"
        >
            <p class="text-sm font-medium text-primary">Handover</p>
            <h1
                id="recovery-title"
                class="font-display text-2xl leading-tight font-normal tracking-[-0.02em] text-balance wrap-break-word"
            >
                {{ title }}
            </h1>
            <p class="text-sm leading-relaxed text-muted-foreground">
                {{ message }}
            </p>
            <p v-if="can_switch" class="text-sm text-muted-foreground">
                Switching accounts signs you out. The recipient must then sign
                in with their own account. The handover won't be accepted
                automatically.
            </p>
            <div class="prism-actions">
                <Button
                    v-if="can_switch"
                    type="button"
                    @click="performAccountSwitch(true)"
                    >Switch account</Button
                >
                <Button as-child :variant="can_switch ? 'outline' : 'default'"
                    ><Link :href="mine()">Go to my handovers</Link></Button
                >
                <Button as-child variant="outline"
                    ><Link :href="dashboard()">Back to dashboard</Link></Button
                >
            </div>
        </section>
    </div>
</template>
