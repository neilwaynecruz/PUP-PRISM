<?php

namespace App\Http\Controllers\Settings;

use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use App\Models\User;
use App\Services\AuditLogService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class SecurityController extends Controller
{
    use PasswordValidationRules;

    public function __construct()
    {
        if (Features::canManageTwoFactorAuthentication()
            && Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword')) {
            $this->middleware('password.confirm')->only('edit', 'setupData');
        }
    }

    /**
     * Show the user's security settings page.
     */
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $supportsSessionManagement = $this->supportsDatabaseSessions();

        $props = [
            'canManageTwoFactor' => Features::canManageTwoFactorAuthentication(),
            'passwordRequirements' => $this->passwordRequirementHints(),
            'supportsSessionManagement' => $supportsSessionManagement,
            'sessions' => $supportsSessionManagement
                ? $this->activeSessionsFor($user, $request->session()->getId())
                : [],
        ];

        if (Features::canManageTwoFactorAuthentication()) {
            $props['twoFactorEnabled'] = $user->hasEnabledTwoFactorAuthentication();
            $props['twoFactorConfirmed'] = $user->hasConfirmedTwoFactorAuthentication();
            $props['twoFactorSetupPending'] = $user->hasPendingTwoFactorAuthenticationSetup();
            $props['requiresConfirmation'] = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
            $props['requiresPrivilegedTwoFactor'] = $user->requiresPrivilegedTwoFactorConfirmation();
        }

        return Inertia::render('settings/Security', $props);
    }

    /**
     * Fetch the authenticated user's pending two-factor setup data.
     */
    public function setupData(TwoFactorAuthenticationRequest $request): JsonResponse
    {
        abort_unless(Features::canManageTwoFactorAuthentication(), 404);
        abort_if(
            $request->user()->two_factor_secret === null,
            404,
            'Two-factor authentication has not been enabled.',
        );

        return response()->json([
            'svg' => $request->user()->twoFactorQrCodeSvg(),
            'url' => $request->user()->twoFactorQrCodeUrl(),
            'secretKey' => Fortify::currentEncrypter()->decrypt($request->user()->two_factor_secret),
        ]);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->password,
        ]);

        AuditLogService::logCustom(
            'password_change',
            __('User password updated.'),
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }

    /**
     * Sign the authenticated user out of all other active sessions.
     */
    public function destroyOtherSessions(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        Auth::logoutOtherDevices($validated['password']);

        $removedCount = 0;

        if ($this->supportsDatabaseSessions()) {
            $removedCount = DB::table($this->sessionTable())
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        AuditLogService::logCustom(
            'sessions_revoked_other_devices',
            __('Signed out of all other devices.'),
            $user,
            null,
            ['removed_sessions' => $removedCount],
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Signed out of all other devices.'),
        ]);

        return back();
    }

    private function supportsDatabaseSessions(): bool
    {
        return config('session.driver') === 'database'
            && Schema::hasTable($this->sessionTable());
    }

    private function sessionTable(): string
    {
        $table = config('session.table', 'sessions');

        return is_string($table) && $table !== '' ? $table : 'sessions';
    }

    /**
     * @return list<array{id: string, device_label: string, ip_address: string, is_current: bool, last_active_human: string, last_active_at: string}>
     */
    private function activeSessionsFor(User $user, string $currentSessionId): array
    {
        return DB::table($this->sessionTable())
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(function (object $session) use ($currentSessionId): array {
                $lastActive = CarbonImmutable::createFromTimestamp((int) $session->last_activity);

                return [
                    'id' => (string) $session->id,
                    'device_label' => $this->describeUserAgent((string) ($session->user_agent ?? '')),
                    'ip_address' => (string) ($session->ip_address ?: __('Unknown address')),
                    'is_current' => (string) $session->id === $currentSessionId,
                    'last_active_human' => $lastActive->diffForHumans(),
                    'last_active_at' => $lastActive->format('M d, Y · g:i A'),
                ];
            })
            ->values()
            ->all();
    }

    private function describeUserAgent(string $userAgent): string
    {
        if (trim($userAgent) === '') {
            return __('Unknown browser');
        }

        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Microsoft Edge',
            str_contains($userAgent, 'OPR/'), str_contains($userAgent, 'Opera') => 'Opera',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => __('Web browser'),
        };

        $platform = match (true) {
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') => 'iPad',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Macintosh'), str_contains($userAgent, 'Mac OS X') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => null,
        };

        return $platform !== null ? "{$browser} on {$platform}" : $browser;
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function passwordRequirementHints(): array
    {
        if (app()->isProduction()) {
            return [
                ['key' => 'min12', 'label' => __('At least 12 characters')],
                ['key' => 'mixed', 'label' => __('Both uppercase and lowercase letters')],
                ['key' => 'number', 'label' => __('At least one number')],
                ['key' => 'symbol', 'label' => __('At least one symbol (e.g. ! @ # $)')],
            ];
        }

        return [
            ['key' => 'min8', 'label' => __('At least 8 characters')],
            ['key' => 'mixed', 'label' => __('Mix of uppercase and lowercase letters (recommended)')],
            ['key' => 'number', 'label' => __('Numbers or symbols for extra strength (recommended)')],
        ];
    }
}
