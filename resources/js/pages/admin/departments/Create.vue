<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import DepartmentController from '@/actions/App/Http/Controllers/Admin/DepartmentController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create, index } from '@/routes/admin/departments';

defineOptions({
    name: 'DepartmentCreatePage',
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: index() },
            { title: 'Departments', href: index() },
            { title: 'Add', href: create() },
        ],
    },
});

const form = useForm({ name: '', code: '', is_active: true });
</script>

<template>
    <Head title="Add department" />
    <div class="prism-page">
        <Heading
            variant="small"
            title="Add department"
            description="Add a department or office so you can assign positions to it."
        />
        <form
            class="prism-panel prism-panel-body grid w-full max-w-xl grid-cols-1 gap-4"
            @submit.prevent="form.post(DepartmentController.store().url)"
        >
            <div class="grid min-w-0 gap-2">
                <Label for="name">Name</Label>
                <Input id="name" v-model="form.name" required />
                <InputError :message="form.errors.name" />
            </div>
            <div class="grid min-w-0 gap-2">
                <Label for="code">Code (optional)</Label>
                <Input id="code" v-model="form.code" />
                <InputError :message="form.errors.code" />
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
                    form.processing ? 'Saving…' : 'Add department'
                }}</Button>
            </div>
        </form>
    </div>
</template>
