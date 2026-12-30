<?php

use App\Enums\AssetConditionStatus;
use App\Enums\AssetStatus;
use App\Enums\StockMovementReasonCode;
use App\Models\Asset;
use App\Models\HandoverLog;
use App\Models\Position;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\HandoverReceiptCopyNotification;
use App\Notifications\HandoverVerificationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->withoutVite();

    Role::findOrCreate('Admin');
    Role::findOrCreate('Property Custodian');
    Role::findOrCreate('Supply Head');
});

function directHandoverCustodian(): User
{
    $position = Position::factory()->create(['title' => 'Property Custodian']);
    $custodian = User::factory()->assignedPosition($position)->create();
    $custodian->assignRole('Property Custodian');

    return $custodian;
}

function directHandoverAsset(?Position $position = null, string $tag = 'TAG-DIR-001'): Asset
{
    return Asset::factory()->assignedToPosition($position ?? Position::factory()->create())->create([
        'product_id' => Product::factory()->asset()->create(['name' => 'Epson Projector X500'])->id,
        'status' => AssetStatus::Available,
        'condition_status' => AssetConditionStatus::Serviceable,
        'tag_code' => $tag,
    ]);
}

test('direct handover with a registered prism user completes immediately and updates custody', function () {
    Notification::fake();

    $custodian = directHandoverCustodian();
    $fromPosition = $custodian->position;
    $asset = directHandoverAsset($fromPosition, 'TAG-DIR-REG');
    $toPosition = Position::factory()->create(['title' => 'IT Laboratory Coordinator']);
    $recipient = User::factory()->assignedPosition($toPosition)->create(['name' => 'Prof. Ricardo Dalisay']);

    $this->actingAs($custodian)
        ->post(route('inventory.handover.store', absolute: false), [
            'handover_mode' => HandoverLog::MODE_DIRECT,
            'recipient_type' => 'account',
            'asset_tag_code' => $asset->tag_code,
            'to_user_id' => $recipient->id,
            'proof_type' => HandoverLog::PROOF_PAPER_FORM,
            'notes' => 'Signed PAR #2026-014 on file.',
        ])
        ->assertRedirect(route('inventory.handover.index', absolute: false));

    $handover = HandoverLog::query()->firstOrFail();

    expect($handover->handover_mode)->toBe(HandoverLog::MODE_DIRECT)
        ->and($handover->proof_type)->toBe(HandoverLog::PROOF_PAPER_FORM)
        ->and($handover->to_user_id)->toBe($recipient->id)
        ->and($handover->to_position_id)->toBe($toPosition->id)
        ->and($handover->verified_at)->not->toBeNull()
        ->and($handover->verified_by)->toBe($custodian->id)
        ->and($handover->status())->toBe(HandoverLog::STATUS_VERIFIED);

    $asset->refresh();
    expect($asset->status)->toBe(AssetStatus::CheckedOut)
        ->and($asset->position_id)->toBe($toPosition->id);

    $this->assertDatabaseHas('stock_movements', [
        'movement_type' => 'transfer',
        'asset_id' => $asset->id,
        'performed_by' => $custodian->id,
        'accountable_position_id' => $toPosition->id,
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'handover_direct',
        'model_id' => $handover->id,
    ]);

    Notification::assertNothingSent();
});

