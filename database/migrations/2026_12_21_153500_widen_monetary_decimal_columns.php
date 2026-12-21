<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('balance', 15, 2)->default(0)->change();
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->decimal('total_price', 15, 2)->change();
        });

        Schema::table('digital_products', function (Blueprint $table) {
            $table->decimal('price', 15, 2)->change();
            $table->decimal('sale_price', 15, 2)->nullable()->change();
            $table->decimal('price_min', 15, 2)->nullable()->change();
            $table->decimal('price_max', 15, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('balance', 10, 2)->default(0)->change();
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->decimal('total_price', 10, 2)->change();
        });

        Schema::table('digital_products', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->change();
            $table->decimal('sale_price', 10, 2)->nullable()->change();
            $table->decimal('price_min', 10, 2)->nullable()->change();
            $table->decimal('price_max', 10, 2)->nullable()->change();
        });
    }
};

