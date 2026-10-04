<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $barcode
 * @property string $name
 * @property string $unit
 * @property int|null $location_id
 * @property int $stock
 * @property int $min_stock
 * @property Carbon|null $archived_at
 */
class Product extends Model
{
    protected $fillable = [
        'barcode', 'name', 'unit', 'location_id', 'stock', 'min_stock',
    ];

    protected $casts = [
        'stock' => 'integer',
        'min_stock' => 'integer',
        'archived_at' => 'datetime',
    ];

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function isLowStock(): bool
    {
        return $this->min_stock > 0 && $this->stock <= $this->min_stock;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
