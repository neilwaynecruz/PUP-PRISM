<?php

use App\Enums\LocationType;
use App\Enums\NotificationEventType;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementReasonCode;

test('enum labels use plain language without changing stored values', function () {
    expect(NotificationEventType::RequisitionSubmitted->label())->toBe('Request submitted')
        ->and(NotificationEventType::RequisitionSubmitted->value)->toBe('requisition_submitted')
        ->and(NotificationEventType::ProcurementRecommendation->label())->toBe('Restocking suggestion')
        ->and(PurchaseOrderStatus::Partial->label())->toBe('Partially received')
        ->and(PurchaseOrderStatus::Partial->value)->toBe('partial')
        ->and(StockMovementReasonCode::VarianceReview->label())->toBe('Difference review')
        ->and(LocationType::ConferenceRoom->label())->toBe('Conference room');
});
