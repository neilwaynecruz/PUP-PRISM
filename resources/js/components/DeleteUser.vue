<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { useTemplateRef } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

const passwordInput = useTemplateRef('passwordInput');
</script>

<template>
    <div class="flex max-w-2xl min-w-0 flex-col gap-6">
        <Heading
            variant="small"
            :level="2"
            title="Delete account"
            description="Permanently remove your PRISM account."
        />
        <div
            class="prism-panel prism-panel-body flex flex-col gap-4 border-status-danger/30 bg-status-danger/5"
        >
            <div class="flex flex-col gap-1">
                <p class="font-medium text-status-danger">
                    This cannot be undone
                </p>
                <p class="text-sm text-foreground">
                    Deleting your account removes your access to PRISM right
                    away.
                </p>
            </div>
            <Dialog>
                <DialogTrigger as-child>
                    <Button
                        variant="destructive"
                        class="w-full sm:w-fit"
                        data-test="delete-user-button"
                        >Delete account</Button
                    >
                </DialogTrigger>
                <DialogContent>
                    <Form
                        v-bind="ProfileController.destroy.form()"
                        reset-on-success
                        @error="() => passwordInput?.focus()"
                        :options="{ preserveScroll: true }"
                        class="flex min-w-0 flex-col gap-6"
                        v-slot="{ errors, processing, reset, clearErrors }"
                    >
                        <DialogHeader>
                            <DialogTitle
                                >Delete your account permanently?</DialogTitle
                            >
                            <DialogDescription>
                                You will be signed out and will lose access to
                                this account. This cannot be undone. Enter your
                                password to confirm.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="grid grid-cols-1 gap-2">
                            <Label for="password">Password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                ref="passwordInput"
                                placeholder="Enter your password"
                            />
                            <InputError :message="errors.password" />
                        </div>

                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button
                                    variant="secondary"
                                    @click="
                                        () => {
                                            clearErrors();
                                            reset();
                                        }
                                    "
                                >
                                    Cancel
                                </Button>
                            </DialogClose>

                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                                data-test="confirm-delete-user-button"
                            >
                                {{
                                    processing
                                        ? 'Deleting…'
                                        : 'Delete permanently'
                                }}
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
