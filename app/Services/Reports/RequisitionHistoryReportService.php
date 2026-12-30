<?php

namespace App\Services\Reports;

use App\Models\Requisition;
use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;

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

        $query = Requisition::query()
            ->with([
                'requester:id,name,email',
                'requesterPosition:id,department_id,title',
                'requesterPosition.department:id,name',
                'approver:id,name,email',
                'approverPosition:id,department_id,title',
                'approverPosition.department:id,name',
                'issuer:id,name,email',
                'issuedPosition:id,department_id,title',
                'issuedPosition.department:id,name',
                'lines.product:id,sku,name',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($nested) use ($search): void {
                    $searchId = ltrim($search, '#');
                    if (ctype_digit($searchId)) {
                        $nested->whereKey((int) $searchId);
                    }
                    $nested->orWhereHas('requester', fn ($req) => $req->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%"))
                        ->orWhereHas('lines.product', fn ($prod) => $prod->whereLike('name', "%{$search}%")->orWhereLike('sku', "%{$search}%"));
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($requesterId !== null, fn ($query) => $query->where('requester_id', $requesterId))
            ->when($dateFrom !== null, fn ($query) => $query->where('created_at', '>=', CarbonImmutable::parse($dateFrom)->startOfDay()))
            ->when($dateTo !== null, fn ($query) => $query->where('created_at', '<=', CarbonImmutable::parse($dateTo)->endOfDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $rows = (function () use ($query) {
            /** @var LazyCollection<int, Requisition> $requisitions */
            $requisitions = $query->lazy(100);

            foreach ($requisitions as $requisition) {
                $lines = $requisition->lines;

                if ($lines->isEmpty()) {
                    yield $this->mapRow($requisition, null);

                    continue;
                }

                foreach ($lines as $line) {
                    yield $this->mapRow($requisition, $line);
                }
            }
        })();

        return new TableReport(
            title: 'Requisition History Report',
            filenameBase: 'requisition-history-report',
            filters: $this->normalizeFilters([
                'Search' => $search !== '' ? $search : null,
                'Status' => $status !== '' ? $status : 'All',
                'Date from' => $dateFrom,
                'Date to' => $dateTo,
            ]),
            columns: [
                'requisition_id' => 'Requisition ID',
                'status' => 'Status',
                'requested_at' => 'Requested at',
                'requester' => 'Requester',
                'requester_position' => 'Requester position',
                'approver' => 'Approver',
                'issuer' => 'Issued by',
                'product_sku' => 'Product SKU',
                'product_name' => 'Product name',
                'qty_requested' => 'Qty requested',
                'qty_issued' => 'Qty issued',
                'notes' => 'Notes',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }

    /**
     * @return array<string, scalar|null>
     */
    private function mapRow(Requisition $requisition, ?object $line): array
    {
        return [
            'requisition_id' => $requisition->id,
            'status' => $requisition->status->value,
            'requested_at' => optional($requisition->created_at)?->format('Y-m-d H:i:s T') ?? '',
            'requester' => $requisition->requester->name ?? $requisition->requester->email ?? '',
            'requester_position' => $this->formatPosition(
                $requisition->requesterPosition?->title,
                $requisition->requesterPosition?->department?->name,
            ),
            'approver' => $requisition->approver->name ?? $requisition->approver->email ?? '',
            'issuer' => $requisition->issuer->name ?? $requisition->issuer->email ?? '',
            'product_sku' => $line?->product->sku ?? '',
            'product_name' => $line?->product->name ?? '',
            'qty_requested' => $line->qty_requested ?? '',
            'qty_issued' => $line->qty_issued ?? '',
            'notes' => $requisition->notes ?? '',
        ];
    }
}
