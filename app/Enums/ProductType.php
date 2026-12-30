<?php

namespace App\Enums;

enum ProductType: string
{
    case Consumable = 'consumable';
    case Asset = 'asset';

    public function label(): string
    {
        return match ($this) {
            self::Consumable => 'Supply',
            self::Asset => 'Asset',
        };
    }
}
