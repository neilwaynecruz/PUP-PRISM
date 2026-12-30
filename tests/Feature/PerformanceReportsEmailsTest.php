<?php

use App\Enums\BookingStatus;
use App\Enums\PurchaseOrderStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Asset;
use App\Models\Booking;
use App\Models\HandoverLog;
use App\Models\Position;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Requisition;
use App\Models\RequisitionLine;
use App\Models\StockLot;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\BookingStatusChangedNotification;
use App\Notifications\BookingSubmittedNotification;
use App\Notifications\DailyNotificationDigest;
use App\Notifications\ExpiringStockAlertNotification;
use App\Notifications\HandoverVerificationNotification;
use App\Notifications\LowStockAlertNotification;
use App\Notifications\ProcurementRecommendationNotification;
use App\Notifications\PurchaseOrderSentNotification;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use App\Notifications\RequisitionStatusChangedNotification;
use App\Notifications\RequisitionSubmittedNotification;
use App\Services\DashboardStatsService;
use App\Services\MasterData\MasterDataUsageService;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    Role::findOrCreate('Admin');
    Role::findOrCreate('Supply Head');
    Role::findOrCreate('Property Custodian');
    $this->withoutVite();
});

test('shared inertia notification header caches per user and invalidates on markAsRead', function () {
    $user = User::factory()->withTwoFactor()->create();
    $user->assignRole('Admin');

    $notificationId = (string) str()->uuid();
    DatabaseNotification::query()->create([
        'id' => $notificationId,
        'type' => LowStockAlertNotification::class,
        'notifiable_type' => User::class,
        'notifiable_id' => $user->id,
        'data' => [
            'title' => 'Low stock alert',
            'message' => 'Paper stock is low.',
            'category' => 'inventory',
            'severity' => 'warning',
        ],
    ]);

    // Warm cache on first visit
    $this->actingAs($user)->get(route('dashboard', absolute: false))->assertSuccessful();
    expect(Cache::has(HandleInertiaRequests::notificationCacheKey($user->id)))->toBeTrue();

    // Second visit should not hit the notifications table
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        if (str_contains(strtolower($query->sql), 'notifications')) {
            $queries[] = $query->sql;
        }
    });

    $this->actingAs($user)->get(route('dashboard', absolute: false))->assertSuccessful();
    expect($queries)->toBeEmpty();

    // Marking read invalidates cache immediately
    $this->actingAs($user)->put(route('notifications.read', $notificationId, absolute: false))->assertRedirect();
    expect(Cache::has(HandleInertiaRequests::notificationCacheKey($user->id)))->toBeFalse();
});

test('position edit does not repeat master data usage count queries', function () {
    $admin = User::factory()->withTwoFactor()->create();
    $admin->assignRole('Admin');
    $position = Position::factory()->create();

    $usage = app(MasterDataUsageService::class);
    $counts = $usage->positionCounts($position);

    $queryCount = 0;
    DB::listen(function () use (&$queryCount): void {
        $queryCount++;
    });

    $usage->positionWarnings($position, $counts);
    $usage->canDeletePosition($position, $counts);

    expect($queryCount)->toBe(0);
});

test('dashboard recently deleted resolves deleted_by user name', function () {
    $admin = User::factory()->withTwoFactor()->create(['name' => 'Elena Reyes']);
    $admin->assignRole('Admin');

    $product = Product::factory()->consumable()->create(['name' => 'Deleted Marker']);
    $product->forceFill(['deleted_by' => $admin->id])->save();
    $product->delete();

    $stats = app(DashboardStatsService::class)->getAdminStats(['from' => null, 'to' => null]);

    expect($stats['recentlyDeleted'])->toHaveCount(1)
        ->and($stats['recentlyDeleted'][0]['deleted_by'])->toBe('Elena Reyes');
});

test('supply head booking report is scoped to their own bookings only', function () {
    $supplyHead = User::factory()->withTwoFactor()->create();
    $supplyHead->assignRole('Supply Head');
    $otherUser = User::factory()->create();

    $position = Position::factory()->create();
    $asset = Asset::factory()->assignedToPosition($position)->create();

    Booking::factory()->create([
        'asset_id' => $asset->id,
        'requester_id' => $supplyHead->id,
        'requester_position_id' => $position->id,
        'status' => BookingStatus::Approved,
        'start_at' => now()->addDay(),
        'end_at' => now()->addDay()->addHours(2),
        'purpose' => 'Own Supply Head Booking',
    ]);

    Booking::factory()->create([
        'asset_id' => $asset->id,
        'requester_id' => $otherUser->id,
        'requester_position_id' => $position->id,
        'status' => BookingStatus::Approved,
        'start_at' => now()->addDay(),
        'end_at' => now()->addDay()->addHours(2),
        'purpose' => 'Private Other User Booking',
    ]);

    $response = $this->actingAs($supplyHead)
        ->get(route('inventory.reports.bookings', ['format' => 'csv'], absolute: false));

    $response->assertSuccessful();
    $content = $response->streamedContent();

    expect($content)
        ->toContain('Own Supply Head Booking')
        ->not->toContain('Private Other User Booking');
});

