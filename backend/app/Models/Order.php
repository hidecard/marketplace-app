<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = ['order_number', 'buyer_id', 'seller_id', 'shop_id', 'subtotal', 'delivery_fee', 'discount', 'total', 'payment_method', 'status', 'delivery_address', 'idempotency_key', 'coupon_id', 'cod_rejection_count', 'cancel_count', 'cancelled_at', 'delivered_at', 'completed_at'];

    protected function casts(): array
    {
        return ['subtotal' => 'decimal:2', 'delivery_fee' => 'decimal:2', 'discount' => 'decimal:2', 'total' => 'decimal:2', 'delivery_address' => 'array', 'cancelled_at' => 'datetime', 'delivered_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(OrderDispute::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}
