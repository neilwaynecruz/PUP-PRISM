<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ShieldAlert, ShieldCheck } from 'lucide-vue-next';
import { computed, onUnmounted, ref } from 'vue';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TwoFactorRecoveryCodes from '@/components/TwoFactorRecoveryCodes.vue';
import TwoFactorSetupModal from '@/components/TwoFactorSetupModal.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { edit as editProfile } from '@/routes/profile';
import { edit } from '@/routes/security';
import { disable, enable } from '@/routes/two-factor';

type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    requiresPrivilegedTwoFactor?: boolean;
    twoFactorConfirmed?: boolean;
    twoFactorEnabled?: boolean;
    twoFactorSetupPending?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    canManageTwoFactor: false,
    requiresConfirmation: false,
    requiresPrivilegedTwoFactor: false,
    twoFactorConfirmed: false,
    twoFactorEnabled: false,
    twoFactorSetupPending: false,
});

defineOptions({
    name: 'SecuritySettingsPage',
    layout: {
        breadcrumbs: [
            {
                title: 'Settings',
                href: editProfile(),
            },
            {
                title: 'Security',
                href: edit(),
            },
        ],
    },
});

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const showSetupModal = ref<boolean>(false);
const shouldShowMandatoryTwoFactorNotice = computed<boolean>(
    () => props.requiresPrivilegedTwoFactor && !props.twoFactorConfirmed,
);
const hasPendingTwoFactorSetup = computed<boolean>(
    () => props.twoFactorSetupPending,
);

const openTwoFactorSetupModal = async (): Promise<void> => {
    showSetupModal.value = true;
};

onUnmounted(() => clearTwoFactorAuthData());
</script>

<template>
    <Head title="Security settings" />

    <div
        class="flex max-w-2xl min-w-0 flex-col gap-6"
        data-testid="security-settings-page"
    >
        <Heading
            variant="small"
            :level="2"
            title="Change password"
            description="Choose a long, unique password to keep your account secure."
        />

        <Form
            v-bind="SecurityController.update.form()"
            :options="{
                preserveScroll: true,
            }"
            reset-on-success
            :reset-on-error="[
                'password',
                'password_confirmation',
                'current_password',
            ]"
            class="flex flex-col gap-5"
            v-slot="{ errors, processing }"
        >
            <div class="grid grid-cols-1 gap-2">
                <Label for="current_password">Current password</Label>
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    class="block w-full"
                    autocomplete="current-password"
                    placeholder="Enter your current password"
                    :aria-invalid="Boolean(errors.current_password)"
                    :aria-describedby="
                        errors.current_password
                            ? 'current-password-error'
                            : undefined
                    "
                />
                <InputError
                    id="current-password-error"
                    :message="errors.current_password"
                />
            </div>

            <div class="grid grid-cols-1 gap-2">
                <Label for="password">New password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="block w-full"
                    autocomplete="new-password"
                    placeholder="Enter a new password"
                    :aria-invalid="Boolean(errors.password)"
                    :aria-describedby="
                        errors.password ? 'new-password-error' : undefined
                    "
                />
                <InputError
                    id="new-password-error"
                    :message="errors.password"
                />
            </div>

            <div class="grid grid-cols-1 gap-2">
                <Label for="password_confirmation">Confirm new password</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    class="block w-full"
                    autocomplete="new-password"
                    placeholder="Enter the new password again"
                    :aria-invalid="Boolean(errors.password_confirmation)"
                    :aria-describedby="
                        errors.password_confirmation
                            ? 'password-confirmation-error'
                            : undefined
                    "
                />
                <InputError
                    id="password-confirmation-error"
                    :message="errors.password_confirmation"
                />
            </div>

            <div class="prism-actions">
                <Button
                    :disabled="processing"
                    data-test="update-password-button"
                >
                    {{ processing ? 'Saving…' : 'Save changes' }}
                </Button>
            </div>
        </Form>
    </div>

    <div
        v-if="canManageTwoFactor"
        class="flex max-w-2xl min-w-0 flex-col gap-6"
    >
        <Alert
            v-if="shouldShowMandatoryTwoFactorNotice"
            class="border-status-warning/40 bg-status-warning/10 text-foreground"
        >
            <ShieldAlert class="size-4 text-status-warning!" />
            <AlertTitle class="line-clamp-none"
                >Two-factor authentication required</AlertTitle
            >
            <AlertDescription>
                Admin and Supply Head accounts need two-factor authentication.
                Finish setting it up here to get full access.
            </AlertDescription>
        </Alert>

        <Heading
            variant="small"
            :level="2"
            title="Two-factor authentication"
            :description="
                requiresPrivilegedTwoFactor
                    ? 'Required for your role. Add a second step when you sign in to better protect your account.'
                    : 'Optional. Add an authenticator app code when you sign in for extra account security.'
            "
        />

        <div v-if="!twoFactorConfirmed" class="flex min-w-0 flex-col gap-4">
            <p class="text-sm leading-relaxed text-muted-foreground">
                {{
                    hasPendingTwoFactorSetup
                        ? 'Confirm the code from your authenticator app to finish setup and get your recovery codes.'
                        : 'After you enable two-factor authentication, you will enter a code from an authenticator app on your phone each time you sign in.'
                }}
            </p>

            <div class="prism-actions">
                <Button
                    v-if="hasSetupData || hasPendingTwoFactorSetup"
                    @click="openTwoFactorSetupModal"
                >
                    <ShieldCheck />Continue setup
                </Button>
                <Form
                    v-else
                    v-bind="enable.form()"
                    :options="{ preserveScroll: true }"
                    class="flex flex-col"
                    @success="openTwoFactorSetupModal"
                    #default="{ processing }"
                >
                    <Button type="submit" :disabled="processing">
                        Enable two-factor
                    </Button>
                </Form>
            </div>
        </div>

        <div v-else class="flex min-w-0 flex-col gap-4">
            <p class="text-sm leading-relaxed text-muted-foreground">
                Two-factor authentication is on. Each time you sign in, enter
                the code from your authenticator app.
            </p>

            <div class="prism-actions">
                <Dialog>
                    <DialogTrigger as-child>
                        <Button variant="destructive" type="button">
                            Disable two-factor
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle
                                >Disable two-factor authentication?</DialogTitle
                            >
                            <DialogDescription>
                                Your account will be less protected. You will
                                only need your password to sign in.
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button variant="secondary" type="button"
                                    >Cancel</Button
                                >
                            </DialogClose>
                            <Form
                                v-bind="disable.form()"
                                #default="{ processing }"
                                class="flex flex-col"
                            >
                                <Button
                                    variant="destructive"
                                    type="submit"
                                    :disabled="processing"
                                >
                                    Disable two-factor
                                </Button>
                            </Form>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>

            <TwoFactorRecoveryCodes />
        </div>

        <TwoFactorSetupModal
            v-model:isOpen="showSetupModal"
            :requiresConfirmation="requiresConfirmation"
            :twoFactorConfirmed="twoFactorConfirmed"
        />
    </div>
</template>