test('direct handover supports manual recipients without a prism account and exposes auto-suggestions', function () {
    Notification::fake();

    $custodian = directHandoverCustodian();
    $originalPosition = $custodian->position;
    $asset = directHandoverAsset($originalPosition, 'TAG-DIR-MAN');

    $this->actingAs($custodian)
        ->post(route('inventory.handover.store', absolute: false), [
            'handover_mode' => HandoverLog::MODE_DIRECT,
            'recipient_type' => 'manual',
            'asset_tag_code' => $asset->tag_code,
            'recipient_name' => 'Prof. Elena Villanueva',
            'recipient_department' => 'College of Education',
            'recipient_position' => 'Associate Professor',
            'recipient_email' => 'elena.villanueva@pup.edu.ph',
            'proof_type' => HandoverLog::PROOF_NONE,
            'send_receipt_email' => true,
            'notes' => 'Borrowed for Room 302 seminar.',
        ])
        ->assertRedirect(route('inventory.handover.index', absolute: false));

    $handover = HandoverLog::query()->firstOrFail();

    expect($handover->to_user_id)->toBeNull()
        ->and($handover->recipient_name)->toBe('Prof. Elena Villanueva')
        ->and($handover->recipient_department)->toBe('College of Education')
        ->and($handover->recipient_position)->toBe('Associate Professor')
        ->and($handover->recipient_email)->toBe('elena.villanueva@pup.edu.ph')
        ->and($handover->proof_type)->toBe(HandoverLog::PROOF_NONE)
        ->and($handover->isManualRecipient())->toBeTrue()
        ->and($handover->isActive())->toBeTrue();

    $asset->refresh();
    expect($asset->status)->toBe(AssetStatus::CheckedOut)
        ->and($asset->position_id)->toBe($originalPosition->id);

    Notification::assertSentOnDemand(
        HandoverReceiptCopyNotification::class,
        function (HandoverReceiptCopyNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($handover): bool {
            $mail = $notification->toMail($notifiable);

            return $notifiable->routes['mail'] === 'elena.villanueva@pup.edu.ph'
                && $notification->handoverLogId === $handover->id
                && str_contains($mail->subject ?? '', 'TAG-DIR-MAN')
                && $mail->actionUrl === null;
        },
    );

    $this->actingAs($custodian)
        ->get(route('inventory.handover.index', ['history_search' => 'Elena'], absolute: false))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('manualRecipientSuggestions.0.name', 'Prof. Elena Villanueva')
            ->where('manualRecipientSuggestions.0.department', 'College of Education')
            ->where('manualRecipientSuggestions.0.email', 'elena.villanueva@pup.edu.ph')
            ->where('recent.data.0.recipient_display_name', 'Prof. Elena Villanueva')
            ->where('recent.data.0.is_manual_recipient', true)
            ->where('recent.data.0.can_mark_returned', true));
});

test('direct handover with digital signature validates the signature image', function () {
    $custodian = directHandoverCustodian();
    $asset = directHandoverAsset($custodian->position, 'TAG-DIR-SIG');

    $this->actingAs($custodian)
        ->post(route('inventory.handover.store', absolute: false), [
            'handover_mode' => HandoverLog::MODE_DIRECT,
            'recipient_type' => 'manual',
            'asset_tag_code' => $asset->tag_code,
            'recipient_name' => 'Prof. Carlo Mendoza',
            'proof_type' => HandoverLog::PROOF_DIGITAL_SIGNATURE,
            'signature_png' => 'not-a-valid-png',
        ])
        ->assertSessionHasErrors('signature_png');

    expect(HandoverLog::query()->count())->toBe(0);

    $this->actingAs($custodian)
        ->post(route('inventory.handover.store', absolute: false), [
            'handover_mode' => HandoverLog::MODE_DIRECT,
            'recipient_type' => 'manual',
            'asset_tag_code' => $asset->tag_code,
            'recipient_name' => 'Prof. Carlo Mendoza',
            'proof_type' => HandoverLog::PROOF_DIGITAL_SIGNATURE,
            'signature_png' => validHandoverSignaturePng(),
        ])
        ->assertRedirect(route('inventory.handover.index', absolute: false));

    $handover = HandoverLog::query()->firstOrFail();

    expect($handover->proof_type)->toBe(HandoverLog::PROOF_DIGITAL_SIGNATURE)
        ->and($handover->signature_png)->toBe(validHandoverSignaturePng());
});

test('direct handover still succeeds if optional email receipt delivery throws an error', function () {
    $custodian = directHandoverCustodian();
    $asset = directHandoverAsset($custodian->position, 'TAG-DIR-MAILFAIL');

    Notification::shouldReceive('send')
        ->once()
        ->andThrow(new RuntimeException('SMTP connection timed out'));

    $this->actingAs($custodian)
        ->post(route('inventory.handover.store', absolute: false), [
            'handover_mode' => HandoverLog::MODE_DIRECT,
            'recipient_type' => 'manual',
            'asset_tag_code' => $asset->tag_code,
            'recipient_name' => 'Prof. Lorna Reyes',
            'recipient_email' => 'broken-smtp@pup.edu.ph',
            'proof_type' => HandoverLog::PROOF_NONE,
            'send_receipt_email' => true,
        ])
        ->assertRedirect(route('inventory.handover.index', absolute: false));

    expect(HandoverLog::query()->count())->toBe(1)
        ->and($asset->fresh()->status)->toBe(AssetStatus::CheckedOut);
});

