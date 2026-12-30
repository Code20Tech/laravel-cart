<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cart_id')->index();
            $table->string('product_id')->index();        // Your product ID
            $table->string('product_name');               // Snapshot at add-time
            $table->decimal('unit_price', 12, 2);         // Snapshot at add-time
            $table->unsignedInteger('quantity')->default(1);
            $table->json('options')->nullable();          // e.g. size, color
            $table->string('currency', 3)->default('ZAR');
            $table->timestamps();

            $table->foreign('cart_id')
                ->references('id')
                ->on('carts')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_items');
    }
};