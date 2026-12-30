<?php

namespace Code20\Cart\Drivers;

use Code20\Cart\Models\Cart;
use Code20\Cart\Models\CartItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Database-backed cart driver.
 *
 * Persists carts to the database. Supports:
 * - Authenticated users (user_id)
 * - Guests (session_id or cookie_id)
 * - Cart recovery after session expiry via remember-me
 * - Price snapshot reporting
 */
class DatabaseDriver implements DriverInterface
{
    private ?string $identifier = null;

    private ?string $identifierType = null;

    private ?Cart $cart = null;

    /**
     * Create a database-backed cart driver.
     *
     * @param  string  $currency  The currency code used for newly created carts and items.
     * @param  array<string, mixed>  $config  Additional cart driver configuration.
     */
    public function __construct(
        private readonly string $currency = 'ZAR',
        private readonly array $config = [],
    ) {}

    /**
     * Resolve the current cart identifier and its identifier type.
     *
     * Authenticated users take priority, followed by the active session,
     * with a generated cookie identifier used as the fallback.
     */
    public function getIdentifier(): ?string
    {
        if ($this->identifier !== null) {
            return $this->identifier;
        }

        // Priority: authenticated user > explicit identifier > session > cookie
        if (Auth::check()) {
            $this->identifierType = 'user';
            $this->identifier = (string) Auth::id();

            return $this->identifier;
        }

        $sessionId = session()->getId();
        if ($sessionId) {
            $this->identifierType = 'session';
            $this->identifier = $sessionId;

            return $this->identifier;
        }

        // Fallback: generate a cookie-based identifier
        $this->identifierType = 'cookie';
        $this->identifier = Str::uuid()->toString();

        return $this->identifier;
    }

    /**
     * Set an explicit cart identifier and reset the resolved cart cache.
     *
     * @param  string|null  $identifier  The identifier to use, or null to clear it.
     */
    public function setIdentifier(?string $identifier): void
    {
        $this->identifier = $identifier;
        $this->identifierType = $identifier !== null ? 'session' : null;
        $this->cart = null;
    }

    /**
     * Resolve or create the cart for the current identifier.
     */
    private function resolveCart(): Cart
    {
        if ($this->cart !== null) {
            return $this->cart;
        }

        $identifier = $this->getIdentifier();
        $type = $this->identifierType;

        $query = Cart::where('status', 'active');

        match ($type) {
            'user' => $query->where('user_id', $identifier),
            'session' => $query->where('session_id', $identifier),
            'cookie' => $query->where('cookie_id', $identifier),
            default => $query->where('session_id', $identifier),
        };

        $cart = $query->first();

        if ($cart === null) {
            $cart = Cart::create([
                'user_id' => $type === 'user' ? $identifier : null,
                'session_id' => $type === 'session' ? $identifier : null,
                'cookie_id' => $type === 'cookie' ? $identifier : null,
                'status' => 'active',
                'currency' => $this->currency,
            ]);
        }

        $this->cart = $cart;

        return $cart;
    }

    /**
     * Add a product to the cart or increase an identical existing item line.
     *
     * @param  string  $productId  The product identifier.
     * @param  string  $productName  The display name for the product.
     * @param  float  $unitPrice  The price of one unit.
     * @param  int  $quantity  The number of units to add.
     * @param  array<string, mixed>  $options  Product options used to identify the line.
     * @return array<string, mixed>
     */
    public function add(
        string $productId,
        string $productName,
        float $unitPrice,
        int $quantity = 1,
        array $options = []
    ): array {
        $cart = $this->resolveCart();
        $optionsJson = json_encode($options);

        // Check if an identical line exists (same product + options)
        $existing = $cart->items()
            ->where('product_id', $productId)
            ->where('options', $optionsJson)
            ->first();

        if ($existing) {
            $existing->increment('quantity', $quantity);
            $item = $existing->fresh();
        } else {
            $item = $cart->items()->create([
                'product_id' => $productId,
                'product_name' => $productName,
                'unit_price' => $unitPrice,
                'quantity' => $quantity,
                'options' => $options,
                'currency' => $this->currency,
            ]);
        }

        return $this->toArray($item);
    }

