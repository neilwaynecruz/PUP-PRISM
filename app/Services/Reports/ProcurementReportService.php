<?php

namespace App\Services\Reports;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;

class ProcurementReportService extends AbstractTableReportService
{
    public function build(Request $request): TableReport
    {
        $validated = $this->validateReportFilters($request, ['date_from', 'date_to']);
        $status = $request->string('status')->trim()->toString();
        $supplierId = $request->integer('supplier_id') ?: null;
        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;

        $query = PurchaseOrder::query()
            ->with(['supplier:id,name', 'lines.product:id,sku,name,category_id', 'lines.product.category:id,name'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->when($dateFrom !== null, fn ($query) => $query->where('created_at', '>=', CarbonImmutable::parse($dateFrom)->startOfDay()))
            ->when($dateTo !== null, fn ($query) => $query->where('created_at', '<=', CarbonImmutable::parse($dateTo)->endOfDay()))
            ->orderByDesc('created_at');

        $rows = (function () use ($query) {
            /** @var LazyCollection<int, PurchaseOrder> $purchaseOrders */
            $purchaseOrders = $query->lazy(100);

            foreach ($purchaseOrders as $purchaseOrder) {
                $lines = $purchaseOrder->lines;

                if ($lines->isEmpty()) {
                    yield $this->mapRow($purchaseOrder, null);

                    continue;
                }

                foreach ($lines as $line) {
                    yield $this->mapRow($purchaseOrder, $line);
                }
            }
        })();

        return new TableReport(
            title: 'Procurement Report',
            filenameBase: 'procurement-report',
            filters: $this->normalizeFilters([
                'Status' => $status !== '' ? ucfirst(str_replace('_', ' ', $status)) : 'All',
                'Supplier' => $supplierId !== null ? Supplier::query()->whereKey($supplierId)->value('name') : null,
                'Date from' => $dateFrom,
                'Date to' => $dateTo,
            ]),
            columns: [
                'reference_no' => 'PO Number',
                'status' => 'Status',
                'supplier' => 'Supplier',
                'created_at' => 'Order Date',
                'received_at' => 'Date Received',
                'category' => 'Category',
                'product_sku' => 'Item Code (SKU)',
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

    /**
     * @return array<string, scalar|null>
     */
    private function mapRow(PurchaseOrder $purchaseOrder, ?object $line): array
    {
        return [
            'reference_no' => $purchaseOrder->po_number ?? (string) $purchaseOrder->id,
            'status' => $purchaseOrder->status->label(),
            'supplier' => $purchaseOrder->supplier->name ?? '',
            'created_at' => optional($purchaseOrder->created_at)?->format('Y-m-d H:i:s T') ?? '',
            'received_at' => $purchaseOrder->received_at !== null
                ? CarbonImmutable::parse((string) $purchaseOrder->received_at)->format('Y-m-d H:i:s T')
                : '',
            'category' => $line?->product?->category->name ?? '',
            'product_sku' => $line?->product->sku ?? '',
            'product_name' => $line?->product->name ?? '',
            'qty_ordered' => $line->qty_ordered ?? '',
            'qty_received' => $line->qty_received ?? '',
            'unit_price' => isset($line->unit_price) ? '₱'.number_format((float) $line->unit_price, 2) : '',
            'subtotal' => isset($line->subtotal) ? '₱'.number_format((float) $line->subtotal, 2) : '',
        ];
    }
}
