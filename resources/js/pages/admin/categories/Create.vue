<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import CategoryController from '@/actions/App/Http/Controllers/Admin/CategoryController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create, index } from '@/routes/admin/categories';

defineOptions({
    name: 'CategoryCreatePage',
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: index() },
            { title: 'Categories', href: index() },
            { title: 'Add', href: create() },
        ],
    },
});
const form = useForm({ name: '', is_active: true });
</script>

<template>
    <Head title="Add category" />
    <div class="prism-page">
        <Heading
            variant="small"
            title="Add category"
            description="Add a category to group related products."
        />
        <form
            class="prism-panel prism-panel-body grid w-full max-w-xl grid-cols-1 gap-4"
            @submit.prevent="form.post(CategoryController.store().url)"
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
                    form.processing ? 'Saving…' : 'Add category'
                }}</Button>
            </div>
        </form>
    </div>
</template>
