<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrintJob extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PRINTED = 'printed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_DISCARDED = 'discarded';

    public const STATUSES = [self::STATUS_PENDING, self::STATUS_PRINTED, self::STATUS_FAILED, self::STATUS_DISCARDED];

    protected $fillable = ['shop_id', 'seller_id', 'pos_sale_id', 'type', 'status', 'payload', 'reason', 'attempts', 'printed_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'printed_at' => 'datetime'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function posSale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class);
    }
}
