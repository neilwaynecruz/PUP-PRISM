<?php

namespace App\Enums;

enum RequisitionStatus: string
{
    case Draft = 'Draft';
    case Submitted = 'Submitted';
    case Approved = 'Approved';
    case PartiallyIssued = 'PartiallyIssued';
    case Backordered = 'Backordered';
    case Issued = 'Issued';
    case Closed = 'Closed';
    case Rejected = 'Rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Submitted',
            self::Approved => 'Approved',
            self::PartiallyIssued => 'Partially released',
            self::Backordered => 'Waiting for stock',
            self::Issued => 'Released',
            self::Closed => 'Closed',
            self::Rejected => 'Rejected',
        };
    }
}
