<?php

namespace App\Services\Reports;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Services\Reports\Support\TableReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class BookingScheduleReportService extends AbstractTableReportService
{
    public function build(Request $request): TableReport
    {
        $validated = $this->validateReportFilters($request, ['date_from', 'date_to']);
        $user = $request->user();
        $canViewAllBookings = $user instanceof User
            && $user->hasAnyRole(['Admin', 'Property Custodian']);

        $search = $request->string('search')->trim()->toString();
        $status = $request->string('status')->trim()->toString();
        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;
        $requesterId = $canViewAllBookings && $request->filled('requester_id')
            ? $request->integer('requester_id')
            : null;

        $useDefaultWindow = $dateFrom === null && $dateTo === null;
        $calendarWindowStart = CarbonImmutable::now()->subDays(30);
        $calendarWindowEnd = CarbonImmutable::now()->addMonths(6);

        $query = Booking::query()
            ->with([
                'asset:id,product_id,position_id,tag_code',
                'asset.product:id,name',
                'requester:id,name,email,position_id',
                'requesterPosition:id,department_id,title',
                'requesterPosition.department:id,name',
                'approver:id,name,email',
            ])
            ->when(! $canViewAllBookings && $user instanceof User, fn ($q) => $q->where('requester_id', $user->id))
            ->when($requesterId !== null, fn ($q) => $q->where('requester_id', $requesterId))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    if (ctype_digit($search)) {
                        $nested->whereKey((int) $search);
                    }

                    $nested->orWhereHas('asset', function ($assetQuery) use ($search): void {
                        $assetQuery->whereLike('tag_code', "%{$search}%")
                            ->orWhereHas('product', fn ($prod) => $prod->whereLike('name', "%{$search}%"));
                    })->orWhereHas('requester', function ($reqQuery) use ($search): void {
                        $reqQuery->whereLike('name', "%{$search}%")
                            ->orWhereLike('email', "%{$search}%");
                    });
                });
            })
            ->when($useDefaultWindow, function ($q) use ($calendarWindowStart, $calendarWindowEnd): void {
                $q->where('end_at', '>=', $calendarWindowStart)
                    ->where('start_at', '<=', $calendarWindowEnd);
            })
            ->when($dateFrom !== null, fn ($q) => $q->where('start_at', '>=', CarbonImmutable::parse($dateFrom)->startOfDay()))
            ->when($dateTo !== null, fn ($q) => $q->where('start_at', '<=', CarbonImmutable::parse($dateTo)->endOfDay()))
            ->orderBy('start_at');

        $tz = (string) config('app.timezone', 'UTC');

        $rows = (function () use ($query, $tz) {
            foreach ($query->lazy(200) as $booking) {
                $statusLabel = match ($booking->status) {
                    BookingStatus::Requested => 'Waiting for Approval',
                    BookingStatus::Approved => 'Approved',
                    BookingStatus::Rejected => 'Declined',
                    BookingStatus::Cancelled => 'Cancelled',
                };

                yield [
                    'asset_tag' => $booking->asset->tag_code ?? '',
                    'asset_name' => $booking->asset?->product->name ?? '',
                    'status' => $statusLabel,
                    'start_at' => optional($booking->start_at)?->timezone($tz)->format('M d, Y · g:i A') ?? '',
                    'end_at' => optional($booking->end_at)?->timezone($tz)->format('M d, Y · g:i A') ?? '',
                    'requester' => $booking->requester->name ?? $booking->requester->email ?? '',
                    'requester_position' => $this->formatPosition(
                        $booking->requesterPosition?->title,
                        $booking->requesterPosition?->department?->name,
                    ),
                    'approver' => $booking->approver->name ?? $booking->approver->email ?? '',
                    'purpose' => $booking->purpose ?? '',
                ];
            }
        })();

        return new TableReport(
            title: 'Equipment Booking Schedule Report',
            filenameBase: 'equipment-booking-schedule-report',
            filters: $this->normalizeFilters([
                'Schedule Period' => $useDefaultWindow
                    ? sprintf('%s to %s', $calendarWindowStart->format('M d, Y'), $calendarWindowEnd->format('M d, Y'))
                    : null,
                'Date From' => $dateFrom,
                'Date To' => $dateTo,
                'Status' => $status !== '' ? ucfirst(str_replace('_', ' ', $status)) : null,
                'Search' => $search !== '' ? $search : null,
                'Scope' => ! $canViewAllBookings ? 'My bookings only' : null,
            ]),
            columns: [
                'asset_tag' => 'Asset Tag',
                'asset_name' => 'Equipment Name',
                'status' => 'Status',
                'start_at' => 'Start Date & Time',
                'end_at' => 'End Date & Time',
                'requester' => 'Requested By',
                'requester_position' => 'Office / Role',
                'approver' => 'Approved By',
                'purpose' => 'Purpose',
            ],
            rows: $rows,
            generatedBy: $this->generatedBy($request),
            generatedAt: CarbonImmutable::now(),
        );
    }
}
