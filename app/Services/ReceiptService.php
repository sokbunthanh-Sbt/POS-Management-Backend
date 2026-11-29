<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\SystemSetting;

class ReceiptService
{
    /**
     * Build a receipt payload for a sale.
     *
     * @return array<string, mixed>
     */
    public function build(Sale $sale): array
    {
        $sale->loadMissing(['items', 'payment', 'user']);

        $settings = SystemSetting::current();

        return [
            'invoice_no' => $sale->invoice_no,
            'date' => ($sale->sale_date ?? $sale->created_at)->toDateTimeString(),
            'status' => $sale->status,
            'store' => [
                'name' => $settings->store_name,
                'address' => $settings->address,
                'phone' => $settings->phone,
            ],
            'cashier' => [
                'id' => $sale->user?->id,
                'name' => $sale->user?->full_name,
            ],
            'items' => $sale->items->map(fn ($item) => [
                'product_name' => $item->product_name,
                'product_sku' => $item->product_sku,
                'unit_price' => $item->unit_price,
                'quantity' => $item->quantity,
                'warranty_months' => $item->warranty_months,
                'subtotal' => $item->line_total,
            ])->values()->all(),
            'totals' => [
                'currency' => $sale->currency,
                'subtotal' => $sale->subtotal,
                'discount' => $sale->discount_amount,
                'tax_rate' => $sale->tax_rate,
                'tax' => $sale->tax_amount,
                'total' => $sale->grand_total,
            ],
            'payment' => $sale->payment ? [
                'method' => $sale->payment->payment_method,
                'amount_due' => $sale->payment->amount_due,
                'amount_paid' => $sale->payment->amount_paid,
                'cash_received' => $sale->payment->cash_received,
                'change' => $sale->payment->change_amount,
                'status' => $sale->payment->payment_status,
            ] : null,
            'receipt_header' => $settings->receipt_header,
            'receipt_footer' => $settings->receipt_footer,
        ];
    }
}
