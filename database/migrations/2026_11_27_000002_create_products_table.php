<?php

use App\Support\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('sku', 50)->unique();
            $table->string('barcode', 100)->nullable()->unique();
            $table->string('name', 200);
            $table->string('brand', 100)->nullable();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->decimal('cost_price', 14, 4);
            $table->decimal('selling_price', 12, 2);
            $table->integer('stock_qty')->default(0);
            $table->integer('min_stock_qty')->default(5);
            $table->integer('warranty_months')->default(0);
            $table->jsonb('specifications')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();

            $table->foreign('category_id')->references('id')->on('categories');
            $table->index('category_id', 'products_category_idx');
        });

        SchemaConstraints::checks('products', [
            'products_cost_price_ck' => 'cost_price >= 0',
            'products_selling_price_ck' => 'selling_price >= 0',
            'products_stock_qty_ck' => 'stock_qty >= 0',
            'products_min_stock_qty_ck' => 'min_stock_qty >= 0',
            'products_warranty_months_ck' => 'warranty_months >= 0',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
