<?php

namespace Code20\Cart\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string|null $session_id
 * @property string|null $cookie_id
 * @property string $status
 * @property string $currency
 */
class Cart extends Model
{
    protected $table = 'carts';

    protected $fillable = [
        'user_id',
        'session_id',
        'cookie_id',
        'status',
        'currency',
    ];

    public function items()
    {
        return $this->hasMany(CartItem::class);
    }

    public function user()
    {
        return $this->belongsTo(config('auth.providers.users.model'));
    }

    /**
     * Subtotal: sum of all line totals.
     */
    public function getSubtotalAttribute(): float
    {
        return round($this->items->sum(fn (CartItem $item) => $item->line_total), 2);
    }

    /**
     * Total item count (sum of quantities).
     */
    public function getItemCountAttribute(): int
    {
        return $this->items->sum('quantity');
    }

    /**
     * Unique line count.
     */
    public function getLineCountAttribute(): int
    {
        return $this->items->count();
    }
}