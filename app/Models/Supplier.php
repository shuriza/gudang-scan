<?php

namespace App\Models;

use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $phone
 * @property string|null $notes
 * @property Carbon|null $archived_at
 */
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    protected $fillable = ['name', 'phone', 'notes'];

    protected $casts = ['archived_at' => 'datetime'];

    /** @return HasMany<InventoryDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(InventoryDocument::class);
    }
}
