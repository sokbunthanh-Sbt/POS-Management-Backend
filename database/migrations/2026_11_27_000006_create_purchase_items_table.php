<?php

use App\Support\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name', 200);
            $table->string('product_sku', 50);
            $table->integer('quantity');
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->timestamps();

            $table->foreign('purchase_id')->references('id')->on('purchases');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['purchase_id', 'product_id']);

            $table->index('product_id', 'purchase_items_product_idx');
        });

        SchemaConstraints::checks('purchase_items', [
            'purchase_items_quantity_ck' => 'quantity > 0',
            'purchase_items_unit_cost_ck' => 'unit_cost >= 0',
            'purchase_items_line_total_ck' => 'line_total >= 0',
            'purchase_items_line_total_calc_ck' => 'line_total = quantity * unit_cost',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_items');
    }
};
