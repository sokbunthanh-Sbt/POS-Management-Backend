<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    use HasFactory;

    protected $table = 'settings';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'store_name',
        'store_logo',
        'address',
        'phone',
        'email',
        'currency',
        'exchange_rate',
        'tax_enabled',
        'tax_rate',
        'invoice_prefix',
        'receipt_header',
        'receipt_footer',
        'timezone',
        'updated_by',
    ];

    protected $casts = [
        'tax_enabled' => 'boolean',
        'tax_rate' => 'decimal:2',
        'exchange_rate' => 'decimal:2',
    ];

    public static function defaults(): array
    {
        return [
            'store_name' => config('app.name'),
            'currency' => 'USD',
            'exchange_rate' => 4100,
            'tax_enabled' => false,
            'tax_rate' => 0,
            'invoice_prefix' => 'INV',
            'timezone' => 'Asia/Phnom_Penh',
        ];
    }

    public static function current(): static
    {
        $settings = static::query()->first();

        if ($settings) {
            return $settings;
        }

        $settings = new static(static::defaults());
        $settings->setAttribute('id', 1);
        $settings->save();

        return $settings;
    }

    public function taxRate(): float
    {
        return $this->tax_enabled ? (float) $this->tax_rate : 0.0;
    }
}