test('procurement report validates date filters and formats currency in Philippine Pesos', function () {
    $supplyHead = User::factory()->withTwoFactor()->create();
    $supplyHead->assignRole('Supply Head');

    // Invalid date returns validation redirect/422 instead of 500
    $this->actingAs($supplyHead)
        ->get(route('inventory.reports.procurement', [
            'format' => 'csv',
            'date_from' => 'not-a-date',
        ], absolute: false))
        ->assertSessionHasErrors('date_from');

    $supplier = Supplier::factory()->create(['name' => 'Acme Office Goods']);
    $product = Product::factory()->consumable()->create(['sku' => 'PO-REP-01', 'name' => 'Bond Paper A4']);
    $po = PurchaseOrder::factory()->create([
        'supplier_id' => $supplier->id,
        'po_number' => 'PO-2026-0099',
        'status' => PurchaseOrderStatus::Sent,
    ]);
    PurchaseOrderLine::factory()->create([
        'purchase_order_id' => $po->id,
        'product_id' => $product->id,
        'qty_ordered' => 10,
        'qty_received' => 0,
        'unit_price' => 245.5,
        'subtotal' => 2455,
    ]);

    $response = $this->actingAs($supplyHead)
        ->get(route('inventory.reports.procurement', ['format' => 'csv'], absolute: false));

    $response->assertSuccessful();
    $content = $response->streamedContent();

    expect($content)
        ->toContain('PO-2026-0099')
        ->toContain('₱245.50')
        ->toContain('₱2,455.00');
});

test('product inventory report treats empty active filter as all products', function () {
    $custodian = User::factory()->create();
    $custodian->assignRole('Property Custodian');

    Product::factory()->consumable()->create(['sku' => 'ACT-001', 'name' => 'Active Item', 'is_active' => true]);
    Product::factory()->consumable()->create(['sku' => 'INACT-001', 'name' => 'Inactive Item', 'is_active' => false]);

    $response = $this->actingAs($custodian)
        ->get('/inventory/reports/products/csv?active=');

    $response->assertSuccessful();
    $content = $response->streamedContent();

    expect($content)
        ->toContain('ACT-001')
        ->toContain('INACT-001');
});

test('branded report PDF and handover receipt render with PRISM identity and no flexbox', function () {
    $admin = User::factory()->withTwoFactor()->create(['name' => 'Maria Santos']);
    $admin->assignRole('Admin');

    $html = view('reports.table', [
        'title' => 'Product Inventory Listing',
        'generatedAt' => now()->toImmutable(),
        'generatedBy' => 'Maria Santos',
        'filters' => ['Status' => 'Active'],
        'columns' => ['sku' => 'SKU', 'unit_price' => 'Unit Price (PHP)'],
        'rows' => [['sku' => 'PEN-001', 'unit_price' => '₱125.00']],
        'emblemDataUri' => null,
    ])->render();

    expect($html)
        ->toContain('Polytechnic University of the Philippines')
        ->toContain('San Juan Campus')
        ->toContain('#6f142f')
        ->toContain('#865913')
        ->toContain('₱125.00');

    $handover = HandoverLog::factory()->create([
        'to_user_id' => $admin->id,
        'verified_at' => now(),
    ]);
    $handover->load(['asset.product', 'fromUser', 'toUser', 'fromPosition.department', 'toPosition.department', 'verifiedBy']);

    $receiptHtml = view('inventory.handover_receipt', [
        'handover' => $handover,
        'emblemDataUri' => null,
    ])->render();

    expect($receiptHtml)
        ->toContain('Polytechnic University of the Philippines')
        ->toContain('#6f142f')
        ->toContain($admin->name)
        ->not->toContain('display: flex');
});

