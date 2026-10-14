<?php

namespace App\Models;

use Database\Factories\InventoryDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $number
 * @property string $type
 * @property string $status
 * @property int|null $user_id
 * @property int|null $supplier_id
 * @property string|null $destination
 * @property Carbon $document_date
 * @property string|null $notes
 * @property Carbon|null $posted_at
 * @property Carbon|null $cancelled_at
 */
class InventoryDocument extends Model
{
    /** @use HasFactory<InventoryDocumentFactory> */
    use HasFactory;

    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_ISSUE = 'issue';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = ['number', 'type', 'status', 'user_id', 'supplier_id', 'destination', 'document_date', 'notes'];

    protected $casts = ['document_date' => 'date', 'posted_at' => 'datetime', 'cancelled_at' => 'datetime'];

    /**
     * Nomor dokumen berikutnya untuk tipe tertentu, mis. RCP-20261004-001.
     */
    public static function nextNumber(string $type): string
    {
        $prefix = ($type === self::TYPE_RECEIPT ? 'RCP' : 'ISS').'-'.now()->format('Ymd').'-';

        $last = static::query()
            ->where('number', 'like', $prefix.'%')
            ->orderByDesc('number')
            ->value('number');

        $sequence = $last === null ? 1 : ((int) substr($last, -3)) + 1;

        return $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<InventoryDocumentItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InventoryDocumentItem::class);
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
