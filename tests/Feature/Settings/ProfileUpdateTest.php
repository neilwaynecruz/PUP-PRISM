<?php

use App\Models\Department;
use App\Models\HandoverLog;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

test('profile page exposes account summary and deletion guard', function () {
    (new RoleSeeder)->run();

    $department = Department::factory()->create(['name' => 'Information Technology Office']);
    $position = Position::factory()->create([
        'department_id' => $department->id,
        'title' => 'Systems Specialist',
    ]);
    $user = User::factory()->create(['position_id' => $position->id]);
    $user->assignRole('Property Custodian');

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Profile')
            ->where('accountSummary.roles', ['Property Custodian'])
            ->where('accountSummary.position_title', 'Systems Specialist')
            ->where('accountSummary.department_name', 'Information Technology Office')
            ->where('accountSummary.email_verified', true)
            ->where('deletionGuard.can_delete', true),
        );
});

test('the only active admin cannot delete their own account', function () {
    (new RoleSeeder)->run();

    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole('Admin');

    $this->actingAs($admin)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('deletionGuard.can_delete', false),
        );

    $this->actingAs($admin)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ])
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($admin->fresh())->not->toBeNull();
});

test('user with an active unreturned handover cannot delete their account', function () {
    $recipient = User::factory()->create();

    HandoverLog::factory()->create([
        'to_user_id' => $recipient->id,
        'verified_at' => now()->subDay(),
        'cancelled_at' => null,
        'returned_at' => null,
    ]);

    $this->actingAs($recipient)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ])
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($recipient->fresh())->not->toBeNull();
});
