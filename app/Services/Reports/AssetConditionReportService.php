<?php

namespace App\Services\Reports;

use App\Enums\AssetConditionStatus;
use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class AssetConditionReportService extends AbstractTableReportService
{
    public function build(Request $request): TableReport
    {
        $query = Asset::query()
            ->whereIn('status', [AssetStatus::Unserviceable, AssetStatus::Condemned])
            ->with([
                'product:id,name,sku',
                'currentLocation:id,code,name,building,room',
                'position:id,department_id,title,code',
                'position.department:id,name',
            ])
            ->orderBy('status')
            ->orderBy('tag_code');

        $tz = (string) config('app.timezone', 'UTC');

        $rows = (function () use ($query, $tz) {
            foreach ($query->lazy(200) as $asset) {
                $conditionLabel = match ($asset->condition_status) {
                    AssetConditionStatus::Serviceable => 'Good Condition',
                    AssetConditionStatus::Unserviceable => 'Unusable (Needs Repair)',
                    AssetConditionStatus::Damaged => 'Damaged',
                };

                yield [
                    'tag_code' => $asset->tag_code,
                    'serial_number' => $asset->serial_number ?? '',
                    'product_sku' => $asset->product->sku ?? '',
                    'product_name' => $asset->product->name ?? '',
                    'status' => $asset->status->label(),
                    'condition' => $conditionLabel,
                    'location' => $asset->currentLocation ? "{$asset->currentLocation->code} - {$asset->currentLocation->name}" : '',
                    'accountable_position' => $this->formatPosition(
                        $asset->position?->title,
                        $asset->position?->department?->name,
                    ),
                    'updated_at' => optional($asset->updated_at)?->timezone($tz)->format('M d, Y · g:i A') ?? '',
                ];
            }
        })();

        return new TableReport(
            title: 'Damaged and For-Disposal Assets Report',
            filenameBase: 'damaged-and-for-disposal-assets-report',
            filters: $this->normalizeFilters([
                'Included Statuses' => 'Unusable (Needs Repair), For Disposal',
            ]),
            columns: [
                'tag_code' => 'Asset Tag',
                'serial_number' => 'Serial Number',
                'product_sku' => 'Item Code',
                'product_name' => 'Equipment Name',
                'status' => 'Status',
                'condition' => 'Condition',
                'location' => 'Room / Location',
                'accountable_position' => 'Assigned Office',
                'updated_at' => 'Last Updated',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }
}
