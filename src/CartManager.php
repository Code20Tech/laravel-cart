<?php

namespace Code20\Cart;

use Code20\Cart\Drivers\CookieDriver;
use Code20\Cart\Drivers\DatabaseDriver;
use Code20\Cart\Drivers\DriverInterface;
use Code20\Cart\Drivers\SessionDriver;
use Code20\Cart\Services\CartService;
use Code20\Cart\Services\ReportService;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Cookie\Factory as CookieFactory;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;

/**
 * Resolves the configured driver and exposes cart + report services.
 */
class CartManager
{
    private ?CartService $cartService = null;

    private ?ReportService $reportService = null;

    private ?DriverInterface $driver = null;

    /**
     * Create a cart manager and inject its Laravel configuration dependencies.
     *
     * @param  ConfigRepository  $config  The application configuration repository.
     * @param  Session  $session  The Laravel session store.
     * @param  Request  $request  The current HTTP request.
     * @param  CookieFactory  $cookie  The cookie factory used by the cookie driver.
     */
    public function __construct(
        private readonly ConfigRepository $config,
        private readonly Session $session,
        private readonly Request $request,
        private readonly CookieFactory $cookie,
    ) {}

    /**
     * Resolve and cache the configured cart storage driver.
     *
     * @throws \InvalidArgumentException When the configured driver name is unknown.
     */
    public function driver(): DriverInterface
    {
        if ($this->driver !== null) {
            return $this->driver;
        }

        $name = $this->config->get('cart.driver', 'session');
        $currency = $this->config->get('cart.currency', 'ZAR');

        $this->driver = match ($name) {
            'session' => new SessionDriver($this->session, $currency),
            'cookie' => new CookieDriver(
                $this->request,
                $this->cookie,
                $this->config->get('cart.cookie', []),
                $currency,
            ),
            'database' => new DatabaseDriver(
                $currency,
                $this->config->get('cart.database', []),
            ),
            default => throw new \InvalidArgumentException("Unknown cart driver: {$name}"),
        };

        return $this->driver;
    }

    /**
     * Resolve and cache the cart service for the configured driver.
     */
    public function cart(): CartService
    {
        if ($this->cartService === null) {
            $this->cartService = new CartService($this->driver());
        }

        return $this->cartService;
    }

    /**
     * Resolve and cache the cart reporting service.
     */
    public function reports(): ReportService
    {
        if ($this->reportService === null) {
            $this->reportService = new ReportService;
        }

        return $this->reportService;
    }

    /**
     * Convenience proxy: $cart->add(...) delegates to CartService.
     *
     * @param  string  $method  The CartService method to call.
     * @param  array<int, mixed>  $arguments  The positional arguments passed to the method.
     * @return mixed The result returned by the proxied CartService method.
     */
    public function __call(string $method, array $arguments)
    {
        return $this->cart()->{$method}(...$arguments);
    }
}