test('all system emails render formal PRISM branded HTML and plain-text cleanly', function () {
    $user = User::factory()->create(['name' => 'Juan Dela Cruz', 'email' => 'juan@pup.edu.ph']);
    $product = Product::factory()->consumable()->create(['sku' => 'PAPER-01', 'name' => 'Bond Paper']);
    $asset = Asset::factory()->create(['tag_code' => 'PUP-SJ-0042']);
    $booking = Booking::factory()->create([
        'asset_id' => $asset->id,
        'requester_id' => $user->id,
        'purpose' => 'Faculty seminar presentation',
    ]);
    $requisition = Requisition::factory()->create(['requester_id' => $user->id, 'notes' => 'Needed for Monday exam']);
    RequisitionLine::factory()->create([
        'requisition_id' => $requisition->id,
        'product_id' => $product->id,
        'qty_requested' => 4,
    ]);
    $lot = StockLot::factory()->create([
        'product_id' => $product->id,
        'reference_no' => 'LOT-2026-01',
        'qty_remaining' => 1,
        'expires_at' => now()->addDays(1)->toDateString(),
    ]);
    $supplier = Supplier::factory()->create(['name' => 'Metro Campus Supply Co.']);
    $po = PurchaseOrder::factory()->create([
        'supplier_id' => $supplier->id,
        'po_number' => 'PO-2026-777',
        'total_amount' => 3500.50,
    ]);
    PurchaseOrderLine::factory()->create([
        'purchase_order_id' => $po->id,
        'product_id' => $product->id,
        'qty_ordered' => 10,
        'unit_price' => 350.05,
        'subtotal' => 3500.50,
    ]);
    $handover = HandoverLog::factory()->create([
        'asset_id' => $asset->id,
        'to_user_id' => $user->id,
    ]);

    $notifications = [
        new QueuedVerifyEmail($user->email, $user),
        new QueuedResetPassword('sample-reset-token', $user->email, $user),
        new HandoverVerificationNotification($handover->id, 'sample-handover-token'),
        new RequisitionSubmittedNotification($requisition),
        new RequisitionStatusChangedNotification($requisition, 'issued'),
        new BookingSubmittedNotification($booking),
        new BookingStatusChangedNotification($booking, 'approved'),
        new LowStockAlertNotification($product, 3),
        new ExpiringStockAlertNotification($lot, 1),
        new ProcurementRecommendationNotification($product, 1, 25),
        new PurchaseOrderSentNotification($po),
        new DailyNotificationDigest(collect()),
    ];

    foreach ($notifications as $notification) {
        $mail = $notification->toMail($user);
        $html = (string) $mail->render();

        expect($html)
            ->toContain('PRISM')
            ->toContain('PUP San Juan Campus')
            ->toContain('#6f142f')
            ->not->toContain('day(s)')
            ->not->toContain('unit(s)')
            ->not->toContain('laptop running PRISM');
    }

    // Specific contract checks
    $poHtml = (string) (new PurchaseOrderSentNotification($po))->toMail($user)->render();
    expect($poHtml)
        ->toContain('₱3,500.50')
        ->toContain('PO-2026-777')
        ->toContain('Bond Paper');

    $bookingMail = (new BookingSubmittedNotification($booking))->toMail($user);
    expect($bookingMail->actionUrl)->toBe(route('inventory.bookings.show', $booking->id));

    $lowStockMail = (new LowStockAlertNotification($product, 3))->toMail($user);
    expect($lowStockMail->actionUrl)->toBe(route('inventory.products.show', $product));
});

test('sent system emails embed the PRISM logo as an inline CID PNG attachment instead of a localhost URL', function () {
    $user = User::factory()->create(['name' => 'Maria Clara', 'email' => 'maria@pup.edu.ph']);
    $product = Product::factory()->consumable()->create(['sku' => 'INK-01', 'name' => 'Printer Ink']);

    /** @var ArrayTransport $transport */
    $transport = app('mailer')->getSymfonyTransport();
    $transport->flush();

    $user->notifyNow(new LowStockAlertNotification($product, 2), ['mail']);

    $sentMessages = $transport->messages();
    expect($sentMessages)->toHaveCount(1);

    /** @var Email $email */
    $email = $sentMessages->first()->getOriginalMessage();
    $htmlBody = (string) $email->getHtmlBody();

    expect($htmlBody)
        ->toContain('src="cid:')
        ->not->toContain('http://localhost/Icons/')
        ->not->toContain('http://localhost/favicon-');

    $attachments = $email->getAttachments();
    expect($attachments)->toHaveCount(1);
    expect($attachments[0]->getPreparedHeaders()->getHeaderBody('Content-Disposition'))->toBe('inline');
    expect($attachments[0]->getMediaType().'/'.$attachments[0]->getMediaSubtype())->toBe('image/png');
});
