<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (str_starts_with(strtolower((string) $this->header('Content-Type')), 'multipart/form-data')) {
            $image = $this->file('image');
            Log::info('Product image multipart request inspected.', [
                'operation' => 'update',
                'has_file' => $this->hasFile('image'),
                'is_uploaded_file' => $image instanceof UploadedFile,
                'upload_error_code' => $image instanceof UploadedFile ? $image->getError() : null,
                'mime_type' => $image instanceof UploadedFile ? $image->getMimeType() : null,
                'size_bytes' => $image instanceof UploadedFile ? $image->getSize() : null,
                'content_length_bytes' => $this->server('CONTENT_LENGTH'),
                'post_max_size' => ini_get('post_max_size'),
            ]);
        }

        $status = $this->input('status');
        if (is_string($status)) {
            $normalized = match (strtolower(trim($status))) {
                'true' => true,
                'false' => false,
                default => null,
            };
            if ($normalized !== null) {
                $this->merge(['status' => $normalized]);
            }
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $productId = $this->route('product') ?? $this->route('id');

        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:200'],
            'sku' => [
                'required',
                'string',
                'max:50',
                Rule::unique('products', 'sku')->ignore($productId),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('products', 'barcode')->ignore($productId),
            ],
            'brand' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'remove_image' => ['sometimes', 'boolean'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'stock_qty' => ['sometimes', 'integer', 'min:0'],
            'min_stock_qty' => ['sometimes', 'integer', 'min:0'],
            'warranty_months' => ['sometimes', 'integer', 'min:0'],
            'specifications' => ['sometimes', 'nullable', 'array'],
            'status' => ['sometimes', 'boolean'],
        ];
    }
}
