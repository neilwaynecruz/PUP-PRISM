<?php

namespace App\Models;

use App\Enums\ProductType;
use Carbon\CarbonImmutable;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property CarbonImmutable|null $deleted_at
 * @property string|null $deletion_reason
 */
#[Fillable([
    'sku',
    'name',
    'category_id',
    'origin_id',
    'supplier_id',
    'unit_of_measurement_id',
    'variant',
    'brand',
    'model',
    'color',
    'size',
    'specifications',
    'type',
    'reorder_threshold',
    'lead_time_days',
    'unit_price',
    'is_active',
    'is_bookable',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
            'reorder_threshold' => 'integer',
            'lead_time_days' => 'integer',
            'unit_price' => 'float',
            'is_active' => 'boolean',
            'is_bookable' => 'boolean',
            'specifications' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Origin, $this>
     */
    public function origin(): BelongsTo
    {
        return $this->belongsTo(Origin::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<UnitOfMeasurement, $this>
     */
    public function unitOfMeasurement(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasurement::class);
    }

    /**
     * @return HasOne<ProductStock, $this>
     */
    public function stock(): HasOne
    {
        return $this->hasOne(ProductStock::class);
    }

    /**
     * @return HasOne<ForecastProfile, $this>
     */
    public function forecastProfile(): HasOne
    {
        return $this->hasOne(ForecastProfile::class);
    }

    /**
     * @return HasMany<StockLot, $this>
     */
    public function lots(): HasMany
    {
        return $this->hasMany(StockLot::class);
    }

    /**
     * @return HasMany<ForecastSnapshot, $this>
     */
    public function forecastSnapshots(): HasMany
    {
        return $this->hasMany(ForecastSnapshot::class);
    }

    /**
     * @return HasOne<ForecastSnapshot, $this>
     */
    public function latestForecastSnapshot(): HasOne
    {
        return $this->hasOne(ForecastSnapshot::class)->ofMany([
            'forecast_date' => 'max',
            'generated_at' => 'max',
        ]);
    }

    /**
     * @return HasMany<Asset, $this>
     */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /**
     * @return HasMany<PurchaseOrderLine, $this>
     */
    public function purchaseOrderLines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function editVersion(): string
    {
        return hash('sha256', json_encode(array_intersect_key($this->getAttributes(), array_flip($this->getFillable())), JSON_THROW_ON_ERROR));
    }
}
