<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SaleService
{
    public function __construct(
        private InventoryService $inventory,
        private ReceiptService $receipt
    ) {}

    /**
     * Create a sale with items and payment inside a DB transaction with row locking.
     *
     * @param array{
     *     items: array<int, array{product_id: int, quantity: int}>,
     *     customer_id?: int|null,
     *     discount_amount?: float|int|string,
     *     payment_method: string,
     *     cash_received?: float|int|string|null,
     *     note?: string|null
     * } $data
     */
    public function checkout(array $data, User $cashier): Sale
    {
        return DB::transaction(function () use ($data, $cashier) {
            $aggregated = $this->aggregateItems($data['items']);

            $products = Product::whereIn('id', $aggregated->pluck('product_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $settings = SystemSetting::current();

            $subtotal = 0;

            foreach ($aggregated as $item) {
                $product = $products->get($item['product_id']);

                if (! $product || ! $product->status) {
                    throw new \RuntimeException('One or more products are unavailable.');
                }

                if ($product->stock_qty < $item['quantity']) {
                    throw new \RuntimeException(
                        "Insufficient stock for product: {$product->name} (available: {$product->stock_qty})"
                    );
                }

                $subtotal += (float) $product->selling_price * $item['quantity'];
            }

            $method = strtoupper((string) $data['payment_method']);
            $discount = min((float) ($data['discount_amount'] ?? 0), $subtotal);
            $taxRate = $settings->taxRate();
            $taxAmount = round(($subtotal - $discount) * $taxRate / 100, 2);
            $grandTotal = round($subtotal - $discount + $taxAmount, 2);
            $cashReceived = isset($data['cash_received']) ? (float) $data['cash_received'] : null;

            if ($method === Payment::METHOD_CASH && ($cashReceived === null || $cashReceived < $grandTotal)) {
                throw new \RuntimeException('Insufficient cash received for this payment.');
            }

            $sale = Sale::create([
                'user_id' => $cashier->id,
                'customer_id' => $data['customer_id'] ?? null,
                'invoice_no' => $this->generateInvoiceNumber(),
                'checkout_key' => (string) Str::uuid(),
                'sale_date' => now(),
                'subtotal' => round($subtotal, 2),
                'discount_amount' => round($discount, 2),
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
                'currency' => $settings->currency,
                'status' => $method === Payment::METHOD_CASH ? Sale::STATUS_COMPLETED : Sale::STATUS_PENDING,
                'note' => $data['note'] ?? null,
            ]);

            foreach ($aggregated as $item) {
                $product = $products->get($item['product_id']);

                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'unit_price' => $product->selling_price,
                    'quantity' => $item['quantity'],
                    'unit_cost' => $product->cost_price,
                    'warranty_months' => $product->warranty_months,
                    'line_total' => round((float) $product->selling_price * $item['quantity'], 2),
                ]);
            }

            $this->createPayment($sale, $method, $cashReceived);

            $this->inventory->deductForSale($aggregated, $sale, $cashier);

            return $sale->load(['items', 'payment', 'user']);
        });
    }

    /**
     * Void a sale and restore stock inside a DB transaction.
     */
    public function void(Sale $sale, User $actor, string $reason): Sale
    {
        if ($sale->status === Sale::STATUS_VOIDED) {
            throw new \RuntimeException('Sale is already voided.');
        }

        return DB::transaction(function () use ($sale, $actor, $reason) {
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($sale->status === Sale::STATUS_VOIDED) {
                throw new \RuntimeException('Sale is already voided.');
            }

            $items = $sale->items()
                ->get()
                ->map(fn (SaleItem $item) => [
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                ])
                ->filter(fn ($item) => $item['product_id'] !== null)
                ->values();

            if ($items->isNotEmpty()) {
                $this->inventory->restoreForVoid($items, $sale, $actor);
            }

            $sale->update([
                'status' => Sale::STATUS_VOIDED,
                'voided_by' => $actor->id,
                'voided_at' => now(),
                'void_reason' => $reason,
            ]);

            return $sale->fresh(['items', 'payment', 'user', 'voidedBy']);
        });
    }

    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $items
     * @return Collection<int, array{product_id: int, quantity: int}>
     */
    private function aggregateItems(array $items): Collection
    {
        return collect($items)
            ->groupBy('product_id')
            ->map(fn ($group, $productId) => [
                'product_id' => (int) $productId,
                'quantity' => (int) $group->sum('quantity'),
            ])
            ->values();
    }

    private function createPayment(Sale $sale, string $method, ?float $cashReceived): Payment
    {
        if ($method !== Payment::METHOD_CASH && $method !== Payment::METHOD_KHQR) {
            throw new \RuntimeException('Unsupported payment method. Use CASH or KHQR.');
        }

        if ($method === Payment::METHOD_KHQR) {
            return Payment::create([
                'sale_id' => $sale->id,
                'payment_method' => Payment::METHOD_KHQR,
                'amount_due' => $sale->grand_total,
                'amount_paid' => 0,
                'payment_status' => Payment::STATUS_PENDING,
                'provider' => Payment::METHOD_KHQR,
                'transaction_ref' => $this->generateTransactionRef(),
                'expires_at' => now()->addMinutes(15),
            ]);
        }

        return Payment::create([
            'sale_id' => $sale->id,
            'payment_method' => Payment::METHOD_CASH,
            'amount_due' => $sale->grand_total,
            'amount_paid' => $sale->grand_total,
            'cash_received' => $cashReceived,
            'change_amount' => round($cashReceived - (float) $sale->grand_total, 2),
            'payment_status' => Payment::STATUS_PAID,
            'transaction_ref' => $this->generateTransactionRef(),
            'paid_at' => now(),
        ]);
    }

    public function generateInvoiceNumber(): string
    {
        $settings = SystemSetting::current();
        $prefix = $settings->invoice_prefix ?: 'INV';
        $date = now()->format('Ymd');
        $sequence = Sale::whereDate('created_at', today())->count() + 1;

        do {
            $number = sprintf('%s-%s-%04d', $prefix, $date, $sequence);
            $sequence++;
        } while (Sale::where('invoice_no', $number)->exists());

        return $number;
    }

    public function generateTransactionRef(): string
    {
        do {
            $ref = 'TXN-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
        } while (Payment::where('transaction_ref', $ref)->exists());

        return $ref;
    }

    public function receipt(Sale $sale): array
    {
        return $this->receipt->build($sale);
    }
}
