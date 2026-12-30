<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Product::query()->with('category:id,name');

        $query->search($request->query('search'));

        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', $categoryId);
        }

        if ($request->boolean('active_only')) {
            $query->active();
        }

        if ($request->boolean('low_stock')) {
            $query->lowStock();
        }

        $sortable = ['name', 'selling_price', 'stock_qty', 'created_at'];
        $sortBy = in_array($request->query('sort_by'), $sortable, true)
            ? $request->query('sort_by')
            : 'created_at';
        $sortDir = $request->query('sort_dir', 'desc') === 'asc' ? 'asc' : 'desc';

        $products = $query->orderBy($sortBy, $sortDir)
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $products,
        ]);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $image = $request->hasFile('image') ? $request->file('image') : null;
        unset($validated['image']);

        try {
            $imagePath = $image ? $this->storeProductImage($image, 'create') : null;
        } catch (Throwable $exception) {
            Log::error('Product image storage failed.', ['operation' => 'create', 'error_type' => $exception::class]);
            return response()->json(['success' => false, 'message' => 'Unable to store product image.'], 500);
        }

        if ($imagePath) {
            $validated['image'] = $imagePath;
        }

        try {
            $product = Product::create($validated);
        } catch (Throwable $exception) {
            $this->deleteProductImage($imagePath);
            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Product created successfully.',
            'data' => $product->load('category:id,name'),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $product = Product::with('category:id,name')->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $product,
        ]);
    }

    public function update(UpdateProductRequest $request, int $id): JsonResponse
    {
        $product = Product::findOrFail($id);
        $validated = $request->validated();
        $image = $request->hasFile('image') ? $request->file('image') : null;
        $removeImage = $request->boolean('remove_image');
        unset($validated['image'], $validated['remove_image']);

        // Store first; the previous file stays available unless the DB update succeeds.
        try {
            $newImagePath = $image ? $this->storeProductImage($image, 'update') : null;
        } catch (Throwable $exception) {
            Log::error('Product image storage failed.', ['operation' => 'update', 'product_id' => $product->id, 'error_type' => $exception::class]);
            return response()->json(['success' => false, 'message' => 'Unable to store product image.'], 500);
        }

        $oldImagePath = $product->image;
        if ($newImagePath) {
            $validated['image'] = $newImagePath;
        } elseif ($removeImage) {
            $validated['image'] = null;
        }

        try {
            if (!$product->update($validated)) {
                throw new \RuntimeException('Unable to update product.');
            }
        } catch (Throwable $exception) {
            $this->deleteProductImage($newImagePath);
            throw $exception;
        }

        if (($newImagePath || $removeImage) && $oldImagePath !== $product->image) {
            $this->deleteProductImage($oldImagePath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Product updated successfully.',
            'data' => $product->fresh('category:id,name'),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $product = Product::withCount('saleItems')->findOrFail($id);

        if ($product->stock_qty > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete product with remaining stock. Adjust stock to zero first.',
            ], 422);
        }

        if ($product->sale_items_count > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete product with existing sales history.',
            ], 422);
        }

        $imagePath = $product->image;
        $deleted = $product->delete();
        if ($deleted) {
            $this->deleteProductImage($imagePath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Product deleted successfully.',
        ]);
    }

    private function deleteProductImage(?string $path): void
    {
        if ($path && str_starts_with($path, 'products/')) {
            Storage::disk('public')->delete($path);
        }
    }

    private function storeProductImage(UploadedFile $image, string $operation): string
    {
        Log::info('Product image upload received.', [
            'operation' => $operation,
            'valid' => $image->isValid(),
            'mime_type' => $image->getMimeType(),
            'size_bytes' => $image->getSize(),
            'disk' => 'public',
        ]);

        $disk = Storage::disk('public');
        $disk->makeDirectory('products');
        $path = $image->storePublicly('products', 'public');

        if (!$path || !$disk->exists($path)) {
            Log::warning('Product image was not created on the public disk.', [
                'operation' => $operation,
                'disk_root' => config('filesystems.disks.public.root'),
                'relative_directory' => 'products',
            ]);
            throw new \RuntimeException('Product image file was not created.');
        }

        Log::info('Product image stored.', [
            'operation' => $operation,
            'disk' => 'public',
            'relative_path' => $path,
            'size_bytes' => $disk->size($path),
        ]);

        return $path;
    }
}
