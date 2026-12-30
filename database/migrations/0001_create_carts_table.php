<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /**
         * Cart basic table:
         * 
         * The table can be extended to match your database table setup, such as Tenants and etc.
         */

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('session_id')->nullable()->index();
            $table->string('cookie_id')->nullable()->index();
            $table->string('status')->default('active'); // active, converted, abandoned
            $table->string('currency', 3)->default('ZAR');
            $table->timestamps();
            $table->softDeletes();

            // A cart belongs to either a user, a session, or a cookie
            $table->index(['user_id', 'status']);
            $table->index(['session_id', 'status']);
            $table->index(['cookie_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carts');
    }
};