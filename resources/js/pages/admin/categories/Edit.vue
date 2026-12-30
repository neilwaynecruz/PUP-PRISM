<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import CategoryController from '@/actions/App/Http/Controllers/Admin/CategoryController';
import MasterDataImpactPanel from '@/components/admin/MasterDataImpactPanel.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { deactivate, destroy, edit, index } from '@/routes/admin/categories';

const props = defineProps<{
    category: { id: number; name: string; is_active: boolean };
    usage: Record<string, number>;
    impactWarnings: string[];
    can: { delete: boolean; deactivate: boolean };
}>();
defineOptions({
    name: 'CategoryEditPage',
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: index() },
            { title: 'Categories', href: index() },
            { title: 'Edit', href: edit(0) },
        ],
    },
});
const form = useForm({
    name: props.category.name,
    is_active: props.category.is_active,
});
</script>

<template>
    <Head :title="category.name" />
    <div class="prism-page">
        <Heading
            variant="small"
            class="min-w-0 wrap-break-word"
            :title="category.name"
            description="Update this category or deactivate it when you no longer use it."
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
                    form.put(CategoryController.update(category.id).url)
                "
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
                            @click="router.patch(deactivate(category.id).url)"
                            >Deactivate</Button
                        >
                        <Button
                            v-if="can.delete"
                            type="button"
                            variant="destructive"
                            @click="router.delete(destroy(category.id).url)"
                            >Delete permanently</Button
                        >
                    </div>
                </div>
            </form>
        </div>
    </div>
</template>
