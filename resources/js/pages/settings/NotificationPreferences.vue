<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { BellRing, MailCheck, MailX, RotateCcw } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import NotificationPreferenceController from '@/actions/App/Http/Controllers/Settings/NotificationPreferenceController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { statusLabel } from '@/lib/statusLabels';
import { edit as notificationPreferencesEdit } from '@/routes/notification-preferences';
import { edit as editProfile } from '@/routes/profile';

type EventTypeOption = {
    value: string;
    label: string;
    description: string;
};

type PreferenceRow = {
    event_type: string;
    mail_enabled: boolean;
    database_enabled: boolean;
    broadcast_enabled: boolean;
    digest_frequency: 'instant' | 'daily';
};

const props = withDefaults(
    defineProps<{
        preferences: PreferenceRow[];
        defaultPreferences?: PreferenceRow[];
        eventTypes: EventTypeOption[];
    }>(),
    {
        defaultPreferences: () => [],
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
                title: 'Notification preferences',
                href: notificationPreferencesEdit(),
            },
        ],
    },
});

const form = useForm({
    preferences: props.preferences.map((preference) => ({ ...preference })),
});

const preferencesChangedElsewhere = ref(false);

function loadSavedPreferences(): void {
    const preferences = props.preferences.map((preference) => ({
        ...preference,
    }));
    form.defaults('preferences', preferences);
    form.reset('preferences');
    preferencesChangedElsewhere.value = false;
}

watch(
    () => props.preferences,
    (next, previous) => {
        if (
            JSON.stringify(next) === JSON.stringify(previous) ||
            form.processing
        ) {
            return;
        }

        if (form.isDirty) {
            preferencesChangedElsewhere.value = true;
        } else {
            loadSavedPreferences();
        }
    },
);

const testForm = useForm({});

const eventTypeMap = computed(() =>
    Object.fromEntries(
        props.eventTypes.map((eventType) => [eventType.value, eventType]),
    ),
);

/** Plain-language display copy, keyed by the stored event type. */
const eventTypeCopy: Record<string, { label: string; description: string }> = {
    requisition_submitted: {
        label: 'Request submitted',
        description: 'When someone submits a new request for review.',
    },
    requisition_status_changed: {
        label: 'Request status changed',
        description: 'When your request is approved, rejected, or updated.',
    },
    booking_submitted: {
        label: 'Booking submitted',
        description: 'When someone submits a new booking.',
    },
    booking_status_changed: {
        label: 'Booking status changed',
        description: 'When your booking is approved, rejected, or updated.',
    },
    low_stock: {
        label: 'Low stock',
        description: 'When supplies drop below the reorder level.',
    },
    expiring_stock: {
        label: 'Expiring stock',
        description: 'When stock batches are close to their expiry date.',
    },
    procurement_recommendation: {
        label: 'Restocking suggestion',
        description: 'When a forecast shows that stock may run out soon.',
    },
    handover_verification: {
        label: 'Handover verification',
        description: 'When an asset handover needs your confirmation.',
    },
};

function labelFor(eventType: string): string {
    return (
        eventTypeCopy[eventType]?.label ??
        eventTypeMap.value[eventType]?.label ??
        statusLabel(eventType)
    );
}

function descriptionFor(eventType: string): string {
    return (
        eventTypeCopy[eventType]?.description ??
        eventTypeMap.value[eventType]?.description ??
        ''
    );
}

function setAllEmail(enabled: boolean): void {
    form.preferences.forEach((preference) => {
        preference.mail_enabled = enabled;
    });
}

function resetToDefaults(): void {
    if (props.defaultPreferences.length === 0) {
        return;
    }

    const defaultsByType = new Map(
        props.defaultPreferences.map((item) => [item.event_type, item]),
    );

    form.preferences.forEach((preference) => {
        const match = defaultsByType.get(preference.event_type);

        if (match) {
            preference.mail_enabled = match.mail_enabled;
            preference.database_enabled = match.database_enabled;
            preference.broadcast_enabled = match.broadcast_enabled;
            preference.digest_frequency = match.digest_frequency;
        }
    });
}

