<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateNotificationPreferencesRequest;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Notifications\TestNotification;
use App\Services\AuditLogService;
use App\Services\NotificationPreferenceDefaults;
use App\Support\NotificationPreferenceData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class NotificationPreferenceController extends Controller
{
    public function edit(Request $request, NotificationPreferenceDefaults $defaults): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $this->authorize('viewAny', NotificationPreference::class);

        $storedPreferences = NotificationPreference::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('event_type');

        $eventTypes = $defaults->eventTypesForUser($user);

        $defaultPreferences = collect($eventTypes)
            ->map(fn (string $eventType): array => [
                'event_type' => $eventType,
                ...$defaults->forUserEvent($user, $eventType)->toArray(),
            ])
            ->values()
            ->all();

        $preferences = collect($eventTypes)
            ->map(function (string $eventType) use ($user, $defaults, $storedPreferences): array {
                $stored = $storedPreferences->get($eventType);
                $resolved = $stored instanceof NotificationPreference
                    ? NotificationPreferenceData::fromModel($stored)
                    : $defaults->forUserEvent($user, $eventType);

                return [
                    'event_type' => $eventType,
                    ...$resolved->toArray(),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('settings/NotificationPreferences', [
            'preferences' => $preferences,
            'defaultPreferences' => $defaultPreferences,
            'eventTypes' => $defaults->optionsForUser($user),
        ]);
    }

    public function update(UpdateNotificationPreferencesRequest $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $validatedPreferences = $request->validated('preferences');

        DB::transaction(function () use ($user, $validatedPreferences): void {
            $storedPreferences = NotificationPreference::query()
                ->where('user_id', $user->id)
                ->get()
                ->keyBy('event_type');

            foreach ($validatedPreferences as $preference) {
                $notificationPreference = $storedPreferences->get($preference['event_type'])
                    ?? new NotificationPreference([
                        'user_id' => $user->id,
                        'event_type' => $preference['event_type'],
                    ]);

                $this->authorize('update', $notificationPreference);

                $notificationPreference->fill([
                    'mail_enabled' => $preference['mail_enabled'],
                    'database_enabled' => $preference['database_enabled'],
                    'broadcast_enabled' => $preference['broadcast_enabled'],
                    'digest_frequency' => $preference['digest_frequency'],
                ])->save();
            }

            AuditLogService::logCustom(
                'notification_preferences_update',
                __('Notification preferences updated.'),
                $user,
                null,
                ['preference_count' => count($validatedPreferences)],
            );
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Notification preferences updated.'),
        ]);

        return to_route('notification-preferences.edit');
    }

    public function sendTest(Request $request, NotificationPreferenceDefaults $defaults): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $this->authorize('viewAny', NotificationPreference::class);

        $storedPreferences = NotificationPreference::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('event_type');

        $hasAnyMailEnabled = collect($defaults->eventTypesForUser($user))
            ->contains(function (string $eventType) use ($user, $defaults, $storedPreferences): bool {
                $stored = $storedPreferences->get($eventType);

                return $stored instanceof NotificationPreference
                    ? (bool) $stored->mail_enabled
                    : $defaults->forUserEvent($user, $eventType)->mailEnabled;
            });

        // Send in-app and live alert first so it always lands immediately.
        $user->notify(new TestNotification(['database', 'broadcast']));

        $emailSent = false;

        if ($hasAnyMailEnabled && trim($user->email) !== '') {
            try {
                $user->notify(new TestNotification(['mail']));
                $emailSent = true;
            } catch (Throwable $exception) {
                Log::warning('Test notification email failed to send.', [
                    'user_id' => $user->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $emailSent
                ? __('Test notification sent to your bell menu and email.')
                : __('Test notification sent to your bell menu.'),
        ]);

        return to_route('notification-preferences.edit');
    }
}
