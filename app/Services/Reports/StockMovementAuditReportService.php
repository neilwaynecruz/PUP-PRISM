<?php

namespace App\Services\Reports;

use App\Enums\AssetStatus;
use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockMovementAuditReportService extends AbstractTableReportService
{
    public function build(Request $request): TableReport
    {
        $validated = $this->validateReportFilters($request, ['date_from', 'date_to', 'performed_by']);

        $type = $request->string('type')->trim()->toString();
        $search = $request->string('search')->trim()->toString();
        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;
        $performedBy = $validated['performed_by'] ?? null;

        $query = DB::table('stock_movements')
            ->leftJoin('products', 'products.id', '=', 'stock_movements.product_id')
            ->leftJoin('stock_lots', 'stock_lots.id', '=', 'stock_movements.stock_lot_id')
            ->leftJoin('assets', 'assets.id', '=', 'stock_movements.asset_id')
            ->leftJoin('users', 'users.id', '=', 'stock_movements.performed_by')
            ->leftJoin('positions', 'positions.id', '=', 'stock_movements.accountable_position_id')
            ->leftJoin('departments', 'departments.id', '=', 'positions.department_id')
            ->when($type !== '', fn ($builder) => $builder->where('stock_movements.movement_type', $type))
            ->when($dateFrom !== null, fn ($builder) => $builder->where('stock_movements.performed_at', '>=', CarbonImmutable::parse($dateFrom)->startOfDay()))
            ->when($dateTo !== null, fn ($builder) => $builder->where('stock_movements.performed_at', '<=', CarbonImmutable::parse($dateTo)->endOfDay()))
            ->when($performedBy !== null, fn ($builder) => $builder->where('stock_movements.performed_by', $performedBy))
            ->when($search !== '', function ($builder) use ($search): void {
                $builder->where(function ($nested) use ($search): void {
                    $nested->whereLike('products.sku', "%{$search}%")
                        ->orWhereLike('products.name', "%{$search}%")
                        ->orWhereLike('assets.tag_code', "%{$search}%")
                        ->orWhereLike('stock_lots.reference_no', "%{$search}%")
                        ->orWhereLike('users.name', "%{$search}%")
                        ->orWhereLike('stock_movements.notes', "%{$search}%");
                });
            })
            ->orderByDesc('stock_movements.performed_at')
            ->orderByDesc('stock_movements.id')
            ->select([
                'stock_movements.performed_at',
                'stock_movements.movement_type',
                'stock_movements.qty_delta',
                'stock_movements.ip_address',
                'stock_movements.notes',
                'products.sku as product_sku',
                'products.name as product_name',
                'assets.tag_code as asset_tag',
                'assets.status as asset_status',
                'stock_lots.reference_no',
                'users.name as performer_name',
                'users.email as performer_email',
                'positions.title as position_title',
                'departments.name as department_name',
            ]);

        $tz = (string) config('app.timezone', 'UTC');

        $rows = (function () use ($query, $tz) {
            foreach ($query->cursor() as $record) {
                $sku = (string) ($record->product_sku ?? '');
                $productName = (string) ($record->product_name ?? '');
                $qtyDelta = $record->qty_delta;
                $formattedDelta = $qtyDelta !== null
                    ? (((int) $qtyDelta > 0 ? '+' : '').(int) $qtyDelta)
                    : '';

                $rawAssetStatus = $record->asset_status !== null ? (string) $record->asset_status : '';
                $assetStatusEnum = $rawAssetStatus !== '' ? AssetStatus::tryFrom($rawAssetStatus) : null;

                yield [
                    'performed_at' => $record->performed_at !== null
                        ? CarbonImmutable::parse((string) $record->performed_at)->timezone($tz)->format('M d, Y · g:i A')
                        : '',
                    'movement_type' => $this->friendlyActivityLabel((string) $record->movement_type),
                    'product' => trim(sprintf(
                        '%s %s',
                        $sku,
                        $productName !== '' ? "({$productName})" : '',
                    )),
                    'qty_delta' => $formattedDelta,
                    'asset_tag' => (string) ($record->asset_tag ?? ''),
                    'asset_status' => $assetStatusEnum !== null ? $assetStatusEnum->label() : $rawAssetStatus,
                    'reference_no' => (string) ($record->reference_no ?? ''),
                    'performed_by' => (string) ($record->performer_name ?? $record->performer_email ?? ''),
                    'accountable_position' => $this->formatPosition(
                        $record->position_title !== null ? (string) $record->position_title : null,
                        $record->department_name !== null ? (string) $record->department_name : null,
                    ),
                    'ip_address' => (string) ($record->ip_address ?? ''),
                    'notes' => (string) ($record->notes ?? ''),
                ];
            }
        })();

        return new TableReport(
            title: 'Stock History Report',
            filenameBase: 'stock-history-report',
            filters: $this->normalizeFilters([
                'Activity' => $type !== '' ? $this->friendlyActivityLabel($type) : null,
                'Search' => $search,
                'Date From' => $dateFrom,
                'Date To' => $dateTo,
                'Recorded By (User ID)' => $performedBy !== null ? (string) $performedBy : null,
            ]),
            columns: [
                'performed_at' => 'Date & Time',
                'movement_type' => 'Activity',
                'product' => 'Item',
                'qty_delta' => 'Quantity Change',
                'asset_tag' => 'Asset Tag',
                'asset_status' => 'Asset Status',
                'reference_no' => 'Reference No.',
                'performed_by' => 'Recorded By',
                'accountable_position' => 'Assigned Office',
                'ip_address' => 'Device Address',
                'notes' => 'Notes',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }

    private function friendlyActivityLabel(string $movementType): string
    {
        return match ($movementType) {
            'receive' => 'Stock Received',
            'issue' => 'Stock Released',
            'transfer' => 'Handed Over',
            'return' => 'Returned to Office',
            'condemn' => 'Marked for Disposal',
            'adjustment' => 'Stock Adjustment',
            'cycle_count' => 'Physical Count',
            default => ucfirst(str_replace('_', ' ', $movementType)),
        };
    }
}
