<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import {
    AlertTriangle,
    Check,
    ChevronDown,
    Code2,
    Copy,
    KeyRound,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import ApiTokenController from '@/actions/App/Http/Controllers/Settings/ApiTokenController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as apiTokensIndex } from '@/routes/api-tokens';
import { edit as editProfile } from '@/routes/profile';

type AbilityOption = {
    value: string;
    label: string;
    description: string;
};

type ExpirationOption = {
    value: string;
    label: string;
};

type ApiToken = {
    id: number;
    name: string;
    abilities: string[];
    ability_labels: string[];
    last_used_at: string | null;
    created_at: string | null;
    expires_at: string | null;
    is_expired?: boolean;
};

type NewToken = {
    name: string;
    plain_text_token: string;
    abilities: string[];
    ability_labels: string[];
    expires_at: string | null;
};

const props = withDefaults(
    defineProps<{
        abilityOptions: AbilityOption[];
        expirationOptions?: ExpirationOption[];
        apiBaseUrl?: string;
        newToken?: NewToken | null;
        tokens: ApiToken[];
    }>(),
    {
        expirationOptions: () => [
            { value: '30_days', label: '30 days' },
            { value: '90_days', label: '90 days (Recommended)' },
            { value: '1_year', label: '1 year' },
            { value: 'never', label: 'Never expires' },
        ],
        apiBaseUrl: '/api',
    },
);

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Settings',
                href: editProfile(),
            },
            {
                title: 'API tokens',
                href: apiTokensIndex(),
            },
        ],
    },
});

const createTokenForm = useForm({
    name: '',
    abilities: ['read'] as string[],
    expiration: '90_days',
});

const revokeTokenForm = useForm({});
const revokeDialogOpen = ref(false);
const selectedToken = ref<ApiToken | null>(null);
const showUsageGuide = ref(false);

const { copy, copied } = useClipboard();
const { copy: copyExample, copied: exampleCopied } = useClipboard();

const selectedAbilitySummary = computed(() => {
    const selectedLabels = props.abilityOptions
        .filter((option) => createTokenForm.abilities.includes(option.value))
        .map((option) => option.label);

    return selectedLabels.length > 0
        ? `Selected: ${selectedLabels.join(', ')}`
        : 'Select at least one permission.';
});

const curlExample = computed(
    () =>
        `curl -H "Authorization: Bearer YOUR_API_TOKEN" \\\n  -H "Accept: application/json" \\\n  "${props.apiBaseUrl}/products"`,
);

