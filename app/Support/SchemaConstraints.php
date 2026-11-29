<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class SchemaConstraints
{
    /**
     * Run raw schema statements only on the given database drivers.
     *
     * @param  array<int, string>  $drivers
     */
    public static function statement(string $sql, array $drivers = ['pgsql']): void
    {
        if (in_array(DB::connection()->getDriverName(), $drivers, true)) {
            DB::statement($sql);
        }
    }

    /**
     * Attach named CHECK constraints to an existing table.
     *
     * SQLite cannot add CHECK constraints after table creation and MySQL only
     * supports this from 8.0.16, so enforcement is limited to PostgreSQL.
     *
     * @param  array<string, string>  $checks  constraint name => boolean expression
     * @param  array<int, string>  $drivers
     */
    public static function checks(string $table, array $checks, array $drivers = ['pgsql']): void
    {
        foreach ($checks as $name => $expression) {
            static::statement(
                "ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})",
                $drivers
            );
        }
    }
}
