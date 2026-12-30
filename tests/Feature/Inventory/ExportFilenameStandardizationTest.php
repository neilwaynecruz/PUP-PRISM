<?php

use App\Jobs\GeneratePdfReportJob;
use App\Models\Asset;
use App\Models\HandoverLog;
use App\Models\Position;
use App\Models\Product;
use App\Models\User;
use App\Services\Reports\PdfTableExporter;
use App\Services\Reports\ProductInventoryReportService;
use App\Services\Reports\Support\TableReport;
use App\Support\ExportFilename;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    (new RoleSeeder)->run();
});

test('export filename helper produces readable standardized cross-platform-safe names', function () {
    $timestamp = CarbonImmutable::parse('2026-12-31 14:05:00');

    $reportPdf = ExportFilename::make(
        documentName: 'Stock Expiration & FEFO Report',
        extension: 'pdf',
        timestamp: $timestamp,
    );

    expect($reportPdf)->toBe('PUP-PRISM_Stock-Expiration-FEFO-Report_2026-12-31_1405.pdf')
        ->and(preg_match('/^[a-zA-Z0-9._-]+\.pdf$/', $reportPdf))->toBe(1);

    $receipt = ExportFilename::make(
        documentName: 'Handover Receipt',
        extension: 'pdf',
        timestamp: $timestamp,
        contextSegments: ['No-42', 'AST-2026-0001'],
        includeTime: false,
    );

    expect($receipt)->toBe('PUP-PRISM_Handover-Receipt_No-42_AST-2026-0001_2026-12-31.pdf');
});

test('reports, audit log, handover receipt, and qr label exports use standardized PUP-PRISM filenames', function () {
    $admin = User::factory()->assignedPosition(Position::factory()->create())->create();
    $admin->assignRole('Admin');

    $product = Product::factory()->asset()->create(['sku' => 'SKU-FN-01', 'name' => 'Laser Printer']);
    $asset = Asset::factory()->assignedToPosition($admin->position)->create([
        'product_id' => $product->id,
        'tag_code' => 'AST-FN-001',
    ]);

    $handover = HandoverLog::factory()->direct()->manualRecipient('Prof. Maria Clara')->create([
        'asset_id' => $asset->id,
        'from_user_id' => $admin->id,
        'from_position_id' => $admin->position_id,
        'initiated_by' => $admin->id,
        'verified_by' => $admin->id,
        'verified_at' => CarbonImmutable::parse('2026-12-31 09:30:00'),
    ]);

    // 1. Report CSV & PDF
    $csvResponse = $this->actingAs($admin)
        ->get(route('inventory.reports.products', ['format' => 'csv'], absolute: false))
        ->assertOk();

    expect((string) $csvResponse->headers->get('content-disposition'))->toMatch('/PUP-PRISM_Product-Inventory-Listing_\d{4}-\d{2}-\d{2}_\d{4}\.csv/')
        ->and((string) $csvResponse->headers->get('cache-control'))->toContain('no-store')->toContain('private')
        ->and((string) $csvResponse->headers->get('x-content-type-options'))->toBe('nosniff');

    $pdfResponse = $this->actingAs($admin)
        ->get(route('inventory.reports.products', ['format' => 'pdf'], absolute: false))
        ->assertOk();

    expect((string) $pdfResponse->headers->get('content-disposition'))->toMatch('/PUP-PRISM_Product-Inventory-Listing_\d{4}-\d{2}-\d{2}_\d{4}\.pdf/')
        ->and((string) $pdfResponse->headers->get('cache-control'))->toContain('no-store')->toContain('private')
        ->and((string) $pdfResponse->headers->get('x-content-type-options'))->toBe('nosniff');

    // 2. Activity Audit Log CSV
    $auditResponse = $this->actingAs($admin)
        ->get(route('inventory.audit-logs.export', absolute: false))
        ->assertOk();

    expect((string) $auditResponse->headers->get('content-disposition'))->toMatch('/PUP-PRISM_Activity-Audit-Log_\d{4}-\d{2}-\d{2}_\d{4}\.csv/')
        ->and((string) $auditResponse->headers->get('cache-control'))->toContain('no-store')->toContain('private')
        ->and((string) $auditResponse->headers->get('x-content-type-options'))->toBe('nosniff');

    // 3. Handover Receipt PDF (includes receipt number, asset tag, and verified date)
    $receiptResponse = $this->actingAs($admin)
        ->get(route('inventory.handover.receipt', $handover, absolute: false))
        ->assertOk();

    expect((string) $receiptResponse->headers->get('content-disposition'))->toContain("PUP-PRISM_Handover-Receipt_No-{$handover->id}_AST-FN-001_2026-12-31.pdf")
        ->and((string) $receiptResponse->headers->get('cache-control'))->toContain('no-store')->toContain('private')
        ->and((string) $receiptResponse->headers->get('x-content-type-options'))->toBe('nosniff');

    // 4. Product QR Labels PDF
    $labelResponse = $this->actingAs($admin)
        ->post(route('inventory.products.labels.pdf', absolute: false), [
            'product_ids' => [$product->id],
            'copies' => 1,
            'grid_preset' => 'standard_24',
            'paper_size' => 'a4',
            'show_sku' => true,
            'show_name' => true,
        ])
        ->assertOk();

    expect((string) $labelResponse->headers->get('content-disposition'))->toMatch('/PUP-PRISM_Product-QR-Labels_24-Per-Page_A4_\d{4}-\d{2}-\d{2}_\d{4}\.pdf/')
        ->and((string) $labelResponse->headers->get('cache-control'))->toContain('no-store')->toContain('private')
        ->and((string) $labelResponse->headers->get('x-content-type-options'))->toBe('nosniff');
});

