<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PositionController from '@/actions/App/Http/Controllers/Admin/PositionController';
import MasterDataImpactPanel from '@/components/admin/MasterDataImpactPanel.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { deactivate, destroy, edit, index } from '@/routes/admin/positions';

const props = defineProps<{
    position: {
        id: number;
        department_id: number;
        title: string;
        code: string;
        is_active: boolean;
        department: string | null;
    };
    departments: { id: number; name: string; is_active: boolean }[];
    usage: Record<string, number>;
    impactWarnings: string[];
    can: { delete: boolean; deactivate: boolean };
}>();

defineOptions({
    name: 'PositionEditPage',
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: index() },
            { title: 'Positions', href: index() },
            { title: 'Edit', href: edit(0) },
        ],
    },
});

const form = useForm({
    department_id: String(props.position.department_id),
    title: props.position.title,
    code: props.position.code,
    is_active: props.position.is_active,
});
</script>

<template>
    <Head :title="position.title" />
    <div class="prism-page">
        <Heading
            variant="small"
            class="min-w-0 wrap-break-word"
            :title="position.title"
            :description="
                position.department
                    ? `Update this position in ${position.department} or change whether it is active.`
                    : 'Update this position or change whether it is active.'
            "
        />
        <div
            class="grid grid-cols-1 items-start gap-4 sm:gap-6 xl:grid-cols-[minmax(0,36rem)_minmax(0,28rem)]"
        >
            <MasterDataImpactPanel
                class="max-w-xl xl:col-start-2 xl:row-start-1"
                :warnings="impactWarnings"
                :usage="usage"
            />
            <form
                class="prism-panel prism-panel-body grid w-full max-w-xl grid-cols-1 gap-4 xl:col-start-1 xl:row-start-1"
                @submit.prevent="
                    form.put(PositionController.update(position.id).url)
                "
            >
                <div class="grid min-w-0 gap-2">
                    <Label for="department_id">Department</Label>
                    <select
                        id="department_id"
                        v-model="form.department_id"
                        class="prism-field"
                        required
                    >
                        <option
                            v-for="dept in departments"
                            :key="dept.id"
                            :value="String(dept.id)"
                        >
                            {{ dept.name
                            }}<template v-if="!dept.is_active">
                                (inactive)</template
                            >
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
                <div class="flex flex-col gap-4 border-t border-border pt-4">
                    <div class="prism-actions sm:justify-end">
                        <Button variant="ghost" as-child
                            ><Link :href="index()">Cancel</Link></Button
                        >
                        <Button :disabled="form.processing">{{
                            form.processing ? 'Saving…' : 'Save changes'
                        }}</Button>
                    </div>
                    <div class="prism-actions empty:hidden sm:justify-start">
                        <Button
                            v-if="can.deactivate"
                            type="button"
                            variant="outline"
                            @click="router.patch(deactivate(position.id).url)"
                            >Deactivate</Button
                        >
                        <Button
                            v-if="can.delete"
                            type="button"
                            variant="destructive"
                            @click="router.delete(destroy(position.id).url)"
                            >Delete permanently</Button
                        >
                    </div>
                </div>
            </form>
        </div>
    </div>
</template>
