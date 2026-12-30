<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import PositionController from '@/actions/App/Http/Controllers/Admin/PositionController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create, index } from '@/routes/admin/positions';

defineProps<{ departments: { id: number; name: string }[] }>();
defineOptions({
    name: 'PositionCreatePage',
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: index() },
            { title: 'Positions', href: index() },
            { title: 'Add', href: create() },
        ],
    },
});

const form = useForm({
    department_id: '',
    title: '',
    code: '',
    is_active: true,
});
</script>

<template>
    <Head title="Add position" />
    <div class="prism-page">
        <Heading
            variant="small"
            title="Add position"
            description="Add a position under an active department."
        />
        <form
            class="prism-panel prism-panel-body grid w-full max-w-xl grid-cols-1 gap-4"
            @submit.prevent="form.post(PositionController.store().url)"
        >
            <div class="grid min-w-0 gap-2">
                <Label for="department_id">Department</Label>
                <select
                    id="department_id"
                    v-model="form.department_id"
                    class="prism-field"
                    required
                >
                    <option value="">Select a department</option>
                    <option
                        v-for="dept in departments"
                        :key="dept.id"
                        :value="String(dept.id)"
                    >
                        {{ dept.name }}
                    </option>
                </select>
                <InputError :message="form.errors.department_id" />
            </div>

            <div class="grid min-w-0 gap-2">
                <Label for="title">Title</Label>
                <Input id="title" v-model="form.title" required />
                <InputError :message="form.errors.title" />
            </div>

            <div class="grid min-w-0 gap-2">
                <Label for="code">Code</Label>
                <Input id="code" v-model="form.code" required />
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
                    form.processing ? 'Saving…' : 'Add position'
                }}</Button>
            </div>
        </form>
    </div>
</template>