test('product inventory report uses a single query and preserves filters and asset counts', function () {
    $admin = User::factory()->assignedPosition(Position::factory()->create())->create();
    $admin->assignRole('Admin');

    $activeAssetProduct = Product::factory()->asset()->create([
        'sku' => 'SKU-FLAT-01',
        'name' => 'Flat Query Projector',
        'is_active' => true,
    ]);
    Asset::factory()->count(3)->assignedToPosition($admin->position)->create([
        'product_id' => $activeAssetProduct->id,
    ]);

    Product::factory()->consumable()->create([
        'sku' => 'SKU-FLAT-02',
        'name' => 'Inactive Paper',
        'is_active' => false,
    ]);

    DB::enableQueryLog();
    DB::flushQueryLog();

    $request = Request::create('/inventory/reports/products/csv', 'GET', [
        'search' => 'Flat Query',
        'active' => '1',
    ]);
    $request->setUserResolver(fn () => $admin);

    $report = app(ProductInventoryReportService::class)->build($request);
    $rows = $report->rowsForPdf();

    expect(DB::getQueryLog())->toHaveCount(1)
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]['sku'])->toBe('SKU-FLAT-01')
        ->and($rows[0]['assets_count'])->toBe(3)
        ->and($rows[0]['status'])->toBe('Active');
});

test('pdf table exporter renders empty and multi-page reports cleanly', function () {
    $exporter = app(PdfTableExporter::class);

    $emptyReport = new TableReport(
        title: 'Empty Verification Report',
        filenameBase: 'empty-verification-report',
        filters: ['Status' => 'All'],
        columns: ['sku' => 'SKU', 'name' => 'Item Name', 'qty' => 'Qty'],
        rows: [],
        generatedBy: 'Admin Tester',
        generatedAt: CarbonImmutable::parse('2026-12-31 10:00:00'),
    );

    $emptyPdf = $exporter->render($emptyReport);
    expect($emptyPdf)->toStartWith('%PDF-');

    $manyRows = [];

    for ($i = 1; $i <= 65; $i++) {
        $manyRows[] = [
            'sku' => sprintf('SKU-%04d', $i),
            'name' => "Campus Equipment Item #{$i} — Room 302",
            'price' => '₱'.number_format($i * 1250.5, 2),
        ];
    }

    $multiPageReport = new TableReport(
        title: 'Multi-Page Verification Report',
        filenameBase: 'multi-page-verification-report',
        filters: ['Scope' => 'All items'],
        columns: ['sku' => 'SKU', 'name' => 'Item Name', 'price' => 'Unit Price (PHP)'],
        rows: $manyRows,
        generatedBy: 'Admin Tester',
        generatedAt: CarbonImmutable::parse('2026-12-31 10:00:00'),
    );

    $multiPagePdf = $exporter->render($multiPageReport);
    expect($multiPagePdf)->toStartWith('%PDF-');
});

test('synchronous pdf cap handles large reports cleanly and queued pdf jobs generate valid standardized files', function () {
    expect(config('reports.max_pdf_rows'))->toBe(5000);

    Storage::fake('local');
    Notification::fake();

    $admin = User::factory()->assignedPosition(Position::factory()->create())->create();
    $admin->assignRole('Admin');

    Product::factory()->consumable()->create(['sku' => 'SKU-JOB-01', 'name' => 'Queued Report Item']);

    $job = new GeneratePdfReportJob(
        reportKey: 'products',
        queryParams: [],
        userId: $admin->id,
    );
    $job->handle(app(PdfTableExporter::class));

    $files = Storage::disk('local')->files("reports/generated/{$admin->id}");

    expect($files)->toHaveCount(1)
        ->and($files[0])->toMatch('/PUP-PRISM_Product-Inventory-Listing_\d{4}-\d{2}-\d{2}_\d{4}\.pdf$/')
        ->and(Storage::disk('local')->get($files[0]))->toStartWith('%PDF-');
});
