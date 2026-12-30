<?php

namespace App\Enums;

enum NotificationEventType: string
{
    case RequisitionSubmitted = 'requisition_submitted';
    case RequisitionStatusChanged = 'requisition_status_changed';
    case BookingSubmitted = 'booking_submitted';
    case BookingStatusChanged = 'booking_status_changed';
    case LowStock = 'low_stock';
    case ExpiringStock = 'expiring_stock';
    case ProcurementRecommendation = 'procurement_recommendation';
    case HandoverVerification = 'handover_verification';

    public function label(): string
    {
        return match ($this) {
            self::RequisitionSubmitted => 'Request submitted',
            self::RequisitionStatusChanged => 'Request status changed',
            self::BookingSubmitted => 'Booking submitted',
            self::BookingStatusChanged => 'Booking status changed',
            self::LowStock => 'Low stock',
            self::ExpiringStock => 'Expiring stock',
            self::ProcurementRecommendation => 'Restocking suggestion',
            self::HandoverVerification => 'Handover verification',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::RequisitionSubmitted => 'When someone submits a new request for review.',
            self::RequisitionStatusChanged => 'When your request is approved, rejected, or updated.',
            self::BookingSubmitted => 'When someone submits a new booking.',
            self::BookingStatusChanged => 'When your booking is approved, rejected, or updated.',
            self::LowStock => 'When supplies reach or fall below their reorder level.',
            self::ExpiringStock => 'When stock batches are close to their expiry date.',
            self::ProcurementRecommendation => 'When a forecast shows that stock may run out soon.',
            self::HandoverVerification => 'When an asset handover needs your verification.',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $type): string => $type->value,
            self::cases(),
        );
    }

    /**
     * @return array<int, array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'description' => $type->description(),
            ],
            self::cases(),
        );
    }
}
