<?php

use App\Events\InventoryRealtimeMessage;
use App\Models\InventoryCountSession;
use App\Models\Position;
use App\Models\Requisition;
use App\Models\User;
use App\Services\InventoryRealtimeService;
use App\Services\NotificationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

uses()->group('realtime');

beforeEach(function () {
    Notification::fake();
    Event::fake([InventoryRealtimeMessage::class]);

    (new RoleSeeder)->run();
});

test('notification service dispatches a realtime requisition event', function () {
    $supplyHead = User::factory()->create();
    $supplyHead->assignRole('Supply Head');

    $requester = User::factory()->create([
        'position_id' => Position::factory()->create()->id,
    ]);

    $requisition = Requisition::factory()->create([
        'requester_id' => $requester->id,
    ]);

    app(NotificationService::class)->requisitionSubmitted($requisition);

    Event::assertDispatched(InventoryRealtimeMessage::class, function (InventoryRealtimeMessage $event) use ($requisition) {
        return $event->entity === 'requisition'
            && $event->action === 'submitted'
            && $event->context['requisition_id'] === $requisition->id
            && $event->modules === ['dashboard', 'requisitions', 'audit-logs']
            && $event->roles === ['admin', 'supply-head'];
    });
});

test('count signals go only to administrators and the assigned participants with no record data', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $notAssigned = User::factory()->create();
    $notAssigned->assignRole('Supply Head');
    $assigned = User::factory()->create();
    $assigned->assignRole('Property Custodian');
    $session = new InventoryCountSession(['created_by' => $assigned->id, 'assigned_to' => $assigned->id]);
    $session->id = 42;

    app(InventoryRealtimeService::class)->auditedChanges([$session]);

    Event::assertDispatched(InventoryRealtimeMessage::class, function (InventoryRealtimeMessage $event) use ($admin, $assigned) {
        if ($event->modules !== ['counts']) {
            return false;
        }

        expect($event->broadcastWith())->toBe(['modules' => ['counts']])
            ->and(array_map(strval(...), $event->broadcastOn()))
            ->toEqualCanonicalizing(["private-App.Models.User.{$admin->id}", "private-App.Models.User.{$assigned->id}"]);

        return true;
    });
});

test('rolled back mutations do not dispatch an inventory signal', function () {
    DB::beginTransaction();

    try {
        app(InventoryRealtimeService::class)->invalidate(['products'], ['admin']);
        Event::assertNotDispatched(InventoryRealtimeMessage::class);
    } finally {
        DB::rollBack();
    }

    Event::assertNotDispatched(InventoryRealtimeMessage::class);
});

test('an authenticated user cannot subscribe to another account or a legacy role channel', function () {
    config(['broadcasting.default' => 'pusher', 'broadcasting.connections.pusher.key' => 'test', 'broadcasting.connections.pusher.secret' => 'test', 'broadcasting.connections.pusher.app_id' => 'test', 'broadcasting.connections.pusher.options.host' => 'localhost']);
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)->postJson('/broadcasting/auth', [
        'socket_id' => '123.456',
        'channel_name' => "private-App.Models.User.{$other->id}",
    ])->assertForbidden();

    $this->postJson('/broadcasting/auth', [
        'socket_id' => '123.456',
        'channel_name' => 'private-inventory.role.admin',
    ])->assertForbidden();
});

test('a deactivated user receives a 401 json response from the session status endpoint', function () {
    $user = User::factory()->create(['is_active' => false]);

    $this->actingAs($user)
        ->getJson(route('session.status'))
        ->assertUnauthorized()
        ->assertJson([
            'message' => __('Your account has been deactivated. Please contact an administrator.'),
        ]);

    $this->assertGuest();
});