function formatDate(value: string | null, fallback = 'Never'): string {
    if (!value) {
        return fallback;
    }

    return new Intl.DateTimeFormat('en-PH', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function hasAbility(ability: string): boolean {
    return createTokenForm.abilities.includes(ability);
}

function toggleAbility(ability: string): void {
    if (hasAbility(ability)) {
        createTokenForm.abilities = createTokenForm.abilities.filter(
            (value) => value !== ability,
        );

        return;
    }

    createTokenForm.abilities = [...createTokenForm.abilities, ability];
}

function submit(): void {
    createTokenForm.post(ApiTokenController.store().url, {
        preserveScroll: true,
        onSuccess: () => {
            createTokenForm.reset('name');
            createTokenForm.abilities = ['read'];
            createTokenForm.expiration = '90_days';
        },
    });
}

function openRevokeDialog(token: ApiToken): void {
    selectedToken.value = token;
    revokeDialogOpen.value = true;
}

function closeRevokeDialog(): void {
    revokeDialogOpen.value = false;
    selectedToken.value = null;
}

function revokeSelectedToken(): void {
    if (!selectedToken.value) {
        return;
    }

    revokeTokenForm.delete(
        ApiTokenController.destroy(selectedToken.value.id).url,
        {
            preserveScroll: true,
            onSuccess: () => closeRevokeDialog(),
        },
    );
}
</script>

<template>
    <Head title="API tokens" />

    <div
        class="flex min-w-0 flex-col gap-6"
        data-testid="api-tokens-settings-page"
    >
        <Heading
            variant="small"
            :level="2"
            title="Add API token"
            description="API tokens act like app-specific passwords so external reporting tools or campus scripts can connect to PRISM without your login password."
        />

        <form class="flex flex-col gap-5" @submit.prevent="submit">
            <div class="grid max-w-2xl grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="grid grid-cols-1 gap-2 sm:col-span-2">
                    <Label for="api-token-name" required>Token name</Label>
                    <Input
                        id="api-token-name"
                        v-model="createTokenForm.name"
                        required
                        autocomplete="off"
                        placeholder="e.g. Inventory reporting tool"
                        :aria-invalid="Boolean(createTokenForm.errors.name)"
                        :aria-describedby="
                            createTokenForm.errors.name
                                ? 'api-token-name-error'
                                : undefined
                        "
                    />
                    <InputError
                        id="api-token-name-error"
                        :message="createTokenForm.errors.name"
                    />
                </div>

                <div class="grid grid-cols-1 gap-2">
                    <Label for="api-token-expiration" required
                        >Expiration</Label
                    >
                    <select
                        id="api-token-expiration"
                        v-model="createTokenForm.expiration"
                        required
                        class="prism-field"
                        data-testid="api-token-expiration-select"
                    >
                        <option
                            v-for="option in expirationOptions"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </select>
                    <InputError :message="createTokenForm.errors.expiration" />
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3">
                <div class="space-y-1">
                    <Label required>Permissions</Label>
                    <p class="text-sm text-muted-foreground">
                        {{ selectedAbilitySummary }}
                    </p>
                </div>

                <div
                    class="prism-panel grid grid-cols-1 gap-4 p-4 sm:grid-cols-2"
                    :aria-describedby="
                        createTokenForm.errors.abilities ||
                        createTokenForm.errors['abilities.0']
                            ? 'api-token-abilities-error'
                            : undefined
                    "
                >
                    <label
                        v-for="option in abilityOptions"
                        :key="option.value"
                        class="flex min-h-11 min-w-0 cursor-pointer items-start gap-3"
                    >
                        <Checkbox
                            :model-value="hasAbility(option.value)"
                            :aria-label="option.label"
                            class="mt-0.5"
                            @update:model-value="toggleAbility(option.value)"
                        />

                        <div class="min-w-0 space-y-1">
                            <div class="text-sm font-medium">
                                {{ option.label }}
                            </div>
                            <p class="text-sm text-muted-foreground">
                                {{ option.description }}
                            </p>
                        </div>
                    </label>
                </div>

                <div
                    v-if="hasAbility('write')"
                    class="flex items-start gap-2 rounded-lg border border-status-warning/35 bg-status-warning/5 px-3 py-2 text-xs leading-relaxed text-muted-foreground"
                >
                    <AlertTriangle
                        class="mt-0.5 size-3.5 shrink-0 text-status-warning"
                        aria-hidden="true"
                    />
                    <span>
                        <strong class="font-medium text-foreground"
                            >Write access</strong
                        >
                        allows connected apps to submit new supply requests
                        under your account. Only grant this to trusted tools.
                    </span>
                </div>

                <InputError
                    id="api-token-abilities-error"
                    :message="
                        createTokenForm.errors.abilities ??
                        createTokenForm.errors['abilities.0']
                    "
                />
            </div>

            <div class="prism-actions">
                <Button
                    type="submit"
                    :disabled="createTokenForm.processing"
                    data-testid="create-api-token-button"
                >
                    {{
                        createTokenForm.processing ? 'Adding…' : 'Add API token'
                    }}
                </Button>
            </div>
        </form>

        <div class="prism-panel overflow-hidden">
            <button
                type="button"
                class="flex w-full cursor-pointer items-center justify-between gap-3 px-4 py-3 text-left text-sm font-medium transition-colors hover:bg-muted/40"
                :aria-expanded="showUsageGuide"
                data-testid="toggle-api-usage-guide"
                @click="showUsageGuide = !showUsageGuide"
            >
                <span class="flex items-center gap-2">
                    <Code2 class="size-4 text-primary" aria-hidden="true" />
                    <span>How to use an API token</span>
                </span>
                <ChevronDown
                    :class="[
                        'size-4 text-muted-foreground transition-transform duration-200',
                        { 'rotate-180': showUsageGuide },
                    ]"
                    aria-hidden="true"
                />
            </button>

            <div
                v-if="showUsageGuide"
                class="flex flex-col gap-4 border-t border-border p-4 text-sm"
            >
                <p class="leading-relaxed text-muted-foreground">
                    Send your token in the
                    <code
                        class="rounded bg-muted px-1.5 py-0.5 font-mono text-xs text-foreground"
                        >Authorization: Bearer</code
                    >
                    header when calling PRISM endpoints. If you are not
                    connecting external apps or scripts, you do not need to
                    create any tokens.
                </p>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div
                        class="rounded-lg border border-border bg-muted/30 p-3"
                    >
                        <p class="text-xs font-semibold text-foreground">
                            Read access endpoints
                        </p>
                        <ul
                            class="mt-1.5 space-y-1 font-mono text-xs text-muted-foreground"
                        >
                            <li>GET {{ apiBaseUrl }}/products</li>
                            <li>GET {{ apiBaseUrl }}/assets</li>
                            <li>GET {{ apiBaseUrl }}/stock-movements</li>
                            <li>GET {{ apiBaseUrl }}/requisitions</li>
                        </ul>
                    </div>

                    <div
                        class="rounded-lg border border-border bg-muted/30 p-3"
                    >
                        <p class="text-xs font-semibold text-foreground">
                            Write access endpoints
                        </p>
                        <ul
                            class="mt-1.5 space-y-1 font-mono text-xs text-muted-foreground"
                        >
                            <li>POST {{ apiBaseUrl }}/requisitions</li>
                        </ul>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Rate limited to 60 requests per minute.
                        </p>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-medium text-muted-foreground"
                            >Example request</span
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7 px-2 text-xs"
                            @click="copyExample(curlExample)"
                        >
                            <Check
                                v-if="exampleCopied"
                                class="size-3.5 text-status-success"
                            />
                            <Copy v-else class="size-3.5" />
                            {{ exampleCopied ? 'Copied' : 'Copy example' }}
                        </Button>
                    </div>
                    <pre
                        class="overflow-x-auto rounded-lg border border-border bg-muted/40 p-3 font-mono text-xs leading-relaxed text-foreground"
                    ><code>{{ curlExample }}</code></pre>
                </div>
            </div>
        </div>
    </div>

    <div
        v-if="newToken"
        class="prism-panel prism-panel-body flex flex-col gap-6 border-status-success/30 bg-status-success/5"
    >
        <Heading
            variant="small"
            :level="2"
            title="Copy your new token"
            description="You will only see this token once. Save it somewhere secure before you leave this page."
        />

        <div class="grid grid-cols-1 gap-2">
            <Label for="plain-text-token">Your new token</Label>
            <div
                class="flex min-w-0 items-stretch overflow-hidden rounded-lg border border-border bg-background"
            >
                <Input
                    id="plain-text-token"
                    readonly
                    :model-value="newToken.plain_text_token"
                    class="flex-1 rounded-none border-0 font-mono shadow-none"
                />
                <button
                    type="button"
                    :aria-label="copied ? 'Token copied' : 'Copy token'"
                    :title="copied ? 'Copied' : 'Copy token'"
                    class="flex w-11 shrink-0 cursor-pointer items-center justify-center border-l border-border transition-colors hover:bg-muted"
                    @click="copy(newToken.plain_text_token)"
                >
                    <Check v-if="copied" class="size-4 text-status-success" />
                    <Copy v-else class="size-4" />
                </button>
            </div>
        </div>

        <div
            class="grid grid-cols-1 gap-2 text-sm wrap-break-word text-muted-foreground sm:grid-cols-3 sm:gap-4"
        >
            <p>
                <span class="font-medium text-foreground">Name:</span>
                {{ newToken.name }}
            </p>
            <p>
                <span class="font-medium text-foreground">Permissions:</span>
                {{ newToken.ability_labels.join(', ') }}
            </p>
            <p class="tabular-nums">
                <span class="font-medium text-foreground">Expires:</span>
                {{ formatDate(newToken.expires_at, 'Does not expire') }}
            </p>
        </div>
    </div>

    <div class="flex min-w-0 flex-col gap-6">
        <Heading
            variant="small"
            :level="2"
            title="Your API tokens"
            description="Review your tokens and revoke any you no longer need."
        />

        <div
            v-if="tokens.length === 0"
            class="rounded-xl border border-dashed border-border p-6 text-center text-sm"
        >
            <p class="font-medium text-foreground">No API tokens yet</p>
            <p class="mt-1 text-muted-foreground">
                Add your first token to connect another app or script to PRISM.
            </p>
        </div>

        <div v-else class="flex flex-col gap-4">
            <div
                v-for="token in tokens"
                :key="token.id"
                class="prism-panel prism-panel-body flex flex-col gap-4"
            >
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                >
                    <div class="flex min-w-0 flex-col gap-2">
                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                            <KeyRound
                                class="size-4 shrink-0 text-muted-foreground"
                            />
                            <h3 class="min-w-0 font-medium wrap-break-word">
                                {{ token.name }}
                            </h3>
                            <span
                                :class="[
                                    'prism-pill',
                                    token.is_expired
                                        ? 'border-status-danger/30 bg-status-danger/10 text-status-danger'
                                        : 'border-status-success/30 bg-status-success/10 text-status-success',
                                ]"
                            >
                                {{ token.is_expired ? 'Expired' : 'Active' }}
                            </span>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <span
                                v-for="label in token.ability_labels"
                                :key="`${token.id}-${label}`"
                                class="prism-pill border-border bg-muted text-muted-foreground"
                            >
                                {{ label }}
                            </span>
                        </div>
                    </div>

                    <Button
                        variant="destructive"
                        size="sm"
                        type="button"
                        @click="openRevokeDialog(token)"
                    >
                        Revoke
                    </Button>
                </div>

                <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-3">
                    <div class="min-w-0 space-y-1">
                        <dt class="text-muted-foreground">Date created</dt>
                        <dd class="tabular-nums">
                            {{ formatDate(token.created_at, 'Unknown') }}
                        </dd>
                    </div>
                    <div class="min-w-0 space-y-1">
                        <dt class="text-muted-foreground">Last used</dt>
                        <dd class="tabular-nums">
                            {{ formatDate(token.last_used_at) }}
                        </dd>
                    </div>
                    <div class="min-w-0 space-y-1">
                        <dt class="text-muted-foreground">Expires</dt>
                        <dd
                            class="tabular-nums"
                            :class="{ 'text-status-danger': token.is_expired }"
                        >
                            {{
                                formatDate(token.expires_at, 'Does not expire')
                            }}
                        </dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>

    <Dialog :open="revokeDialogOpen" @update:open="revokeDialogOpen = $event">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Revoke this API token?</DialogTitle>
                <DialogDescription class="wrap-break-word">
                    <span v-if="selectedToken">
                        Any app or script using {{ selectedToken.name }} will
                        lose access right away. This cannot be undone.
                    </span>
                </DialogDescription>
            </DialogHeader>

            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button
                        variant="secondary"
                        type="button"
                        @click="closeRevokeDialog"
                    >
                        Cancel
                    </Button>
                </DialogClose>
                <Button
                    variant="destructive"
                    type="button"
                    :disabled="revokeTokenForm.processing"
                    data-testid="confirm-revoke-api-token-button"
                    @click="revokeSelectedToken"
                >
                    {{
                        revokeTokenForm.processing
                            ? 'Revoking…'
                            : 'Revoke token'
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
