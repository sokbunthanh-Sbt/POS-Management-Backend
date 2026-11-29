<?php

namespace App\Http\Requests\Sale;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'discount_amount' => ['sometimes', 'numeric', 'min:0'],
            'payment_method' => ['required', Rule::in(['CASH', 'KHQR', 'cash', 'khqr'])],
            'cash_received' => [
                Rule::requiredIf(fn () => strtoupper((string) $this->input('payment_method')) === 'CASH'),
                'nullable',
                'numeric',
                'min:0',
            ],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'At least one item is required for checkout.',
            'payment_method.in' => 'Payment method must be CASH or KHQR.',
            'cash_received.required' => 'Cash received amount is required for cash payments.',
        ];
    }
}
