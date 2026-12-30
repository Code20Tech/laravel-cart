<?php

namespace Code20\Cart;

use Code20\Cart\Services\CartService;
use Code20\Cart\Services\ReportService;
use Illuminate\Support\ServiceProvider;

/**
 * Registers cart services and package resources with the Laravel application.
 */
class CartServiceProvider extends ServiceProvider
{
    /**
     * Merge package configuration and bind cart services into the container.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cart.php', 'cart');

        $this->app->singleton(CartManager::class, function ($app) {
            return new CartManager(
                $app['config'],
                $app['session.store'],
                $app['request'],
                $app['cookie'],
            );
        });

        $this->app->alias(CartManager::class, 'cart');

        $this->app->bind(CartService::class, function ($app) {
            return $app->make(CartManager::class)->cart();
        });

        $this->app->bind(ReportService::class, function ($app) {
            return $app->make(CartManager::class)->reports();
        });
    }

    /**
     * Register publishable resources, migrations, and package routes.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/cart.php' => config_path('cart.php'),
            ], 'cart-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'cart-migrations');
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
    }
}
