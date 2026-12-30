<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreApiTokenRequest;
use App\Models\User;
use App\Services\AuditLogService;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

class ApiTokenController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return Inertia::render('settings/ApiTokens', [
            'tokens' => $user->tokens()
                ->latest('id')
                ->get()
                ->map(function (PersonalAccessToken $token): array {
                    $expiresAt = $this->resolveExpiresAt($token);

                    return [
                        'id' => $token->id,
                        'name' => $token->name,
                        'abilities' => $this->normalizeAbilities($token->abilities),
                        'ability_labels' => $this->abilityLabels($token->abilities),
                        'last_used_at' => $token->last_used_at?->toIso8601String(),
                        'created_at' => $token->created_at?->toIso8601String(),
                        'expires_at' => $expiresAt?->toIso8601String(),
                        'is_expired' => $expiresAt !== null && $expiresAt->isPast(),
                    ];
                })
                ->values()
                ->all(),
            'abilityOptions' => [
                [
                    'value' => 'read',
                    'label' => 'Read access',
                    'description' => 'View products, assets, stock history, and supply requests.',
                ],
                [
                    'value' => 'write',
                    'label' => 'Write access',
                    'description' => 'Submit new supply requests on your behalf.',
                ],
            ],
            'expirationOptions' => [
                ['value' => '30_days', 'label' => '30 days'],
                ['value' => '90_days', 'label' => '90 days (Recommended)'],
                ['value' => '1_year', 'label' => '1 year'],
                ['value' => 'never', 'label' => 'Never expires'],
            ],
            'apiBaseUrl' => url('/api'),
            'newToken' => $request->session()->pull('apiToken'),
        ]);
    }

    public function store(StoreApiTokenRequest $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $validated = $request->validated();
        $expiration = (string) ($validated['expiration'] ?? 'never');
        $expiresAt = $this->resolveRequestedExpiration($expiration);

        $token = $user->createToken($validated['name'], $validated['abilities'], $expiresAt);

        AuditLogService::logCustom(
            'api_token_create',
            __('API token :name created.', ['name' => $validated['name']]),
            $user,
            null,
            [
                'token_name' => $validated['name'],
                'abilities' => $validated['abilities'],
                'expiration' => $expiration,
            ],
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('API token created. Copy it now, because you will not see it again.'),
        ]);

        return to_route('api-tokens.index')->with('apiToken', [
            'name' => $token->accessToken->name,
            'plain_text_token' => $token->plainTextToken,
            'abilities' => $this->normalizeAbilities($token->accessToken->abilities),
            'ability_labels' => $this->abilityLabels($token->accessToken->abilities),
            'expires_at' => $this->resolveExpiresAt($token->accessToken)?->toIso8601String(),
        ]);
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $personalAccessToken = $user->tokens()->findOrFail($token);
        $tokenName = $personalAccessToken->name;
        $personalAccessToken->delete();

        AuditLogService::logCustom(
            'api_token_revoke',
            __('API token :name revoked.', ['name' => $tokenName]),
            $user,
            null,
            ['token_name' => $tokenName],
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('API token revoked.'),
        ]);

        return to_route('api-tokens.index');
    }

    /**
     * @param  array<int, string>|null  $abilities
     * @return array<int, string>
     */
    private function normalizeAbilities(?array $abilities): array
    {
        if (! is_array($abilities) || $abilities === []) {
            return ['*'];
        }

        return array_values($abilities);
    }

    /**
     * @param  array<int, string>|null  $abilities
     * @return array<int, string>
     */
    private function abilityLabels(?array $abilities): array
    {
        return array_map(
            static fn (string $ability): string => match ($ability) {
                'read' => 'Read',
                'write' => 'Write',
                '*' => 'Full access',
                default => ucfirst($ability),
            },
            $this->normalizeAbilities($abilities),
        );
    }

    private function resolveRequestedExpiration(string $expiration): ?CarbonInterface
    {
        return match ($expiration) {
            '30_days' => now()->addDays(30),
            '90_days' => now()->addDays(90),
            '1_year' => now()->addYear(),
            default => null,
        };
    }

    private function resolveExpiresAt(PersonalAccessToken $token): ?CarbonInterface
    {
        if ($token->expires_at !== null) {
            return $token->expires_at;
        }

        $expirationMinutes = config('sanctum.expiration');

        if (! is_numeric($expirationMinutes) || (int) $expirationMinutes <= 0) {
            return null;
        }

        return $token->created_at?->copy()->addMinutes((int) $expirationMinutes);
    }
}
