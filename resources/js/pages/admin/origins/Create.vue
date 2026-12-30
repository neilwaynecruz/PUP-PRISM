<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import OriginController from '@/actions/App/Http/Controllers/Admin/OriginController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create, index } from '@/routes/admin/origins';

defineOptions({
    name: 'OriginCreatePage',
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: index() },
            { title: 'Sources', href: index() },
            { title: 'Add', href: create() },
        ],
    },
});
const form = useForm({ name: '', is_active: true });
</script>

<template>
    <Head title="Add source" />
    <div class="prism-page">
        <Heading
            variant="small"
            title="Add source"
            description="Add a source to record where products come from."
        />
        <form
            class="prism-panel prism-panel-body grid w-full max-w-xl grid-cols-1 gap-4"
            @submit.prevent="form.post(OriginController.store().url)"
        >
            <div class="grid min-w-0 gap-2">
                <Label for="name">Name</Label>
                <Input id="name" v-model="form.name" required />
                <InputError :message="form.errors.name" />
            </div>
            <label
                class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border border-border bg-muted/30 px-3 text-sm font-medium sm:min-h-9"
            >
                <input
                    v-model="form.is_active"
                    type="checkbox"
                    class="size-4 shrink-0 rounded border-input accent-primary"
                />
                Active
            </label>
            <div class="prism-actions pt-2 sm:justify-end">
                <Button variant="ghost" as-child
                    ><Link :href="index()">Cancel</Link></Button
                >
                <Button :disabled="form.processing">{{
                    form.processing ? 'Saving…' : 'Add source'
                }}</Button>
            </div>
        </form>
    </div>
</template>
