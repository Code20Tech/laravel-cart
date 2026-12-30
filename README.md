# Cart

A payment-agnostic shopping cart for Laravel with session, cookie, and database drivers.

- Supports session, cookie, and database storage drivers
- Works for guests and authenticated users
- Works for web and API (stateless identifier support)
- Line items snapshot product name and unit price at add-time
- Remember-me: authenticated users' carts persist across session expiry
- Reports on items bought, price changes, abandonment, and revenue
- No payments, invoices, or orders — pure cart operations only

## Requirements

- PHP ^8.2
- Laravel ^11.0 | ^12.0 | ^13.0

## Installation

```bash
composer require Code20/payfast-cart
```

The package is auto-discovered via Laravel's package discovery.

### Publish Configuration and Migrations

```bash
php artisan vendor:publish --tag=cart-config
php artisan vendor:publish --tag=cart-migrations
php artisan migrate
```

## Configuration

Add to `.env`:

```env
CART_DRIVER=session
CART_CURRENCY=ZAR
CART_REMEMBER_ME=true
```

### Configuration Reference

| Key | Environment Variable | Default | Description |
|---|---|---|---|
| `driver` | `CART_DRIVER` | `session` | `session`, `cookie`, or `database` |
| `currency` | `CART_CURRENCY` | `ZAR` | Default currency for cart items |
| `remember_me` | `CART_REMEMBER_ME` | `true` | Restore authenticated user carts from DB on session expiry |
| `snapshot_prices` | — | `true` | Snapshot product name and price at add-time |
| `cookie.name` | `CART_COOKIE_NAME` | `payfast_cart` | Cookie name for cart data |
| `cookie.lifetime` | `CART_COOKIE_LIFETIME` | `43200` | Cookie lifetime in minutes (30 days) |
| `cookie.secure` | `CART_COOKIE_SECURE` | `false` | HTTPS-only cookie |
| `database.connection` | `CART_DB_CONNECTION` | `null` | Database connection for cart tables |

## Cart Drivers

### Session Driver (Default)

Stores the cart in Laravel's session. Best for traditional web apps. Cleared when the session expires.

- No database tables required
- Fast, zero external dependencies
- Tied to the browser session

### Cookie Driver

Stores the entire cart as JSON in an encrypted cookie. Suitable for guests and SPAs.

- Works without sessions
- Encrypted by Laravel's cookie middleware
- Limited to ~4KB per cookie — keep carts small

### Database Driver

Persists carts to the database. Best for authenticated users and cross-device recovery.

- Survives session expiry via `user_id`
- Supports remember-me cart recovery
- Supports merging guest carts on login
- Enables reporting on abandoned/converted carts

## Usage

### Basic Operations

```php
use Code20\Cart\Facades\Cart;

// Add a product (name + price snapshotted at this moment)
Cart::add(
    productId: 'SKU-001',
    productName: 'Blue T-Shirt',
    unitPrice: 149.99,
    quantity: 2,
    options: ['size' => 'L', 'color' => 'blue'],
);

// Add another product
Cart::add('SKU-002', 'Red Cap', 89.50, 1);

// Get cart summary
$summary = Cart::summary();
// [
//   'items' => [...],
//   'subtotal' => 389.48,
//   'item_count' => 3,
//   'line_count' => 2,
//   'currency' => 'ZAR',
// ]

// Update quantity
Cart::update($itemId, 5);

// Remove item
Cart::remove($itemId);

// Clear cart
Cart::clear();
```

### Line Items

Each item in `Cart::items()` returns an array with:

| Field | Type | Description |
|---|---|---|
| `id` | string | Deterministic item ID (hash of product + options) |
| `product_id` | string | Your product identifier |
| `product_name` | string | Snapshot at add-time |
| `unit_price` | float | Snapshot at add-time |
| `quantity` | int | Current quantity |
| `options` | array | Product options (size, color, etc.) |
| `currency` | string | Item currency |
| `line_total` | float | `unit_price × quantity` |

### Totals

```php
Cart::subtotal();   // float, sum of line totals
Cart::count();      // int, sum of quantities
Cart::lineCount();  // int, unique line count
```

### API Usage (Stateless)

For API requests, set the cart identifier explicitly to maintain cart state across requests:

```php
use Code20\Cart\Facades\Cart;

public function addToCart(Request $request)
{
    $cartToken = $request->header('X-Cart-Token') ?? $request->user()?->id;

    if ($cartToken) {
        Cart::setIdentifier((string) $cartToken);
    }

    $item = Cart::add(
        $request->product_id,
        $request->product_name,
        (float) $request->unit_price,
        $request->quantity ?? 1,
    );

    return response()->json(['item' => $item]);
}
```

### Default API Routes

The package registers these routes automatically:

| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/cart` | Get cart summary |
| `POST` | `/api/cart/items` | Add item |
| `PUT` | `/api/cart/items/{itemId}` | Update quantity |
| `DELETE` | `/api/cart/items/{itemId}` | Remove item |
| `DELETE` | `/api/cart` | Clear cart |

## Remember Me and Guest Cart Merging

With the database driver and `remember_me` enabled, carts are linked to `user_id`. When the session expires but the user remains logged in via Laravel's remember-me cookie, the cart is restored from the database.

To merge a guest cart into the user's cart on login:

```php
use Code20\Cart\Drivers\DatabaseDriver;

public function handleLogin(Request $request)
{
    $driver = app(DatabaseDriver::class);

    $driver->mergeGuestCart(
        guestIdentifier: $request->session()->getId(),
        guestType: 'session_id',
    );
}
```

This transfers all guest items to the authenticated user's persistent cart and marks the guest cart as `converted`.

## Reports

### Items Bought

```php
use Code20\Cart\Services\ReportService;

$reports = app(ReportService::class);

$bought = $reports->itemsBought([
    'from' => now()->subMonth(),
    'to' => now(),
    'product_id' => 'SKU-001', // optional
]);

// [
//   [
//     'product_id' => 'SKU-001',
//     'product_name' => 'Blue T-Shirt',
//     'total_quantity' => 42,
//     'total_revenue' => 6299.58,
//     'average_unit_price' => 149.99,
//     'times_purchased' => 20,
//   ],
// ]
```

### Price Changes

Compare cart item snapshots against current product prices:

```php
$changes = $reports->priceChanges(
    currentPriceResolver: fn (string $productId) => Product::find($productId)?->price,
    filters: ['from' => now()->subMonth()],
);

// [
//   [
//     'product_id' => 'SKU-001',
//     'product_name' => 'Blue T-Shirt',
//     'snapshot_price' => 149.99,
//     'current_price' => 179.99,
//     'difference' => 30.00,
//     'percentage_change' => 20.00,
//     'cart_id' => 5,
//     'recorded_at' => '2026-01-15T10:00:00+00:00',
//   ],
// ]
```

### Abandonment Stats

```php
$abandonment = $reports->abandonmentStats();

// [
//   'total_carts' => 100,
//   'converted' => 25,
//   'abandoned' => 50,
//   'active' => 25,
//   'conversion_rate' => 25.0,
//   'abandonment_rate' => 75.0,
//   'abandoned_value' => 45000.00,
// ]
```

### Revenue by Product

```php
$revenue = $reports->revenueByProduct();

// [
//   ['product_id' => 'SKU-001', 'product_name' => 'Blue T-Shirt', 'units_sold' => 42, 'revenue' => 6299.58],
// ]
```

### Marking Carts as Converted

When your checkout/payment service confirms a successful payment:

```php
app(ReportService::class)->markAsConverted($cartId);
```

This is the **only** integration point between the cart package and your payment service. The cart package knows nothing about payments, invoices, or orders.

### Marking Abandoned Carts

Schedule this to clean up stale carts:

```php
app(ReportService::class)->markAbandoned(olderThanDays: 7);
```

## Composing with Other Packages

### Cart → Quote/Invoice → Payment

```php
use Code20\Cart\Facades\Cart;
use Code20\Invoicing\Facades\Invoicing;

// 1. Cart checkout → generate quote
$cartSummary = Cart::summary();
$quote = Invoicing::createQuote([
    'customer_type' => User::class,
    'customer_id' => $user->id,
    'items' => array_map(fn ($item) => [
        'product_id' => $item['product_id'],
        'product_name' => $item['product_name'],
        'unit_price_cents' => (int) round($item['unit_price'] * 100),
        'quantity' => $item['quantity'],
    ], $cartSummary['items']),
]);

// 2. Convert to invoice
$invoice = Invoicing::convertQuoteToInvoice($quote);
Cart::clear();
```

### Cart → Wallet Checkout

```php
use Code20\Cart\Facades\Cart;
use Code20\Wallet\Facades\Wallet;

$cartSummary = Cart::summary();
$totalMinor = (int) round($cartSummary['subtotal'] * 100);
$wallet = $user->wallet('ZAR');

if (Wallet::balance($wallet) >= $totalMinor) {
    Wallet::debit($wallet, $totalMinor, 'purchase', [
        'idempotency_key' => 'cart-checkout-' . $cartId,
        'description' => 'Cart checkout payment',
    ]);

    Cart::clear();
}
```

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Cart` | `carts` | `user_id`, `session_id`, `cookie_id`, `status`, `currency` |
| `CartItem` | `cart_items` | `cart_id`, `product_id`, `product_name`, `unit_price`, `quantity`, `options` |

## Key Guarantees

| Guarantee | How It's Enforced |
|---|---|
| Price snapshot | `product_name` and `unit_price` written at add-time |
| Driver swappability | All drivers implement `DriverInterface`; switch via `CART_DRIVER` |
| Web + API compatibility | `setIdentifier()` allows stateless API usage |
| Remember-me recovery | Database driver links carts to `user_id`; `mergeGuestCart()` transfers guest items |
| No payment coupling | Only `markAsConverted($cartId)` is exposed for payment integration |
| Composable reports | Items bought, price changes, abandonment, revenue are independent |

## License

MIT