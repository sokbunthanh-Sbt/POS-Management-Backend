<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Collection;

class InventoryService
{
    /**
     * Record a stock movement and update the product quantity.
     * Must be called inside a transaction.
     *
     * @param  int  $quantity  signed quantity (positive = stock in, negative = stock out)
     */
    public function recordMovement(
        Product $product,
        int $quantity,
        string $type,
        string $reason,
        User $user,
        ?string $note = null,
        ?int $saleId = null
    ): StockMovement {
        if ($quantity === 0) {
            throw new \RuntimeException('Stock adjustment quantity cannot be zero.');
        }

        $stockBefore = (int) $product->stock_qty;
        $stockAfter = $stockBefore + $quantity;

        if ($stockAfter < 0) {
            throw new \RuntimeException("Insufficient stock for product: {$product->name}");
        }

        $product->stock_qty = $stockAfter;
        $product->save();

        return StockMovement::create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'sale_id' => $saleId,
            'movement_type' => $type,
            'quantity' => $quantity,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'reason' => mb_substr($reason, 0, 150),
            'note' => $note,
        ]);
    }

    /**
     * Adjust stock by a signed quantity (positive = in, negative = out).
     */
    public function adjust(
        Product $product,
        int $quantity,
        User $user,
        ?string $reason = null,
        ?string $note = null
    ): StockMovement {
        return $this->recordMovement(
            $product,
            $quantity,
            StockMovement::TYPE_ADJUSTMENT,
            $reason ?: 'Manual adjustment',
            $user,
            $note
        );
    }

    /**
     * Deduct stock for a sale. Must run inside a transaction with locked rows.
     *
     * @param  Collection<int, array{product_id:int, quantity:int}>  $items
     */
    public function deductForSale(Collection $items, Sale $sale, User $user): void
    {
        foreach ($this->lockedProducts($items) as $item) {
            $this->recordMovement(
                $item['product'],
                -(int) $item['quantity'],
                StockMovement::TYPE_OUT,
                $sale->invoice_no,
                $user,
                null,
                $sale->id
            );
        }
    }

    /**
     * Restore stock when a sale is voided.
     *
     * @param  Collection<int, array{product_id:int, quantity:int}>  $items
     */
    public function restoreForVoid(Collection $items, Sale $sale, User $user): void
    {
        foreach ($this->lockedProducts($items) as $item) {
            $this->recordMovement(
                $item['product'],
                (int) $item['quantity'],
                StockMovement::TYPE_ADJUSTMENT,
                "Void {$sale->invoice_no}",
                $user,
                'Sale voided',
                $sale->id
            );
        }
    }

    /**
     * @param  Collection<int, array{product_id:int, quantity:int}>  $items
     * @return Collection<int, array{product_id:int, quantity:int, product:Product}>
     */
    private function lockedProducts(Collection $items): Collection
    {
        $products = Product::whereIn('id', $items->pluck('product_id'))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        return $items->map(function ($item) use ($products) {
            $product = $products->get($item['product_id']);

            if (! $product) {
                throw new \RuntimeException('Product not found.');
            }

            return [
                'product_id' => (int) $item['product_id'],
                'quantity' => (int) $item['quantity'],
                'product' => $product,
            ];
        });
    }
}
