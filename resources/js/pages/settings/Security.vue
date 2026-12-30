<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Circle,
    Laptop,
    LogOut,
    ShieldAlert,
    ShieldCheck,
    Smartphone,
} from 'lucide-vue-next';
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

type PasswordRequirement = {
    key: string;
    label: string;
};

type ActiveSession = {
    id: string;
    device_label: string;
    ip_address: string;
    is_current: boolean;
    last_active_human: string;
    last_active_at: string;
};

type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    requiresPrivilegedTwoFactor?: boolean;
    twoFactorConfirmed?: boolean;
    twoFactorEnabled?: boolean;
    twoFactorSetupPending?: boolean;
    passwordRequirements?: PasswordRequirement[];
    supportsSessionManagement?: boolean;
    sessions?: ActiveSession[];
};

const props = withDefaults(defineProps<Props>(), {
    canManageTwoFactor: false,
    requiresConfirmation: false,
    requiresPrivilegedTwoFactor: false,
    twoFactorConfirmed: false,
    twoFactorEnabled: false,
    twoFactorSetupPending: false,
    passwordRequirements: () => [],
    supportsSessionManagement: false,
    sessions: () => [],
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
const logoutOthersOpen = ref<boolean>(false);
const newPasswordDraft = ref<string>('');

const shouldShowMandatoryTwoFactorNotice = computed<boolean>(
    () => props.requiresPrivilegedTwoFactor && !props.twoFactorConfirmed,
);
const hasPendingTwoFactorSetup = computed<boolean>(
    () => props.twoFactorSetupPending,
);
const otherSessionsCount = computed<number>(
    () => props.sessions.filter((session) => !session.is_current).length,
);

function requirementMet(key: string): boolean {
    const value = newPasswordDraft.value;

    if (value === '') {
        return false;
    }

    switch (key) {
        case 'min12':
            return value.length >= 12;
        case 'min8':
            return value.length >= 8;
        case 'mixed':
            return /[a-z]/.test(value) && /[A-Z]/.test(value);
        case 'number':
            return /\d/.test(value);
        case 'symbol':
            return /[^A-Za-z0-9]/.test(value);
        default:
            return false;
    }
}

function isMobileDevice(label: string): boolean {
    return /iphone|ipad|android/i.test(label);
}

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
            @success="newPasswordDraft = ''"
            @error="newPasswordDraft = ''"
            v-slot="{ errors, processing }"
        >
            <div class="grid grid-cols-1 gap-2">
                <Label for="current_password" required>Current password</Label>
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    required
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
                <Label for="password" required>New password</Label>
                <PasswordInput
                    id="password"
                    v-model="newPasswordDraft"
                    name="password"
                    required
                    class="block w-full"
                    autocomplete="new-password"
                    placeholder="Enter a new password"
                    :aria-invalid="Boolean(errors.password)"
                    :aria-describedby="
                        errors.password
                            ? 'new-password-error'
                            : passwordRequirements.length > 0
                              ? 'password-requirements-list'
                              : undefined
                    "
                />
                <ul
                    v-if="passwordRequirements.length > 0"
                    id="password-requirements-list"
                    class="mt-1 grid grid-cols-1 gap-1.5 rounded-lg border border-border bg-muted/35 px-3 py-2.5 text-xs text-muted-foreground sm:grid-cols-2"
                >
                    <li
                        v-for="item in passwordRequirements"
                        :key="item.key"
                        class="flex items-center gap-1.5"
                        :class="
                            requirementMet(item.key)
                                ? 'font-medium text-status-success'
                                : 'text-muted-foreground'
                        "
                    >
                        <CheckCircle2
                            v-if="requirementMet(item.key)"
                            class="size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <Circle
                            v-else
                            class="size-3 shrink-0 opacity-60"
                            aria-hidden="true"
                        />
                        <span>{{ item.label }}</span>
                    </li>
                </ul>
                <InputError
                    id="new-password-error"
                    :message="errors.password"
                />
            </div>

            <div class="grid grid-cols-1 gap-2">
                <Label for="password_confirmation" required
                    >Confirm new password</Label
                >
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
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

    <div
        v-if="supportsSessionManagement"
        class="flex max-w-2xl min-w-0 flex-col gap-5"
        data-testid="active-sessions-section"
    >
        <Heading
            variant="small"
            :level="2"
            title="Signed-in devices"
            description="Review computers and phones currently signed in to your PRISM account, and sign out other devices if you used a shared workstation."
        />

        <div
            v-if="sessions.length === 0"
            class="rounded-xl border border-dashed border-border p-5 text-sm text-muted-foreground"
        >
            No active session details are available right now.
        </div>

        <div v-else class="flex flex-col gap-3">
            <div
                v-for="session in sessions"
                :key="session.id"
                class="prism-panel flex items-start justify-between gap-4 p-4"
            >
                <div class="flex min-w-0 items-start gap-3">
                    <div class="prism-icon-box">
                        <Smartphone
                            v-if="isMobileDevice(session.device_label)"
                            class="size-4"
                            aria-hidden="true"
                        />
                        <Laptop v-else class="size-4" aria-hidden="true" />
                    </div>
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-sm font-medium text-foreground">
                                {{ session.device_label }}
                            </p>
                            <span
                                v-if="session.is_current"
                                class="prism-pill border-status-success/30 bg-status-success/10 text-status-success"
                            >
                                This device
                            </span>
                        </div>
                        <p class="text-xs text-muted-foreground tabular-nums">
                            {{ session.ip_address }} · Last active
                            {{ session.last_active_human }}
                            ({{ session.last_active_at }})
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="prism-actions">
            <Dialog v-model:open="logoutOthersOpen">
                <DialogTrigger as-child>
                    <Button
                        variant="outline"
                        type="button"
                        data-testid="logout-other-sessions-button"
                    >
                        <LogOut class="size-4" />
                        Sign out all other devices
                        <span
                            v-if="otherSessionsCount > 0"
                            class="ml-1 text-xs text-muted-foreground"
                        >
                            ({{ otherSessionsCount }})
                        </span>
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <Form
                        v-bind="SecurityController.destroyOtherSessions.form()"
                        reset-on-success
                        :options="{ preserveScroll: true }"
                        class="flex min-w-0 flex-col gap-5"
                        @success="logoutOthersOpen = false"
                        v-slot="{ errors, processing, reset, clearErrors }"
                    >
                        <DialogHeader>
                            <DialogTitle
                                >Sign out of all other devices?</DialogTitle
                            >
                            <DialogDescription>
                                Enter your password to immediately sign out all
                                other browsers and devices. You will stay signed
                                in on this device.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="grid grid-cols-1 gap-2">
                            <Label for="logout_sessions_password" required
                                >Current password</Label
                            >
                            <PasswordInput
                                id="logout_sessions_password"
                                name="password"
                                required
                                autocomplete="current-password"
                                placeholder="Enter your password"
                            />
                            <InputError :message="errors.password" />
                        </div>

                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button
                                    variant="secondary"
                                    type="button"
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
                                data-testid="confirm-logout-other-sessions-button"
                            >
                                {{
                                    processing
                                        ? 'Signing out…'
                                        : 'Sign out other devices'
                                }}
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