test('remote approval mode rejects manual recipients and sends approval link for prism accounts', function () {
    Notification::fake();

    $custodian = directHandoverCustodian();
    $asset = directHandoverAsset($custodian->position, 'TAG-REM-001');
    $recipient = User::factory()->assignedPosition(Position::factory()->create())->create();

    $this->actingAs($custodian)
        ->post(route('inventory.handover.store', absolute: false), [
            'handover_mode' => HandoverLog::MODE_REMOTE,
            'recipient_type' => 'manual',
            'asset_tag_code' => $asset->tag_code,
            'recipient_name' => 'Outside Guest',
        ])
        ->assertSessionHasErrors('recipient_type');

    $this->actingAs($custodian)
        ->post(route('inventory.handover.store', absolute: false), [
            'handover_mode' => HandoverLog::MODE_REMOTE,
            'recipient_type' => 'account',
            'asset_tag_code' => $asset->tag_code,
            'to_user_id' => $recipient->id,
        ])
        ->assertRedirect(route('inventory.handover.index', absolute: false));

    Notification::assertSentTo($recipient, HandoverVerificationNotification::class);
    expect(HandoverLog::query()->firstOrFail()->status())->toBe(HandoverLog::STATUS_PENDING);
});

test('mark returned restores asset to available in good condition and prevents double returns', function () {
    $custodian = directHandoverCustodian();
    $officePosition = $custodian->position;
    $borrowerPosition = Position::factory()->create(['title' => 'Dean Office']);
    $borrower = User::factory()->assignedPosition($borrowerPosition)->create();
    $asset = directHandoverAsset($officePosition, 'TAG-RET-GOOD');

    $this->actingAs($custodian)
        ->post(route('inventory.handover.store', absolute: false), [
            'handover_mode' => HandoverLog::MODE_DIRECT,
            'recipient_type' => 'account',
            'asset_tag_code' => $asset->tag_code,
            'to_user_id' => $borrower->id,
            'proof_type' => HandoverLog::PROOF_NONE,
        ])
        ->assertRedirect();

    $handover = HandoverLog::query()->firstOrFail();

    $this->actingAs($custodian)
        ->post(route('inventory.handover.return', $handover, absolute: false), [
            'return_condition' => HandoverLog::RETURN_CONDITION_GOOD,
            'return_notes' => 'Returned complete with remote and bag.',
        ])
        ->assertRedirect();

    $handover->refresh();
    $asset->refresh();

    expect($handover->status())->toBe(HandoverLog::STATUS_RETURNED)
        ->and($handover->returned_at)->not->toBeNull()
        ->and($handover->returned_by)->toBe($custodian->id)
        ->and($handover->return_condition)->toBe(HandoverLog::RETURN_CONDITION_GOOD)
        ->and($handover->return_notes)->toBe('Returned complete with remote and bag.')
        ->and($asset->status)->toBe(AssetStatus::Available)
        ->and($asset->condition_status)->toBe(AssetConditionStatus::Serviceable)
        ->and($asset->position_id)->toBe($officePosition->id);

    $this->assertDatabaseHas('stock_movements', [
        'movement_type' => 'return',
        'reason_code' => StockMovementReasonCode::ReturnToStock->value,
        'asset_id' => $asset->id,
        'accountable_position_id' => $officePosition->id,
    ]);

    // Attempting to return the same handover a second time does not create another return movement.
    $movementCountBefore = StockMovement::query()->where('movement_type', 'return')->count();

    $this->actingAs($custodian)
        ->post(route('inventory.handover.return', $handover, absolute: false), [
            'return_condition' => HandoverLog::RETURN_CONDITION_GOOD,
        ])
        ->assertRedirect();

    expect(StockMovement::query()->where('movement_type', 'return')->count())->toBe($movementCountBefore);

    // Asset can immediately be handed over again after return.
    $this->actingAs($custodian)
        ->post(route('inventory.handover.store', absolute: false), [
            'handover_mode' => HandoverLog::MODE_DIRECT,
            'recipient_type' => 'manual',
            'asset_tag_code' => $asset->tag_code,
            'recipient_name' => 'Prof. Second Borrower',
            'proof_type' => HandoverLog::PROOF_NONE,
        ])
        ->assertRedirect(route('inventory.handover.index', absolute: false));

    expect(HandoverLog::query()->count())->toBe(2);
});

