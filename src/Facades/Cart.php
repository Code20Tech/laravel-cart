<?php

namespace Code20\Cart\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Code20\Cart\Services\CartService cart()
 * @method static \Code20\Cart\Services\ReportService reports()
 * @method static array add(string $productId, string $productName, float $unitPrice, int $quantity = 1, array $options = [])
 * @method static array|null update(string $itemId, int $quantity)
 * @method static bool remove(string $itemId)
 * @method static array items()
 * @method static array|null find(string $itemId)
 * @method static void clear()
 * @method static float subtotal()
 * @method static int count()
 * @method static int lineCount()
 * @method static array summary()
 * @method static void setIdentifier(?string $identifier)
 * @method static string|null getIdentifier()
 *
 * @see \Code20\Cart\CartManager
 */
class Cart extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'cart';
    }
}