function sendTestNotification(): void {
    testForm.post(NotificationPreferenceController.sendTest().url, {
        preserveScroll: true,
    });
}

function submit(): void {
    if (preferencesChangedElsewhere.value) {
        return;
    }

    form.put(NotificationPreferenceController.update().url, {
        preserveScroll: true,
        onSuccess: loadSavedPreferences,
    });
}
</script>

<template>
    <Head title="Notification preferences" />

    <div
        class="flex min-w-0 flex-col gap-6"
        data-testid="notification-preferences-page"
    >
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
        >
            <Heading
                variant="small"
                :level="2"
                title="Notification preferences"
                description="Choose which alerts go to your email, your in-app bell menu, or appear live on screen while PRISM is open."
            />

            <Button
                type="button"
                variant="outline"
                size="sm"
                class="w-full shrink-0 sm:w-fit"
                :disabled="testForm.processing"
                data-testid="send-test-notification-button"
                @click="sendTestNotification"
            >
                <BellRing class="size-4" />
                {{
                    testForm.processing
                        ? 'Sending test…'
                        : 'Send test notification'
                }}
            </Button>
        </div>

        <div
            class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-muted/35 px-3.5 py-2.5 text-xs text-muted-foreground"
        >
            <p class="leading-relaxed">
                <strong class="font-medium text-foreground">In-app</strong>
                saves alerts in the bell menu;
                <strong class="font-medium text-foreground"
                    >Live updates</strong
                >
                show an instant banner while you are using PRISM.
            </p>
            <div class="flex flex-wrap items-center gap-1.5">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-7 px-2.5 text-xs"
                    @click="setAllEmail(true)"
                >
                    <MailCheck class="size-3.5" />
                    All email on
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-7 px-2.5 text-xs"
                    @click="setAllEmail(false)"
                >
                    <MailX class="size-3.5" />
                    Mute all email
                </Button>
                <Button
                    v-if="defaultPreferences.length > 0"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-7 px-2.5 text-xs"
                    data-testid="reset-notification-defaults-button"
                    @click="resetToDefaults"
                >
                    <RotateCcw class="size-3.5" />
                    Reset defaults
                </Button>
            </div>
        </div>

        <div
            v-if="preferencesChangedElsewhere"
            class="rounded-xl border border-border bg-muted p-4 text-sm"
            role="status"
        >
            Preferences changed in another session. Loading the saved
            preferences will replace your unsaved choices.
            <Button
                type="button"
                variant="outline"
                class="mt-2"
                @click="loadSavedPreferences"
            >
                Load saved preferences
            </Button>
        </div>
        <form class="flex min-w-0 flex-col gap-6" @submit.prevent="submit">
            <div class="prism-panel overflow-hidden">
                <div class="prism-table-scroll">
                    <table class="w-full text-sm max-md:block md:min-w-[560px]">
                        <thead class="hidden text-left md:table-header-group">
                            <tr>
                                <th class="px-4 py-3">Activity</th>
                                <th class="px-3 py-3">Email</th>
                                <th class="px-3 py-3">In-app</th>
                                <th class="px-3 py-3">Live updates</th>
                                <th class="px-4 py-3">Email frequency</th>
                            </tr>
                        </thead>
                        <tbody
                            class="max-md:block max-md:divide-y max-md:divide-border"
                        >
                            <tr
                                v-for="preference in form.preferences"
                                :key="preference.event_type"
                                class="border-t border-border align-top max-md:block max-md:p-4 first:max-md:border-t-0"
                            >
                                <th
                                    scope="row"
                                    class="px-4 py-4 text-left text-sm font-normal whitespace-normal max-md:block max-md:p-0 max-md:pb-3"
                                >
                                    <p class="font-medium text-foreground">
                                        {{ labelFor(preference.event_type) }}
                                    </p>
                                    <p
                                        class="mt-1 text-xs leading-relaxed text-muted-foreground"
                                    >
                                        {{
                                            descriptionFor(
                                                preference.event_type,
                                            )
                                        }}
                                    </p>
                                </th>
                                <td
                                    class="px-3 py-4 max-md:flex max-md:min-h-11 max-md:items-center max-md:justify-between max-md:gap-3 max-md:border-t max-md:border-border max-md:px-0 max-md:py-2"
                                >
                                    <Label
                                        :for="`${preference.event_type}-mail`"
                                        class="min-h-11 flex-1 cursor-pointer text-sm text-muted-foreground md:sr-only"
                                        >Email</Label
                                    >
                                    <Checkbox
                                        :id="`${preference.event_type}-mail`"
                                        :aria-label="`Email notifications for ${labelFor(preference.event_type)}`"
                                        :model-value="preference.mail_enabled"
                                        @update:model-value="
                                            (value) =>
                                                (preference.mail_enabled =
                                                    value === true)
                                        "
                                    />
                                </td>
                                <td
                                    class="px-3 py-4 max-md:flex max-md:min-h-11 max-md:items-center max-md:justify-between max-md:gap-3 max-md:border-t max-md:border-border max-md:px-0 max-md:py-2"
                                >
                                    <Label
                                        :for="`${preference.event_type}-database`"
                                        class="min-h-11 flex-1 cursor-pointer text-sm text-muted-foreground md:sr-only"
                                        >In-app</Label
                                    >
                                    <Checkbox
                                        :id="`${preference.event_type}-database`"
                                        :aria-label="`In-app notifications for ${labelFor(preference.event_type)}`"
                                        :model-value="
                                            preference.database_enabled
                                        "
                                        @update:model-value="
                                            (value) =>
                                                (preference.database_enabled =
                                                    value === true)
                                        "
                                    />
                                </td>
                                <td
                                    class="px-3 py-4 max-md:flex max-md:min-h-11 max-md:items-center max-md:justify-between max-md:gap-3 max-md:border-t max-md:border-border max-md:px-0 max-md:py-2"
                                >
                                    <Label
                                        :for="`${preference.event_type}-broadcast`"
                                        class="min-h-11 flex-1 cursor-pointer text-sm text-muted-foreground md:sr-only"
                                        >Live updates</Label
                                    >
                                    <Checkbox
                                        :id="`${preference.event_type}-broadcast`"
                                        :aria-label="`Live updates for ${labelFor(preference.event_type)}`"
                                        :model-value="
                                            preference.broadcast_enabled
                                        "
                                        @update:model-value="
                                            (value) =>
                                                (preference.broadcast_enabled =
                                                    value === true)
                                        "
                                    />
                                </td>
                                <td
                                    class="px-4 py-4 max-md:block max-md:border-t max-md:border-border max-md:px-0 max-md:pt-3 max-md:pb-0"
                                >
                                    <Label
                                        :for="`${preference.event_type}-digest`"
                                        class="mb-1.5 block text-sm font-normal text-muted-foreground md:sr-only"
                                    >
                                        Email frequency
                                    </Label>
                                    <select
                                        :id="`${preference.event_type}-digest`"
                                        :aria-label="`Email frequency for ${labelFor(preference.event_type)}`"
                                        :disabled="!preference.mail_enabled"
                                        :title="
                                            preference.mail_enabled
                                                ? undefined
                                                : 'Turn on Email to choose frequency'
                                        "
                                        v-model="preference.digest_frequency"
                                        class="prism-field md:min-w-32"
                                    >
                                        <option value="instant">
                                            Right away
                                        </option>
                                        <option value="daily">
                                            Once a day
                                        </option>
                                    </select>
                                    <p
                                        v-if="!preference.mail_enabled"
                                        class="mt-1 text-[11px] text-muted-foreground"
                                    >
                                        Email off
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <InputError
                id="notification-preferences-error"
                :message="form.errors.preferences"
            />

            <div class="prism-actions">
                <Button
                    type="submit"
                    :disabled="form.processing || preferencesChangedElsewhere"
                >
                    {{ form.processing ? 'Saving…' : 'Save changes' }}
                </Button>
            </div>
        </form>
    </div>
</template>
