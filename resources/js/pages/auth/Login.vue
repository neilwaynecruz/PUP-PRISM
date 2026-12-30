<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import {
    ArrowBigUp,
    ArrowRight,
    CheckCircle2,
    LockKeyhole,
    Mail,
} from 'lucide-vue-next';
import { computed, shallowRef } from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({
    name: 'AuthLogin',
    layout: {
        title: 'Sign in to PRISM',
        description:
            'Use the personal or university email address linked to your account.',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
    canRegister: boolean;
}>();

const emailDraft = shallowRef('');
const capsLockActive = shallowRef(false);

const looksLikeValidEmail = computed(() =>
    /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(emailDraft.value.trim()),
);

function checkCapsLock(event: KeyboardEvent): void {
    if (typeof event.getModifierState === 'function') {
        capsLockActive.value = event.getModifierState('CapsLock');
    }
}
</script>

<template>
    <Head title="Sign in" />

    <div
        v-if="status"
        role="status"
        class="mb-6 flex items-start gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-800 dark:text-emerald-300"
    >
        <CheckCircle2 class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        {{ status }}
    </div>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
        data-testid="login-page"
    >
        <div class="grid gap-5">
            <!-- Email Field with Interactive Focus Icon & Valid Check -->
            <div class="prism-enter prism-stagger-1 grid gap-2">
                <Label for="email" class="text-sm font-medium text-foreground">
                    Email address
                </Label>
                <div class="group relative">
                    <Mail
                        aria-hidden="true"
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground transition-colors duration-200 group-focus-within:text-primary"
                    />
                    <Input
                        id="email"
                        v-model="emailDraft"
                        type="email"
                        name="email"
                        data-testid="login-email-input"
                        required
                        :tabindex="1"
                        autocomplete="email"
                        inputmode="email"
                        placeholder="you@example.com"
                        class="h-12 rounded-lg border-input bg-input-background pr-9 pl-10 text-base text-foreground caret-primary shadow-none transition-[border-color,box-shadow,background-color] placeholder:text-muted-foreground hover:border-foreground/25 focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-ring/25 sm:text-sm"
                        :aria-invalid="Boolean(errors.email)"
                        :aria-describedby="
                            errors.email ? 'email-error' : undefined
                        "
                    />
                    <CheckCircle2
                        v-if="looksLikeValidEmail && !errors.email"
                        aria-hidden="true"
                        class="pointer-events-none absolute top-1/2 right-3.5 size-4 -translate-y-1/2 text-[#1f6b47] transition-opacity duration-200 dark:text-[#5cb88a]"
                    />
                </div>
                <div id="email-error">
                    <InputError :message="errors.email" />
                </div>
            </div>

            <!-- Password Field with Leading Lock Icon & Caps Lock Detector -->
            <div class="prism-enter prism-stagger-2 grid gap-2">
                <div
                    class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1"
                >
                    <Label
                        for="password"
                        required
                        class="text-sm font-medium text-foreground"
                    >
                        Password
                    </Label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="request()"
                        class="rounded-sm text-sm font-medium whitespace-nowrap text-primary decoration-primary/35 underline-offset-4 hover:decoration-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                        :tabindex="5"
                    >
                        Forgot password?
                    </TextLink>
                </div>
                <div class="group relative">
                    <LockKeyhole
                        aria-hidden="true"
                        class="pointer-events-none absolute top-1/2 left-3.5 z-10 size-4 -translate-y-1/2 text-muted-foreground transition-colors duration-200 group-focus-within:text-primary"
                    />
                    <PasswordInput
                        id="password"
                        name="password"
                        data-testid="login-password-input"
                        required
                        :tabindex="2"
                        autocomplete="current-password"
                        placeholder="Enter your password"
                        class="h-12 rounded-lg border-input bg-input-background pl-10 text-base text-foreground caret-primary shadow-none transition-[border-color,box-shadow,background-color] placeholder:text-muted-foreground hover:border-foreground/25 focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-ring/25 sm:text-sm"
                        :aria-invalid="Boolean(errors.password)"
                        :aria-describedby="
                            errors.password ? 'password-error' : undefined
                        "
                        @keydown="checkCapsLock"
                        @keyup="checkCapsLock"
                        @blur="capsLockActive = false"
                    />
                </div>
                <div
                    v-if="capsLockActive"
                    role="status"
                    aria-live="polite"
                    class="inline-flex w-fit items-center gap-1.5 rounded-md border border-brand-gold/35 bg-brand-gold/10 px-2.5 py-1 text-xs font-medium text-brand-gold"
                >
                    <ArrowBigUp aria-hidden="true" class="size-3.5" />
                    <span>Caps Lock is on</span>
                </div>
                <div id="password-error">
                    <InputError :message="errors.password" />
                </div>
            </div>

            <!-- Remember Me -->
            <Label
                for="remember"
                class="prism-enter prism-stagger-3 flex min-h-11 w-fit cursor-pointer items-center gap-3 rounded-md text-sm font-normal text-muted-foreground transition-colors focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2 hover:text-foreground sm:min-h-9"
            >
                <Checkbox
                    id="remember"
                    name="remember"
                    :tabindex="3"
                    class="size-4.5 rounded-[0.25rem] border-input data-[state=checked]:border-primary data-[state=checked]:bg-primary"
                />
                <span>Keep me signed in on this device</span>
            </Label>

            <!-- Tactile Animated Submit CTA -->
            <div class="prism-enter prism-stagger-4 pt-0.5">
                <Button
                    type="submit"
                    class="group/btn h-12 w-full rounded-lg text-sm font-semibold transition-[background-color,border-color,transform,box-shadow] duration-200 hover:-translate-y-0.5 focus-visible:ring-ring focus-visible:ring-offset-2 active:translate-y-0 disabled:cursor-not-allowed motion-reduce:hover:translate-y-0"
                    :tabindex="4"
                    :disabled="processing"
                    data-test="login-button"
                    data-testid="login-button"
                >
                    <Spinner v-if="processing" />
                    <span>{{ processing ? 'Signing in…' : 'Sign in' }}</span>
                    <ArrowRight
                        v-if="!processing"
                        aria-hidden="true"
                        class="size-4 transition-transform duration-200 ease-out group-hover/btn:translate-x-1 motion-reduce:group-hover/btn:translate-x-0"
                    />
                </Button>
            </div>
        </div>

        <p v-if="canRegister" class="text-center text-sm text-muted-foreground">
            New to PRISM?
            <TextLink
                href="/register"
                class="font-medium text-primary decoration-primary/35 underline-offset-4 hover:decoration-primary"
                :tabindex="6"
            >
                Create an account
            </TextLink>
        </p>
    </Form>
</template>
