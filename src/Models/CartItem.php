<?php

namespace Code20\Cart\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $cart_id
 * @property string $product_id
 * @property string $product_name
 * @property float $unit_price
 * @property int $quantity
 * @property array|null $options
 * @property string $currency
 */
class CartItem extends Model
{
    protected $table = 'cart_items';

    protected $fillable = [
        'cart_id',
        'product_id',
        'product_name',
        'unit_price',
        'quantity',
        'options',
        'currency',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'quantity' => 'integer',
        'options' => 'array',
    ];

    public function cart()
    {
        return $this->belongsTo(Cart::class);
    }

    /**
     * Line total: unit price × quantity, rounded to 2 decimals.
     */
    public function getLineTotalAttribute(): float
    {
        return round((float) $this->unit_price * $this->quantity, 2);
    }
}