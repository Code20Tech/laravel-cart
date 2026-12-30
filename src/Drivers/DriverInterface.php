<?php

namespace Code20\Cart\Drivers;

interface DriverInterface
{
    /**
     * Get the current cart identifier (session ID, cookie ID, or user ID).
     */
    public function getIdentifier(): ?string;

    /**
     * Set the identifier (used for API or explicit user assignment).
     */
    public function setIdentifier(?string $identifier): void;

    /**
     * Add an item to the cart.
     *
     * @param string $productId
     * @param string $productName
     * @param float  $unitPrice
     * @param int    $quantity
     * @param array  $options
     * @return array  The cart item as an array.
     */
    public function add(
        string $productId,
        string $productName,
        float $unitPrice,
        int $quantity = 1,
        array $options = []
    ): array;

    /**
     * Update an item's quantity.
     */
    public function update(string $itemId, int $quantity): ?array;

    /**
     * Remove an item.
     */
    public function remove(string $itemId): bool;

    /**
     * Get all items.
     */
    public function items(): array;

    /**
     * Get a single item.
     */
    public function find(string $itemId): ?array;

    /**
     * Clear the cart.
     */
    public function clear(): void;

    /**
     * Get the subtotal.
     */
    public function subtotal(): float;

    /**
     * Get the total item count (sum of quantities).
     */
    public function count(): int;

    /**
     * Get the unique line count.
     */
    public function lineCount(): int;
}