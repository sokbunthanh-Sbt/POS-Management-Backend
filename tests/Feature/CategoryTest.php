<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    private function fakePng(string $name = 'category.png'): UploadedFile
    {
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC');

        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    public function test_admin_can_create_category(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->postJson('/api/categories', [
            'name' => 'Beverages',
            'description' => 'Drinks',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Beverages');

        $this->assertDatabaseHas('categories', ['name' => 'Beverages']);
    }

    public function test_duplicate_category_name_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Category::create(['name' => 'Beverages']);

        $this->actingAs($admin)
            ->postJson('/api/categories', ['name' => 'Beverages'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_admin_can_create_category_with_image_and_list_returns_image_url(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $created = $this->actingAs($admin)->post('/api/categories', [
            'code' => 'CAT-IMG',
            'name' => 'Image Category',
            'description' => 'Category with uploaded image',
            'status' => 'true',
            'image' => $this->fakePng(),
        ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('success', true);

        $path = $created->json('data.image');
        $this->assertStringStartsWith('categories/', $path);
        $this->assertNotEmpty($created->json('data.image_url'));
        Storage::disk('public')->assertExists($path);
        $this->assertDatabaseHas('categories', ['code' => 'CAT-IMG', 'image' => $path]);

        $this->getJson('/api/categories')
            ->assertStatus(200)
            ->assertJsonPath('data.data.0.image', $path)
            ->assertJsonPath('data.data.0.image_url', $created->json('data.image_url'));
    }

    public function test_manager_can_replace_category_image_and_old_file_is_removed(): void
    {
        Storage::fake('public');
        $manager = User::factory()->create(['role' => 'manager']);
        Storage::disk('public')->put('categories/old.png', 'old image');
        $category = Category::create([
            'code' => 'CAT-REPLACE', 'name' => 'Replace Image', 'image' => 'categories/old.png',
        ]);

        $response = $this->actingAs($manager)->post("/api/categories/{$category->id}", [
            '_method' => 'PUT',
            'code' => $category->code,
            'name' => $category->name,
            'description' => '',
            'status' => 'true',
            'image' => $this->fakePng('replacement.png'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(200);

        $newPath = $response->json('data.image');
        $this->assertNotSame('categories/old.png', $newPath);
        Storage::disk('public')->assertMissing('categories/old.png');
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_invalid_category_image_keeps_existing_file(): void
    {
        Storage::fake('public');
        $manager = User::factory()->create(['role' => 'manager']);
        Storage::disk('public')->put('categories/keep.png', 'old image');
        $category = Category::create([
            'code' => 'CAT-KEEP', 'name' => 'Keep Image', 'image' => 'categories/keep.png',
        ]);

        $this->actingAs($manager)->post("/api/categories/{$category->id}", [
            '_method' => 'PUT',
            'code' => $category->code,
            'name' => $category->name,
            'status' => 'true',
            'image' => UploadedFile::fake()->create('invalid.txt', 10, 'text/plain'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        Storage::disk('public')->assertExists('categories/keep.png');
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'image' => 'categories/keep.png']);
    }

    public function test_deleting_category_removes_managed_image(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        Storage::disk('public')->put('categories/delete.png', 'image');
        $category = Category::create([
            'code' => 'CAT-DELETE', 'name' => 'Delete Image', 'image' => 'categories/delete.png',
        ]);

        $this->actingAs($admin)->deleteJson("/api/categories/{$category->id}")
            ->assertStatus(200);

        Storage::disk('public')->assertMissing('categories/delete.png');
    }

    public function test_cashier_cannot_create_category(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($cashier)
            ->postJson('/api/categories', ['name' => 'Beverages'])
            ->assertStatus(403);
    }

    public function test_manager_can_update_category(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $category = Category::create(['name' => 'Snacks']);

        $this->actingAs($manager)
            ->putJson("/api/categories/{$category->id}", ['name' => 'Snacks & More'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Snacks & More');
    }

    public function test_cashier_can_view_categories(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        Category::create(['name' => 'Beverages']);

        $this->actingAs($cashier)
            ->getJson('/api/categories')
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_admin_can_delete_empty_category(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Temporary']);

        $this->actingAs($admin)
            ->deleteJson("/api/categories/{$category->id}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Food']);
        $category->products()->create([
            'name' => 'Rice',
            'sku' => 'SKU-001',
            'cost_price' => 5,
            'selling_price' => 10,
            'stock_qty' => 5,
        ]);

        $this->actingAs($admin)
            ->deleteJson("/api/categories/{$category->id}")
            ->assertStatus(422);
    }
}
