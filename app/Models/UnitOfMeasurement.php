<?php

namespace App\Models;

use Database\Factories\UnitOfMeasurementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

#[Fillable(['code', 'name', 'abbreviation', 'is_active'])]
class UnitOfMeasurement extends Model
{
    /** @use HasFactory<UnitOfMeasurementFactory> */
    use HasFactory;

    public const OPTIONS_CACHE_KEY = 'inventory.units_of_measurement.options';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::OPTIONS_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::OPTIONS_CACHE_KEY));
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
