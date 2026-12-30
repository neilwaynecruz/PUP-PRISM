<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;

beforeEach(function () {
    (new RoleSeeder)->run();
    $this->withoutVite();
});

function confirmedApiTokenUser(string $role): User
{
    $user = User::factory()->withTwoFactor()->create();
    $user->assignRole($role);

    return $user;
}

test('current credentials preserve session, transient, and personal token identities', function () {
    $user = User::factory()->make();

    expect($user->currentAccessToken())->toBeNull();

    $transientToken = new TransientToken;
    $user->withAccessToken($transientToken);
    expect($user->currentAccessToken())->toBe($transientToken);

    $personalToken = new PersonalAccessToken;
    $user->withAccessToken($personalToken);
    expect($user->currentAccessToken())->toBe($personalToken);
});

test('admin and supply head can view the api token settings page', function (string $role) {
    $user = confirmedApiTokenUser($role);

    $this->actingAs($user)
        ->get(route('api-tokens.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/ApiTokens')
            ->has('tokens')
            ->has('abilityOptions', 2),
        );
})->with([
    'admin' => 'Admin',
    'supply head' => 'Supply Head',
]);

test('other authenticated users cannot view the api token settings page', function (?string $role) {
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role);
    }

    $this->actingAs($user)
        ->get(route('api-tokens.index'))
        ->assertForbidden();
})->with([
    'property custodian' => 'Property Custodian',
    'roleless user' => null,
]);

test('api token creation validates required fields', function () {
    $user = confirmedApiTokenUser('Admin');

    $this->actingAs($user)
        ->from(route('api-tokens.index'))
        ->post(route('api-tokens.store'), [
            'name' => '',
            'abilities' => [],
        ])
        ->assertSessionHasErrors(['name', 'abilities'])
        ->assertRedirect(route('api-tokens.index'));
});

test('api token can be created and shown once', function () {
    $user = confirmedApiTokenUser('Admin');

    $this->actingAs($user);

    $this->followingRedirects()
        ->post(route('api-tokens.store'), [
            'name' => 'Inventory CLI',
            'abilities' => ['read'],
        ])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/ApiTokens')
            ->has('newToken', fn (Assert $newToken) => $newToken
                ->where(
                    'name',
                    fn (mixed $value): bool => $value === 'Inventory CLI',
                )
                ->has('ability_labels')
                ->where(
                    'plain_text_token',
                    fn (mixed $value): bool => is_string($value) && $value !== '',
                )
                ->etc(),
            ),
        );

    $token = $user->tokens()->latest('id')->first();

    expect($token)->not->toBeNull();
    expect($token?->abilities)->toBe(['read']);

    $this->get(route('api-tokens.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/ApiTokens')
            ->where('newToken', null),
        );
});

test('api token can be revoked', function () {
    $user = confirmedApiTokenUser('Admin');
    $token = $user->createToken('Inventory CLI', ['read'])->accessToken;

    $this->actingAs($user)
        ->delete(route('api-tokens.destroy', $token->id))
        ->assertRedirect(route('api-tokens.index'));

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $token->id,
    ]);
});

test('users cannot revoke another users api token', function () {
    $actingUser = confirmedApiTokenUser('Admin');

    $otherUser = confirmedApiTokenUser('Admin');
    $token = $otherUser->createToken('External integration', ['read'])->accessToken;

    $this->actingAs($actingUser)
        ->delete(route('api-tokens.destroy', $token->id))
        ->assertNotFound();

    $this->assertDatabaseHas('personal_access_tokens', [
        'id' => $token->id,
    ]);
});

test('api tokens support expiration choices and flag expired tokens', function () {
    $user = confirmedApiTokenUser('Admin');

    $this->actingAs($user)
        ->post(route('api-tokens.store'), [
            'name' => 'Power BI Sync',
            'abilities' => ['read'],
            'expiration' => '30_days',
        ])
        ->assertRedirect(route('api-tokens.index'));

    $created = $user->tokens()->where('name', 'Power BI Sync')->first();
    expect($created?->expires_at)->not->toBeNull();
    expect((int) round(now()->diffInDays($created->expires_at)))->toBeGreaterThanOrEqual(29);

    $expiredToken = $user->createToken('Old Script', ['read'], now()->subDay())->accessToken;

    $this->actingAs($user)
        ->get(route('api-tokens.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/ApiTokens')
            ->has('expirationOptions', 4)
            ->where('apiBaseUrl', url('/api'))
            ->has('tokens', 2)
            ->where('tokens.0.id', $expiredToken->id)
            ->where('tokens.0.is_expired', true)
            ->where('tokens.1.is_expired', false),
        );
});