    /**
     * Update an item's quantity, deleting the item when the quantity is not positive.
     *
     * @param  string  $itemId  The database item ID.
     * @param  int  $quantity  The replacement quantity.
     * @return array<string, mixed>|null
     */
    public function update(string $itemId, int $quantity): ?array
    {
        $cart = $this->resolveCart();

        $item = $cart->items()->find($itemId);

        if ($item === null) {
            return null;
        }

        if ($quantity <= 0) {
            $item->delete();

            return null;
        }

        $item->update(['quantity' => $quantity]);

        return $this->toArray($item->fresh());
    }

    /**
     * Remove an item belonging to the resolved cart.
     *
     * @param  string  $itemId  The database item ID.
     */
    public function remove(string $itemId): bool
    {
        $cart = $this->resolveCart();

        $item = $cart->items()->find($itemId);

        if ($item === null) {
            return false;
        }

        $item->delete();

        return true;
    }

    /**
     * Retrieve the cart items ordered by their creation time.
     *
     * @return array<int, array<string, mixed>>
     */
    public function items(): array
    {
        $cart = $this->resolveCart();

        return $cart->items()
            ->orderBy('created_at')
            ->get()
            ->map(fn (CartItem $item) => $this->toArray($item))
            ->toArray();
    }

    /**
     * Find an item belonging to the resolved cart.
     *
     * @param  string  $itemId  The database item ID.
     * @return array<string, mixed>|null
     */
    public function find(string $itemId): ?array
    {
        $cart = $this->resolveCart();

        $item = $cart->items()->find($itemId);

        return $item ? $this->toArray($item) : null;
    }

    /**
     * Remove all items from the resolved cart.
     */
    public function clear(): void
    {
        $cart = $this->resolveCart();
        $cart->items()->delete();
    }

    /**
     * Calculate the sum of all line totals in the resolved cart.
     */
    public function subtotal(): float
    {
        $cart = $this->resolveCart();

        return $cart->items->sum(fn (CartItem $item) => $item->line_total);
    }

    /**
     * Count the total quantity across all cart items.
     */
    public function count(): int
    {
        $cart = $this->resolveCart();

        return (int) $cart->items->sum('quantity');
    }

    /**
     * Count the number of distinct cart lines.
     */
    public function lineCount(): int
    {
        $cart = $this->resolveCart();

        return $cart->items->count();
    }

    /**
     * Merge a guest cart into the authenticated user's cart.
     * Called automatically on login when remember_me is enabled.
     *
     * @param  string  $guestIdentifier  The guest session or cookie identifier.
     * @param  string  $guestType  The guest identifier column name.
     */
    public function mergeGuestCart(string $guestIdentifier, string $guestType): void
    {
        if (! Auth::check()) {
            return;
        }

        $guestCart = Cart::where('status', 'active')
            ->where($guestType, $guestIdentifier)
            ->first();

        if ($guestCart === null) {
            return;
        }

        $userCart = Cart::where('status', 'active')
            ->where('user_id', Auth::id())
            ->first();

        if ($userCart === null) {
            // Simply reassign the guest cart to the user
            $guestCart->update([
                'user_id' => Auth::id(),
                'session_id' => null,
                'cookie_id' => null,
            ]);

            return;
        }

        // Merge items into the user's cart
        foreach ($guestCart->items as $guestItem) {
            $existing = $userCart->items()
                ->where('product_id', $guestItem->product_id)
                ->where('options', json_encode($guestItem->options))
                ->first();

            if ($existing) {
                $existing->increment('quantity', $guestItem->quantity);
            } else {
                $userCart->items()->create([
                    'product_id' => $guestItem->product_id,
                    'product_name' => $guestItem->product_name,
                    'unit_price' => $guestItem->unit_price,
                    'quantity' => $guestItem->quantity,
                    'options' => $guestItem->options,
                    'currency' => $guestItem->currency,
                ]);
            }
        }

        $guestCart->update(['status' => 'converted']);
        $guestCart->delete();
    }

    /**
     * Convert a cart item model into the cart driver's array representation.
     *
     * @param  CartItem  $item  The cart item to convert.
     * @return array<string, mixed>
     */
    private function toArray(CartItem $item): array
    {
        return [
            'id' => (string) $item->id,
            'product_id' => $item->product_id,
            'product_name' => $item->product_name,
            'unit_price' => (float) $item->unit_price,
            'quantity' => $item->quantity,
            'options' => $item->options ?? [],
            'currency' => $item->currency,
            'line_total' => $item->line_total,
            'added_at' => $item->created_at?->toIso8601String(),
            'updated_at' => $item->updated_at?->toIso8601String(),
        ];
    }
}
