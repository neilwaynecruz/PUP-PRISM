<?php

namespace App\Services\Reports;

use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RequisitionHistoryReportService extends AbstractTableReportService
{
    public function build(Request $request): TableReport
    {
        $validated = $this->validateReportFilters($request, ['date_from', 'date_to']);

        $search = $request->string('search')->trim()->toString();
        $status = $request->string('status')->trim()->toString();
        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;
        $requesterId = $request->filled('requester_id') ? $request->integer('requester_id') : null;

        $query = DB::table('requisitions')
            ->leftJoin('users as requester', 'requester.id', '=', 'requisitions.requester_id')
            ->leftJoin('positions as req_pos', 'req_pos.id', '=', 'requisitions.requester_position_id')
            ->leftJoin('departments as req_dept', 'req_dept.id', '=', 'req_pos.department_id')
            ->leftJoin('users as approver', 'approver.id', '=', 'requisitions.approver_id')
            ->leftJoin('users as issuer', 'issuer.id', '=', 'requisitions.issued_by')
            ->leftJoin('requisition_lines', 'requisition_lines.requisition_id', '=', 'requisitions.id')
            ->leftJoin('products', 'products.id', '=', 'requisition_lines.product_id')
            ->whereNull('requisitions.deleted_at')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $searchId = ltrim($search, '#');

                    if (ctype_digit($searchId)) {
                        $nested->where('requisitions.id', (int) $searchId);
                    }

                    $nested->orWhereLike('requester.name', "%{$search}%")
                        ->orWhereLike('requester.email', "%{$search}%")
                        ->orWhereLike('products.name', "%{$search}%")
                        ->orWhereLike('products.sku', "%{$search}%");
                });
            })
            ->when($status !== '', fn ($q) => $q->where('requisitions.status', $status))
            ->when($requesterId !== null, fn ($q) => $q->where('requisitions.requester_id', $requesterId))
            ->when($dateFrom !== null, fn ($q) => $q->where('requisitions.created_at', '>=', CarbonImmutable::parse($dateFrom)->startOfDay()))
            ->when($dateTo !== null, fn ($q) => $q->where('requisitions.created_at', '<=', CarbonImmutable::parse($dateTo)->endOfDay()))
            ->orderByDesc('requisitions.created_at')
            ->orderByDesc('requisitions.id')
            ->orderBy('requisition_lines.id')
            ->select([
                'requisitions.id as requisition_id',
                'requisitions.status',
                'requisitions.created_at',
                'requisitions.notes',
                'requester.name as requester_name',
                'requester.email as requester_email',
                'req_pos.title as requester_position_title',
                'req_dept.name as requester_department_name',
                'approver.name as approver_name',
                'approver.email as approver_email',
                'issuer.name as issuer_name',
                'issuer.email as issuer_email',
                'products.sku as product_sku',
                'products.name as product_name',
                'requisition_lines.qty_requested',
                'requisition_lines.qty_issued',
            ]);

        $tz = (string) config('app.timezone', 'UTC');

        $rows = (function () use ($query, $tz) {
            foreach ($query->cursor() as $record) {
                yield [
                    'requisition_id' => '#'.$record->requisition_id,
                    'status' => $this->friendlyStatusLabel((string) $record->status),
                    'requested_at' => $record->created_at !== null
                        ? CarbonImmutable::parse((string) $record->created_at)->timezone($tz)->format('M d, Y · g:i A')
                        : '',
                    'requester' => (string) ($record->requester_name ?? $record->requester_email ?? ''),
                    'requester_position' => $this->formatPosition(
                        $record->requester_position_title !== null ? (string) $record->requester_position_title : null,
                        $record->requester_department_name !== null ? (string) $record->requester_department_name : null,
                    ),
                    'approver' => (string) ($record->approver_name ?? $record->approver_email ?? ''),
                    'issuer' => (string) ($record->issuer_name ?? $record->issuer_email ?? ''),
                    'product_sku' => (string) ($record->product_sku ?? ''),
                    'product_name' => (string) ($record->product_name ?? ''),
                    'qty_requested' => $record->qty_requested ?? '',
                    'qty_issued' => $record->qty_issued ?? '',
                    'notes' => (string) ($record->notes ?? ''),
                ];
            }
        })();

        return new TableReport(
            title: 'Supply Request History Report',
            filenameBase: 'supply-request-history-report',
            filters: $this->normalizeFilters([
                'Search' => $search !== '' ? $search : null,
                'Status' => $status !== '' ? $this->friendlyStatusLabel($status) : 'All',
                'Date From' => $dateFrom,
                'Date To' => $dateTo,
            ]),
            columns: [
                'requisition_id' => 'Request No.',
                'status' => 'Status',
                'requested_at' => 'Date Requested',
                'requester' => 'Requested By',
                'requester_position' => 'Office / Role',
                'approver' => 'Approved By',
                'issuer' => 'Released By',
                'product_sku' => 'Item Code',
                'product_name' => 'Item Name',
                'qty_requested' => 'Qty Requested',
                'qty_issued' => 'Qty Released',
                'notes' => 'Notes',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }

    private function friendlyStatusLabel(string $status): string
    {
        return match (strtolower($status)) {
            'draft' => 'Draft',
            'submitted' => 'Waiting for Approval',
            'approved' => 'Approved',
            'partially_issued' => 'Partially Released',
            'issued' => 'Released',
            'backordered' => 'Waiting for Stock',
            'rejected' => 'Declined',
            'cancelled' => 'Cancelled',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }
}
