<?php

namespace Code20\Cart\Services;

use Code20\Cart\Drivers\DriverInterface;
use Code20\Cart\Exceptions\CartException;

/**
 * High-level cart operations.
 *
 * This is the primary service consumed by the facade and controllers.
 * It delegates storage to the configured driver.
 */
class CartService
{
    public function __construct(
        private readonly DriverInterface $driver,
    ) {}

    /**
     * Add a product to the cart.
     *
     * The product name and unit price are snapshotted at this moment.
     * Subsequent price changes on the product model do NOT affect
     * existing cart items.
     */
    public function add(
        string $productId,
        string $productName,
        float $unitPrice,
        int $quantity = 1,
        array $options = []
    ): array {
        if ($quantity < 1) {
            throw new CartException('Quantity must be at least 1.');
        }

        if ($unitPrice < 0) {
            throw new CartException('Unit price cannot be negative.');
        }

        return $this->driver->add(
            productId: $productId,
            productName: $productName,
            unitPrice: $unitPrice,
            quantity: $quantity,
            options: $options,
        );
    }

    /**
     * Update an item's quantity.
     */
    public function update(string $itemId, int $quantity): ?array
    {
        return $this->driver->update($itemId, $quantity);
    }

    /**
     * Remove an item from the cart.
     */
    public function remove(string $itemId): bool
    {
        return $this->driver->remove($itemId);
    }

    /**
     * Get all cart items.
     */
    public function items(): array
    {
        return $this->driver->items();
    }

    /**
     * Get a single item.
     */
    public function find(string $itemId): ?array
    {
        return $this->driver->find($itemId);
    }

    /**
     * Clear the cart.
     */
    public function clear(): void
    {
        $this->driver->clear();
    }

    /**
     * Get the cart subtotal.
     */
    public function subtotal(): float
    {
        return $this->driver->subtotal();
    }

    /**
     * Get total item count (sum of quantities).
     */
    public function count(): int
    {
        return $this->driver->count();
    }

    /**
     * Get unique line count.
     */
    public function lineCount(): int
    {
        return $this->driver->lineCount();
    }

    /**
     * Get a summary array suitable for API responses.
     */
    public function summary(): array
    {
        return [
            'items' => $this->items(),
            'subtotal' => $this->subtotal(),
            'item_count' => $this->count(),
            'line_count' => $this->lineCount(),
            'currency' => config('cart.currency', 'ZAR'),
        ];
    }

    /**
     * Set the cart identifier explicitly (useful for API and stateless requests).
     */
    public function setIdentifier(?string $identifier): void
    {
        $this->driver->setIdentifier($identifier);
    }

    /**
     * Get the current cart identifier.
     */
    public function getIdentifier(): ?string
    {
        return $this->driver->getIdentifier();
    }
}