<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderDispute extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_SELLER_RESPONDED = 'seller_responded';

    public const STATUS_RESOLVED_REFUND = 'resolved_refund';

    public const STATUS_RESOLVED_EXCHANGE = 'resolved_exchange';

    public const STATUS_RESOLVED_REJECT = 'resolved_reject';

    public const REASONS = [
        'damaged', 'wrong_item', 'not_as_described', 'missing_items', 'other',
    ];

    protected $fillable = [
        'order_id', 'buyer_id', 'seller_id', 'reason', 'description',
        'status', 'seller_response', 'seller_responded_at',
        'resolution_note', 'resolved_by', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'seller_responded_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_OPEN, self::STATUS_SELLER_RESPONDED], true);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
