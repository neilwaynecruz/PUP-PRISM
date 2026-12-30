<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\HandoverLog;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $user->loadMissing(['roles:id,name', 'position:id,title,department_id', 'position.department:id,name']);

        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => true,
            'status' => $request->session()->get('status'),
            'accountSummary' => [
                'roles' => $user->roles->pluck('name')->values()->all(),
                'position_title' => $user->position?->title,
                'department_name' => $user->position?->department?->name,
                'email_verified' => $user->email_verified_at !== null,
                'member_since' => $user->created_at?->format('M d, Y'),
            ],
            'deletionGuard' => $this->evaluateDeletionGuard($user),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $oldEmail = $user->email;

        $user->fill($request->validated());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($oldEmail !== $user->email) {
            AuditLogService::logCustom(
                'profile_email_change',
                __('Profile email changed.'),
                $user,
                ['email' => $oldEmail],
                ['email' => $user->email],
            );
        } else {
            AuditLogService::logCustom(
                'profile_update',
                __('Profile updated.'),
                $user,
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $guard = $this->evaluateDeletionGuard($user);

        if (! $guard['can_delete']) {
            return back()->withErrors([
                'password' => $guard['reason'] ?? __('Your account cannot be deleted right now.'),
            ]);
        }

        AuditLogService::logCustom(
            'profile_delete',
            __('User account deleted.'),
            $user,
        );

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * @return array{can_delete: bool, reason: ?string}
     */
    private function evaluateDeletionGuard(User $user): array
    {
        if ($user->hasRole('Admin')) {
            $hasAnotherActiveAdmin = User::role('Admin')
                ->where('is_active', true)
                ->whereKeyNot($user->id)
                ->exists();

            if (! $hasAnotherActiveAdmin) {
                return [
                    'can_delete' => false,
                    'reason' => __('You are the only active Admin account. Assign another active Admin before deleting this account.'),
                ];
            }
        }

        $activeHandoverCount = HandoverLog::query()
            ->where('to_user_id', $user->id)
            ->whereNotNull('verified_at')
            ->whereNull('cancelled_at')
            ->whereNull('returned_at')
            ->count();

        if ($activeHandoverCount > 0) {
            return [
                'can_delete' => false,
                'reason' => trans_choice(
                    'You currently have :count assigned asset that has not been returned yet. Return or transfer it before deleting your account.|You currently have :count assigned assets that have not been returned yet. Return or transfer them before deleting your account.',
                    $activeHandoverCount,
                    ['count' => $activeHandoverCount],
                ),
            ];
        }

        return [
            'can_delete' => true,
            'reason' => null,
        ];
    }
}