test('mark returned flags asset as unusable when returned needing repair and blocks stale active returns', function () {
    $custodian = directHandoverCustodian();
    $officePosition = $custodian->position;
    $asset = directHandoverAsset($officePosition, 'TAG-RET-BAD');

    $olderActive = HandoverLog::factory()->direct()->manualRecipient('Prof. First')->create([
        'asset_id' => $asset->id,
        'from_user_id' => $custodian->id,
        'from_position_id' => $officePosition->id,
        'initiated_by' => $custodian->id,
    ]);

    $latestActive = HandoverLog::factory()->direct()->manualRecipient('Prof. Second')->create([
        'asset_id' => $asset->id,
        'from_user_id' => $custodian->id,
        'from_position_id' => $officePosition->id,
        'initiated_by' => $custodian->id,
    ]);

    $asset->update(['status' => AssetStatus::CheckedOut]);

    // Older active handover cannot be marked returned while a newer active one exists.
    $this->actingAs($custodian)
        ->post(route('inventory.handover.return', $olderActive, absolute: false), [
            'return_condition' => HandoverLog::RETURN_CONDITION_GOOD,
        ])
        ->assertRedirect();

    expect($olderActive->fresh()->returned_at)->toBeNull();

    // Latest active handover can be marked returned as Unusable.
    $this->actingAs($custodian)
        ->post(route('inventory.handover.return', $latestActive, absolute: false), [
            'return_condition' => HandoverLog::RETURN_CONDITION_UNUSABLE,
            'return_notes' => 'Lamp bulb burned out.',
        ])
        ->assertRedirect();

    expect($latestActive->fresh()->status())->toBe(HandoverLog::STATUS_RETURNED)
        ->and($asset->fresh()->status)->toBe(AssetStatus::Unserviceable)
        ->and($asset->fresh()->condition_status)->toBe(AssetConditionStatus::Unserviceable);

    // Non-custodian cannot call the return endpoint.
    $regularUser = User::factory()->create();
    $this->actingAs($regularUser)
        ->post(route('inventory.handover.return', $olderActive, absolute: false), [
            'return_condition' => HandoverLog::RETURN_CONDITION_GOOD,
        ])
        ->assertForbidden();
});

test('handover receipt pdf and blade view render manual recipient details, proof type, and return details', function () {
    $custodian = directHandoverCustodian();
    $asset = directHandoverAsset($custodian->position, 'TAG-PDF-001');

    $handover = HandoverLog::factory()
        ->direct(HandoverLog::PROOF_PAPER_FORM)
        ->manualRecipient('Prof. Teresita Cruz', 'College of Accountancy', 'Department Chair', 'teresita@pup.edu.ph')
        ->returned(HandoverLog::RETURN_CONDITION_GOOD, 'Verified complete on return.')
        ->create([
            'asset_id' => $asset->id,
            'from_user_id' => $custodian->id,
            'from_position_id' => $custodian->position_id,
            'initiated_by' => $custodian->id,
            'verified_by' => $custodian->id,
            'returned_by' => $custodian->id,
        ]);

    $rendered = view('inventory.handover_receipt', [
        'handover' => $handover->load([
            'asset.product',
            'fromUser',
            'fromPosition.department',
            'verifiedBy',
            'returnedBy',
        ]),
        'emblemDataUri' => null,
    ])->render();

    expect($rendered)
        ->toContain('Prof. Teresita Cruz')
        ->toContain('College of Accountancy')
        ->toContain('Signed Paper Form (PAR)')
        ->toContain('Return Confirmation Details')
        ->toContain('Available (Good Condition)')
        ->toContain('Verified complete on return.')
        ->toContain('For internal responsibility only.')
        ->toContain('does not replace external legal contracts');

    $this->actingAs($custodian)
        ->get(route('inventory.handover.receipt', $handover, absolute: false))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('admin-created accounts are auto-verified and can land straight on dashboard when 2fa is optional', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');

    $position = Position::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.users.store', absolute: false), [
            'name' => 'New Supply Head',
            'email' => 'new-supply-head@pup.edu.ph',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
            'role' => 'Supply Head',
            'position_id' => $position->id,
        ])
        ->assertRedirect();

    $createdUser = User::query()->where('email', 'new-supply-head@pup.edu.ph')->firstOrFail();

    expect($createdUser->email_verified_at)->not->toBeNull()
        ->and($createdUser->requiresPrivilegedTwoFactorConfirmation())->toBeFalse();

    $this->actingAs($createdUser)
        ->get(route('dashboard', absolute: false))
        ->assertOk();
});
