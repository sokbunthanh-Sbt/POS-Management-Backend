<?php

use App\Support\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->text('image')->nullable()->change();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->text('image')->nullable();
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->decimal('exchange_rate', 10, 2)->default(4100);
        });

        SchemaConstraints::statement('ALTER TABLE settings DROP CONSTRAINT IF EXISTS settings_currency_ck');
        SchemaConstraints::statement(
            "ALTER TABLE settings ADD CONSTRAINT settings_currency_ck CHECK (currency IN ('USD', 'KHR'))"
        );
    }

    public function down(): void
    {
        SchemaConstraints::statement('ALTER TABLE settings DROP CONSTRAINT IF EXISTS settings_currency_ck');
        SchemaConstraints::statement(
            "ALTER TABLE settings ADD CONSTRAINT settings_currency_ck CHECK (currency = 'USD')"
        );

        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn('exchange_rate');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('image');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('image')->nullable()->change();
        });
    }
};
