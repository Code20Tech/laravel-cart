<?php

namespace Code20\Cart\Drivers;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/**
 * Stores cart items and cart identity in the Laravel session.
 */
class SessionDriver implements DriverInterface
{
    private const SESSION_KEY = 'code20_session_cart';

    private const ID_KEY = 'code20_session_cart_id';

    /**
     * Create a session-backed cart driver.
     *
     * @param  Session  $session  The Laravel session store.
     * @param  string  $currency  The currency code used for newly added items.
     */
    public function __construct(
        private readonly Session $session,
        private readonly string $currency = 'ZAR',
    ) {}

    /**
     * Retrieve the cart identifier stored in the session.
     */
    public function getIdentifier(): ?string
    {
        return $this->session->get(self::ID_KEY);
    }

    /**
     * Store or clear the cart identifier in the session.
     *
     * @param  string|null  $identifier  The identifier to store, or null to clear it.
     */
    public function setIdentifier(?string $identifier): void
    {
        if ($identifier === null) {
            $this->session->forget(self::ID_KEY);

            return;
        }

        $this->session->put(self::ID_KEY, $identifier);
    }

    /**
     * Ensure the cart has an identifier, generating and storing one when missing.
     */
    private function ensureIdentifier(): string
    {
        $id = $this->getIdentifier();

        if ($id === null) {
            $id = Str::uuid()->toString();
            $this->setIdentifier($id);
        }

        return $id;
    }

    /**
     * Retrieve the cart items and ensure an identifier exists.
     *
     * @return array<string, array<string, mixed>>
     */
    private function cart(): array
    {
        $this->ensureIdentifier();

        return $this->session->get(self::SESSION_KEY, []);
    }

    /**
     * Persist the cart items in the session.
     *
     * @param  array<string, array<string, mixed>>  $cart
     */
    private function save(array $cart): void
    {
        $this->session->put(self::SESSION_KEY, $cart);
    }

    /**
     * Add a product to the cart or increase the quantity of an existing line.
     *
     * @param  string  $productId  The product identifier.
     * @param  string  $productName  The display name for the product.
     * @param  float  $unitPrice  The price of one unit.
     * @param  int  $quantity  The number of units to add.
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function add(
        string $productId,
        string $productName,
        float $unitPrice,
        int $quantity = 1,
        array $options = []
    ): array {
        $cart = $this->cart();
        $key = $this->itemKey($productId, $options);

        if (isset($cart[$key])) {
            $cart[$key]['quantity'] += $quantity;
            $cart[$key]['updated_at'] = now()->toIso8601String();
        } else {
            $cart[$key] = [
                'id' => $key,
                'product_id' => $productId,
                'product_name' => $productName,
                'unit_price' => $unitPrice,
                'quantity' => $quantity,
                'options' => $options,
                'currency' => $this->currency,
                'added_at' => now()->toIso8601String(),
                'updated_at' => now()->toIso8601String(),
            ];
        }

        $this->save($cart);

        return $cart[$key];
    }

    /**
     * Update an item's quantity, removing the item when the quantity is not positive.
     *
     * @param  string  $itemId  The generated item ID.
     * @param  int  $quantity  The replacement quantity.
     * @return array<string, mixed>|null
     */
    public function update(string $itemId, int $quantity): ?array
    {
        $cart = $this->cart();

        if (! isset($cart[$itemId])) {
            return null;
        }

        if ($quantity <= 0) {
            unset($cart[$itemId]);
            $this->save($cart);

            return null;
        }

        $cart[$itemId]['quantity'] = $quantity;
        $cart[$itemId]['updated_at'] = now()->toIso8601String();
        $this->save($cart);

        return $cart[$itemId];
    }

    /**
     * Remove an item from the cart.
     *
     * @param  string  $itemId  The generated item ID.
     */
    public function remove(string $itemId): bool
    {
        $cart = $this->cart();

        if (! isset($cart[$itemId])) {
            return false;
        }

        unset($cart[$itemId]);
        $this->save($cart);

        return true;
    }

    /**
     * Retrieve all cart items as a numerically indexed array.
     *
     * @return array<int, array<string, mixed>>
     */
    public function items(): array
    {
        return array_values($this->cart());
    }

    /**
     * Find a cart item by its generated item ID.
     *
     * @param  string  $itemId  The generated item ID.
     * @return array<string, mixed>|null
     */
    public function find(string $itemId): ?array
    {
        return $this->cart()[$itemId] ?? null;
    }

    /**
     * Remove all items from the cart session.
     */
    public function clear(): void
    {
        $this->session->forget(self::SESSION_KEY);
    }

    /**
     * Calculate the cart subtotal rounded to two decimal places.
     */
    public function subtotal(): float
    {
        $total = 0.0;

        foreach ($this->cart() as $item) {
            $total += round($item['unit_price'] * $item['quantity'], 2);
        }

        return round($total, 2);
    }

    /**
     * Count the total quantity across all cart lines.
     */
    public function count(): int
    {
        return array_sum(array_column($this->cart(), 'quantity'));
    }

    /**
     * Count the number of distinct cart lines.
     */
    public function lineCount(): int
    {
        return count($this->cart());
    }

    /**
     * Generate a deterministic key from product ID + options.
     * Two items with the same product ID but different options are separate lines.
     *
     * @param  string  $productId  The product identifier.
     * @param  array<string, mixed>  $options  The product options.
     */
    private function itemKey(string $productId, array $options): string
    {
        ksort($options);

        return md5($productId.'|'.json_encode($options));
    }
}
