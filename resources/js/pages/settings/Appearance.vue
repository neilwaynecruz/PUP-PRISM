<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';

defineOptions({
    name: 'AppearanceSettingsPage',
    layout: {
        breadcrumbs: [
            { title: 'Settings', href: editProfile() },
            { title: 'Appearance', href: edit() },
        ],
    },
});
</script>

<template>
    <Head title="Appearance settings" />

    <div class="flex min-w-0 flex-col gap-6">
        <Heading
            variant="small"
            :level="2"
            title="Appearance"
            description="Choose a light or dark theme, or select System to match your device."
        />
        <AppearanceTabs />
    </div>
</template>
