<?php

namespace App\Services\Reports;

use App\Models\StockLot;
use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class ExpirationReportService extends AbstractTableReportService
{
    public function build(Request $request): TableReport
    {
        $today = CarbonImmutable::now()->startOfDay();
        $days = $request->filled('days') ? max(1, min(365, $request->integer('days'))) : null;
        $status = $request->string('status')->trim()->toString();

        $query = StockLot::query()
            ->where('qty_remaining', '>', 0)
            ->whereNotNull('expires_at')
            ->with(['product:id,sku,name']);

        if ($days !== null) {
            $query->where('expires_at', '<=', $today->addDays($days)->toDateString());
        }

        if ($status !== '') {
            match (strtolower($status)) {
                'expired' => $query->where('expires_at', '<', $today->toDateString()),
                'critical' => $query->where('expires_at', '>=', $today->toDateString())
                    ->where('expires_at', '<=', $today->addDays(15)->toDateString()),
                'warning' => $query->where('expires_at', '>', $today->addDays(15)->toDateString())
                    ->where('expires_at', '<=', $today->addDays(30)->toDateString()),
                'healthy' => $query->where('expires_at', '>', $today->addDays(30)->toDateString()),
                default => null,
            };
        }

        $query->orderBy('expires_at')->orderBy('received_at');

        $rows = (function () use ($query, $today) {
            foreach ($query->lazy(200) as $lot) {
                $expiresAt = CarbonImmutable::parse((string) $lot->expires_at)->startOfDay();
                $diffDays = (int) $today->diffInDays($expiresAt, false);

                $statusLabel = match (true) {
                    $diffDays < 0 => 'Expired',
                    $diffDays <= 15 => 'Expiring Soon (15 days or less)',
                    $diffDays <= 30 => 'Expiring Within 30 Days',
                    default => 'Good Condition (30+ days)',
                };

                $absDays = abs($diffDays);
                $timeRemaining = match (true) {
                    $diffDays < 0 => sprintf('Expired %d %s ago', $absDays, $absDays === 1 ? 'day' : 'days'),
                    $diffDays === 0 => 'Expires today',
                    $diffDays === 1 => '1 day left',
                    default => "{$diffDays} days left",
                };

                yield [
                    'reference_no' => $lot->reference_no ?? "BATCH-{$lot->id}",
                    'sku' => $lot->product->sku ?? '',
                    'product_name' => $lot->product->name ?? '',
                    'qty_remaining' => $lot->qty_remaining,
                    'received_at' => CarbonImmutable::parse((string) $lot->received_at)->format('M d, Y'),
                    'expires_at' => $expiresAt->format('M d, Y'),
                    'days_until_expiry' => $timeRemaining,
                    'expiry_status' => $statusLabel,
                ];
            }
        })();

        $statusFilterLabel = match (strtolower($status)) {
            'expired' => 'Expired',
            'critical' => 'Expiring Soon (15 days or less)',
            'warning' => 'Expiring Within 30 Days',
            'healthy' => 'Good Condition (30+ days)',
            '' => 'All',
            default => ucfirst($status),
        };

        return new TableReport(
            title: 'Expiring Supplies Report',
            filenameBase: 'expiring-supplies-report',
            filters: $this->normalizeFilters([
                'Time Range' => $days !== null ? "Next {$days} days" : 'All batches with expiration dates',
                'Status' => $statusFilterLabel,
                'Included Items' => 'Active supply batches with remaining stock and expiration dates',
            ]),
            columns: [
                'reference_no' => 'Batch / Reference No.',
                'sku' => 'Item Code',
                'product_name' => 'Item Name',
                'qty_remaining' => 'Remaining Qty',
                'received_at' => 'Date Received',
                'expires_at' => 'Expiration Date',
                'days_until_expiry' => 'Time Remaining',
                'expiry_status' => 'Status',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }
}
