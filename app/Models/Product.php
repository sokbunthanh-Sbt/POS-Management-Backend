<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'sku',
        'barcode',
        'name',
        'brand',
        'description',
        'image',
        'cost_price',
        'selling_price',
        'stock_qty',
        'min_stock_qty',
        'warranty_months',
        'specifications',
        'status',
    ];

    protected $casts = [
        'cost_price' => 'decimal:4',
        'selling_price' => 'decimal:2',
        'stock_qty' => 'integer',
        'min_stock_qty' => 'integer',
        'warranty_months' => 'integer',
        'specifications' => 'array',
        'status' => 'boolean',
    ];

    protected $appends = ['image_url'];

    public function getImageUrlAttribute(): ?string
    {
        if (!$this->image) {
            return null;
        }

        if (filter_var($this->image, FILTER_VALIDATE_URL)) {
            return $this->image;
        }

        $disk = Storage::disk('public');
        if (config('filesystems.disks.public.driver') === 'local') {
            return url('/storage/'.ltrim($this->image, '/'));
        }

        return $disk->url($this->image);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function scopeSearch($query, ?string $term)
    {
        if (! $term) {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        return $query->where(function ($q) use ($like) {
            $q->whereRaw('LOWER(name) LIKE LOWER(?)', [$like])
                ->orWhereRaw('LOWER(sku) LIKE LOWER(?)', [$like])
                ->orWhereRaw('barcode IS NOT NULL AND LOWER(barcode) LIKE LOWER(?)', [$like]);
        });
    }

    public function scopeLowStock($query)
    {
        return $query->whereColumn('stock_qty', '<=', 'min_stock_qty');
    }

    public function scopeActive($query)
    {
        return $query->where('status', true);
    }
}
