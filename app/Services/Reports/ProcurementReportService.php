<?php

namespace App\Services\Reports;

use App\Enums\PurchaseOrderStatus;
use App\Models\Supplier;
use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProcurementReportService extends AbstractTableReportService
{
    public function build(Request $request): TableReport
    {
        $validated = $this->validateReportFilters($request, ['date_from', 'date_to']);
        $status = $request->string('status')->trim()->toString();
        $supplierId = $request->integer('supplier_id') ?: null;
        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;

        $query = DB::table('purchase_orders')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
            ->leftJoin('purchase_order_lines', 'purchase_order_lines.purchase_order_id', '=', 'purchase_orders.id')
            ->leftJoin('products', 'products.id', '=', 'purchase_order_lines.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->whereNull('purchase_orders.deleted_at')
            ->when($status !== '', fn ($q) => $q->where('purchase_orders.status', $status))
            ->when($supplierId !== null, fn ($q) => $q->where('purchase_orders.supplier_id', $supplierId))
            ->when($dateFrom !== null, fn ($q) => $q->where('purchase_orders.created_at', '>=', CarbonImmutable::parse($dateFrom)->startOfDay()))
            ->when($dateTo !== null, fn ($q) => $q->where('purchase_orders.created_at', '<=', CarbonImmutable::parse($dateTo)->endOfDay()))
            ->orderByDesc('purchase_orders.created_at')
            ->orderByDesc('purchase_orders.id')
            ->orderBy('purchase_order_lines.id')
            ->select([
                'purchase_orders.id as po_id',
                'purchase_orders.po_number',
                'purchase_orders.status',
                'purchase_orders.created_at',
                'purchase_orders.received_at',
                'suppliers.name as supplier_name',
                'categories.name as category_name',
                'products.sku as product_sku',
                'products.name as product_name',
                'purchase_order_lines.qty_ordered',
                'purchase_order_lines.qty_received',
                'purchase_order_lines.unit_price',
                'purchase_order_lines.subtotal',
            ]);

        $tz = (string) config('app.timezone', 'UTC');

        $rows = (function () use ($query, $tz) {
            foreach ($query->cursor() as $record) {
                $statusEnum = PurchaseOrderStatus::tryFrom((string) $record->status);

                yield [
                    'reference_no' => $record->po_number !== null && $record->po_number !== ''
                        ? (string) $record->po_number
                        : (string) $record->po_id,
                    'status' => $statusEnum !== null ? $statusEnum->label() : ucfirst(str_replace('_', ' ', (string) $record->status)),
                    'supplier' => (string) ($record->supplier_name ?? ''),
                    'created_at' => $record->created_at !== null
                        ? CarbonImmutable::parse((string) $record->created_at)->timezone($tz)->format('M d, Y · g:i A')
                        : '',
                    'received_at' => $record->received_at !== null
                        ? CarbonImmutable::parse((string) $record->received_at)->timezone($tz)->format('M d, Y · g:i A')
                        : '',
                    'category' => (string) ($record->category_name ?? ''),
                    'product_sku' => (string) ($record->product_sku ?? ''),
                    'product_name' => (string) ($record->product_name ?? ''),
                    'qty_ordered' => $record->qty_ordered ?? '',
                    'qty_received' => $record->qty_received ?? '',
                    'unit_price' => $record->unit_price !== null ? '₱'.number_format((float) $record->unit_price, 2) : '',
                    'subtotal' => $record->subtotal !== null ? '₱'.number_format((float) $record->subtotal, 2) : '',
                ];
            }
        })();

        $statusFilterEnum = $status !== '' ? PurchaseOrderStatus::tryFrom($status) : null;

        return new TableReport(
            title: 'Purchase Order Report',
            filenameBase: 'purchase-order-report',
            filters: $this->normalizeFilters([
                'Status' => $statusFilterEnum !== null
                    ? $statusFilterEnum->label()
                    : ($status !== '' ? ucfirst(str_replace('_', ' ', $status)) : 'All'),
                'Supplier' => $supplierId !== null ? Supplier::query()->whereKey($supplierId)->value('name') : null,
                'Date From' => $dateFrom,
                'Date To' => $dateTo,
            ]),
            columns: [
                'reference_no' => 'PO Number',
                'status' => 'Status',
                'supplier' => 'Supplier',
                'created_at' => 'Order Date',
                'received_at' => 'Date Received',
                'category' => 'Category',
                'product_sku' => 'Item Code',
                'product_name' => 'Item Name',
                'qty_ordered' => 'Qty Ordered',
                'qty_received' => 'Qty Received',
                'unit_price' => 'Unit Price (PHP)',
                'subtotal' => 'Line Total (PHP)',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }
}
