<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Category::query()->withCount('products');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->boolean('active_only')) {
            $query->active();
        }

        $categories = $query->orderBy('name')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $categories,
        ]);
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $image = $request->hasFile('image') ? $request->file('image') : null;
        unset($validated['image']);

        try {
            $imagePath = $image ? $this->storeCategoryImage($image) : null;
        } catch (Throwable) {
            return response()->json(['success' => false, 'message' => 'Unable to store category image.'], 500);
        }
        if ($imagePath) {
            $validated['image'] = $imagePath;
        }

        try {
            $category = Category::create($validated);
        } catch (Throwable $exception) {
            $this->deleteCategoryImage($imagePath);
            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Category created successfully.',
            'data' => $category,
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $category = Category::withCount('products')->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $category,
        ]);
    }

    public function update(UpdateCategoryRequest $request, int $id): JsonResponse
    {
        $category = Category::findOrFail($id);
        $validated = $request->validated();
        $image = $request->hasFile('image') ? $request->file('image') : null;
        $removeImage = $request->boolean('remove_image');
        unset($validated['image'], $validated['remove_image']);

        try {
            $newImagePath = $image ? $this->storeCategoryImage($image) : null;
        } catch (Throwable) {
            return response()->json(['success' => false, 'message' => 'Unable to store category image.'], 500);
        }

        $oldImagePath = $category->image;
        if ($newImagePath) {
            $validated['image'] = $newImagePath;
        } elseif ($removeImage) {
            $validated['image'] = null;
        }

        try {
            if (!$category->update($validated)) {
                throw new \RuntimeException('Unable to update category.');
            }
        } catch (Throwable $exception) {
            $this->deleteCategoryImage($newImagePath);
            throw $exception;
        }

        if (($newImagePath || $removeImage) && $oldImagePath !== $category->image) {
            $this->deleteCategoryImage($oldImagePath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Category updated successfully.',
            'data' => $category,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $category = Category::withCount('products')->findOrFail($id);

        if ($category->products_count > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete category with associated products.',
            ], 422);
        }

        $imagePath = $category->image;
        $deleted = $category->delete();
        if ($deleted) {
            $this->deleteCategoryImage($imagePath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Category deleted successfully.',
        ]);
    }

    private function storeCategoryImage(UploadedFile $image): string
    {
        $disk = Storage::disk('public');
        $disk->makeDirectory('categories');
        $path = $image->storePublicly('categories', 'public');

        if (!$path || !$disk->exists($path)) {
            throw new \RuntimeException('Category image file was not created.');
        }

        return $path;
    }

    private function deleteCategoryImage(?string $path): void
    {
        if ($path && str_starts_with($path, 'categories/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
