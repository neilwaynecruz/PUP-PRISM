<?php

namespace App\Enums;

enum AssetStatus: string
{
    case Available = 'Available';
    case CheckedOut = 'Checked_Out';
    case Unserviceable = 'Unserviceable';
    case Condemned = 'Condemned';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::CheckedOut => 'In use',
            self::Unserviceable => 'Unusable',
            self::Condemned => 'For disposal',
        };
    }
}
