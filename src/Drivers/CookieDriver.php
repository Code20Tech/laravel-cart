<?php

namespace Code20\Cart\Drivers;

use Illuminate\Contracts\Cookie\Factory as CookieFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Cookie-based cart driver.
 *
 * The entire cart is stored as a JSON payload in an encrypted cookie.
 * Suitable for guests and SPAs where session storage is unavailable.
 * Note: Cookie size is limited (~4KB), so keep carts small.
 */
class CookieDriver implements DriverInterface
{
    private const COOKIE_NAME = 'code20_cookie_cart_data';

    private const ID_COOKIE = 'code20_cookie_cart_data_id';

    private ?array $cart = null;

    private ?string $identifier = null;

    /**
     * Create a cookie-backed cart driver.
     *
     * @param  Request  $request  The current HTTP request.
     * @param  CookieFactory  $cookie  The cookie factory used to queue cart cookies.
     * @param  array<string, mixed>  $cookieConfig  Cookie lifetime and attribute configuration.
     * @param  string  $currency  The currency code used for newly added items.
     */
    public function __construct(
        private readonly Request $request,
        private readonly CookieFactory $cookie,
        private readonly array $cookieConfig,
        private readonly string $currency = 'ZAR',
    ) {}

    /**
     * Retrieve the cart identifier, generating and persisting one when missing.
     */
    public function getIdentifier(): ?string
    {
        if ($this->identifier !== null) {
            return $this->identifier;
        }

        $this->identifier = $this->request->cookie(self::ID_COOKIE);

        if ($this->identifier === null) {
            $this->identifier = Str::uuid()->toString();
            $this->queueIdCookie($this->identifier);
        }

        return $this->identifier;
    }

    /**
     * Set the in-memory cart identifier and queue it as a cookie when provided.
     *
     * @param  string|null  $identifier  The identifier to store, or null to clear the in-memory value.
     */
    public function setIdentifier(?string $identifier): void
    {
        $this->identifier = $identifier;

        if ($identifier !== null) {
            $this->queueIdCookie($identifier);
        }
    }

    /**
     * Queue a cookie containing the cart identifier.
     *
     * @param  string  $id  The cart identifier to store.
     */
    private function queueIdCookie(string $id): void
    {
        $this->cookie->queue(
            $this->cookie->make(
                self::ID_COOKIE,
                $id,
                $this->cookieConfig['lifetime'] ?? 43200,
                $this->cookieConfig['path'] ?? '/',
                $this->cookieConfig['domain'] ?? null,
                $this->cookieConfig['secure'] ?? false,
                $this->cookieConfig['http_only'] ?? true,
                $this->cookieConfig['same_site'] ?? 'lax',
            )
        );
    }

    /**
     * Load the cart from the incoming cookie or the driver's in-memory cache.
     *
     * @return array<string, array<string, mixed>>
     */
    private function loadCart(): array
    {
        if ($this->cart !== null) {
            return $this->cart;
        }

        $raw = $this->request->cookie(self::COOKIE_NAME);

        if ($raw === null) {
            $this->cart = [];

            return $this->cart;
        }

        $decoded = json_decode($raw, true);
        $this->cart = is_array($decoded) ? $decoded : [];

        return $this->cart;
    }

    /**
     * Persist the cart to the in-memory cache and queue it as a JSON cookie.
     *
     * @param  array<string, array<string, mixed>>  $cart
     */
    private function saveCart(array $cart): void
    {
        $this->cart = $cart;

        $this->cookie->queue(
            $this->cookie->make(
                self::COOKIE_NAME,
                json_encode($cart),
                $this->cookieConfig['lifetime'] ?? 43200,
                $this->cookieConfig['path'] ?? '/',
                $this->cookieConfig['domain'] ?? null,
                $this->cookieConfig['secure'] ?? false,
                $this->cookieConfig['http_only'] ?? true,
                $this->cookieConfig['same_site'] ?? 'lax',
            )
        );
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
        $cart = $this->loadCart();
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

        $this->saveCart($cart);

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
        $cart = $this->loadCart();

        if (! isset($cart[$itemId])) {
            return null;
        }

        if ($quantity <= 0) {
            unset($cart[$itemId]);
            $this->saveCart($cart);

            return null;
        }

        $cart[$itemId]['quantity'] = $quantity;
        $cart[$itemId]['updated_at'] = now()->toIso8601String();
        $this->saveCart($cart);

        return $cart[$itemId];
    }

    /**
     * Remove an item from the cart.
     *
     * @param  string  $itemId  The generated item ID.
     */
    public function remove(string $itemId): bool
    {
        $cart = $this->loadCart();

        if (! isset($cart[$itemId])) {
            return false;
        }

        unset($cart[$itemId]);
        $this->saveCart($cart);

        return true;
    }

    /**
     * Retrieve all cart items as a numerically indexed array.
     *
     * @return array<int, array<string, mixed>>
     */
    public function items(): array
    {
        return array_values($this->loadCart());
    }

    /**
     * Find a cart item by its generated item ID.
     *
     * @param  string  $itemId  The generated item ID.
     * @return array<string, mixed>|null
     */
    public function find(string $itemId): ?array
    {
        return $this->loadCart()[$itemId] ?? null;
    }

    /**
     * Remove all items from the cart cookie.
     */
    public function clear(): void
    {
        $this->saveCart([]);
    }

    /**
     * Calculate the cart subtotal rounded to two decimal places.
     */
    public function subtotal(): float
    {
        $total = 0.0;

        foreach ($this->loadCart() as $item) {
            $total += round($item['unit_price'] * $item['quantity'], 2);
        }

        return round($total, 2);
    }

    /**
     * Count the total quantity across all cart lines.
     */
    public function count(): int
    {
        return array_sum(array_column($this->loadCart(), 'quantity'));
    }

    /**
     * Count the number of distinct cart lines.
     */
    public function lineCount(): int
    {
        return count($this->loadCart());
    }

    /**
     * Generate a deterministic key from a product ID and sorted options.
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
