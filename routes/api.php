<?php

use Illuminate\Support\Facades\Route;
use Code20\Cart\Facades\Cart;

Route::prefix('api/cart')->group(function () {

    Route::get('/', function () {
        return response()->json(Cart::summary());
    });

    Route::post('/items', function (\Illuminate\Http\Request $request) {
        $validated = $request->validate([
            'product_id' => 'required|string',
            'product_name' => 'required|string',
            'unit_price' => 'required|numeric|min:0',
            'quantity' => 'integer|min:1',
            'options' => 'array',
        ]);

        $item = Cart::add(
            $validated['product_id'],
            $validated['product_name'],
            (float) $validated['unit_price'],
            $validated['quantity'] ?? 1,
            $validated['options'] ?? [],
        );

        return response()->json(['item' => $item], 201);
    });

    Route::put('/items/{itemId}', function (string $itemId, \Illuminate\Http\Request $request) {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:0',
        ]);

        $item = Cart::update($itemId, $validated['quantity']);

        if ($item === null) {
            return response()->json(['message' => 'Item not found'], 404);
        }

        return response()->json(['item' => $item]);
    });

    Route::delete('/items/{itemId}', function (string $itemId) {
        $removed = Cart::remove($itemId);

        if (!$removed) {
            return response()->json(['message' => 'Item not found'], 404);
        }

        return response()->json(['message' => 'Item removed']);
    });

    Route::delete('/', function () {
        Cart::clear();
        return response()->json(['message' => 'Cart cleared']);
    });
});