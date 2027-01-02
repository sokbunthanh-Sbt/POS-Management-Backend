<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create(['name' => 'Beverages']);
    }

    private function productAttributes(array $overrides = []): array
    {
        return array_merge([
            'category_id' => $this->category->id,
            'name' => 'Cola 500ml',
            'sku' => 'SKU-COLA-500',
            'barcode' => '123456789',
            'cost_price' => 0.80,
            'selling_price' => 1.50,
            'stock_qty' => 20,
        ], $overrides);
    }

    private function fakePng(string $name = 'product.png'): UploadedFile
    {
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC');

        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    public function test_admin_can_create_product(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->postJson('/api/products', $this->productAttributes([
            'status' => false,
        ]));

        $response->assertStatus(201)
            ->assertJsonPath('data.sku', 'SKU-COLA-500')
            ->assertJsonPath('data.status', false);

        $this->assertDatabaseHas('products', ['sku' => 'SKU-COLA-500', 'stock_qty' => 20]);
    }

    public function test_admin_can_create_product_with_public_image_upload(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withServerVariables([
            'HTTP_HOST' => '127.0.0.1:8000',
            'SERVER_NAME' => '127.0.0.1',
            'SERVER_PORT' => 8000,
        ])->actingAs($admin)->post('/api/products', $this->productAttributes([
            'image' => $this->fakePng('cola.png'),
            'status' => 'false',
        ]), ['Accept' => 'application/json']);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', false);
        $path = $response->json('data.image');
        $this->assertStringStartsWith('products/', $path);
        $this->assertNotEmpty($response->json('data.image_url'));
        $this->assertStringEndsWith('/storage/'.$path, $response->json('data.image_url'));
        $this->assertTrue(Storage::disk('public')->exists($path));
        $this->assertDatabaseHas('products', ['sku' => 'SKU-COLA-500', 'image' => $path]);

        $this->actingAs($admin)
            ->getJson('/api/products/'.$response->json('data.id'))
            ->assertStatus(200)
            ->assertJsonPath('data.image', $path)
            ->assertJsonPath('data.image_url', $response->json('data.image_url'));
    }

    public function test_product_image_replacement_deletes_old_image_after_success(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        Storage::disk('public')->put('products/old.jpg', 'old image');
        $product = Product::create($this->productAttributes([
            'sku' => 'SKU-IMAGE-UPD', 'barcode' => null, 'stock_qty' => 0,
            'image' => 'products/old.jpg',
        ]));

        $response = $this->actingAs($admin)->post("/api/products/{$product->id}", [
            '_method' => 'PUT',
            'category_id' => $this->category->id,
            'name' => 'Cola with image',
            'sku' => $product->sku,
            'cost_price' => 0.80,
            'selling_price' => 1.50,
            'image' => $this->fakePng('new.png'),
            'status' => 'false',
        ], ['Accept' => 'application/json']);

        $response->assertStatus(200)->assertJsonPath('data.status', false);
        $newPath = $response->json('data.image');
        $this->assertNotSame('products/old.jpg', $newPath);
        $this->assertFalse(Storage::disk('public')->exists('products/old.jpg'));
        $this->assertTrue(Storage::disk('public')->exists($newPath));
    }

    public function test_invalid_product_image_does_not_remove_existing_image(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        Storage::disk('public')->put('products/keep.jpg', 'old image');
        $product = Product::create($this->productAttributes([
            'sku' => 'SKU-IMAGE-KEEP', 'barcode' => null, 'stock_qty' => 0,
            'image' => 'products/keep.jpg',
        ]));

        $this->actingAs($admin)->post("/api/products/{$product->id}", [
            '_method' => 'PUT',
            'category_id' => $this->category->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'cost_price' => 0.80,
            'selling_price' => 1.50,
            'image' => UploadedFile::fake()->create('invalid.txt', 10, 'text/plain'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        $this->assertTrue(Storage::disk('public')->exists('products/keep.jpg'));
        $this->assertDatabaseHas('products', ['id' => $product->id, 'image' => 'products/keep.jpg']);
    }

    public function test_removing_product_image_clears_database_path_and_file(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        Storage::disk('public')->put('products/remove.jpg', 'image');
        $product = Product::create($this->productAttributes([
            'sku' => 'SKU-IMAGE-REMOVE', 'barcode' => null, 'stock_qty' => 0,
            'image' => 'products/remove.jpg',
        ]));

        $this->actingAs($admin)->post("/api/products/{$product->id}", [
            '_method' => 'PUT',
            'category_id' => $this->category->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'cost_price' => 0.80,
            'selling_price' => 1.50,
            'remove_image' => '1',
        ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('data.image', null);

        $this->assertFalse(Storage::disk('public')->exists('products/remove.jpg'));
        $this->assertDatabaseHas('products', ['id' => $product->id, 'image' => null]);
    }

    public function test_deleting_product_cleans_up_its_managed_image(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        Storage::disk('public')->put('products/delete.jpg', 'image');
        $product = Product::create($this->productAttributes([
            'sku' => 'SKU-IMAGE-DEL', 'barcode' => null, 'stock_qty' => 0,
            'image' => 'products/delete.jpg',
        ]));

        $this->actingAs($admin)->deleteJson("/api/products/{$product->id}")
            ->assertStatus(200);

        $this->assertFalse(Storage::disk('public')->exists('products/delete.jpg'));
    }

    public function test_duplicate_sku_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Product::create($this->productAttributes([
            'name' => 'Cola',
            'sku' => 'SKU-DUP',
            'barcode' => null,
        ]));

        $this->actingAs($admin)
            ->postJson('/api/products', $this->productAttributes([
                'name' => 'Cola 2',
                'sku' => 'SKU-DUP',
                'barcode' => null,
                'selling_price' => 2.00,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sku']);
    }

    public function test_cashier_cannot_create_product(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($cashier)
            ->postJson('/api/products', $this->productAttributes())
            ->assertStatus(403);
    }

    public function test_cashier_can_view_products(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        Product::create($this->productAttributes([
            'name' => 'Cola',
            'sku' => 'SKU-VIEW',
            'barcode' => null,
        ]));

        $this->actingAs($cashier)
            ->getJson('/api/products')
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_product_search_filters_by_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Product::create($this->productAttributes([
            'name' => 'Apple Juice',
            'sku' => 'SKU-APPLE',
            'barcode' => null,
            'selling_price' => 2.00,
        ]));
        Product::create($this->productAttributes([
            'name' => 'Orange Juice',
            'sku' => 'SKU-ORANGE',
            'barcode' => null,
            'selling_price' => 2.00,
        ]));

        $response = $this->actingAs($admin)
            ->getJson('/api/products?search=Apple')
            ->assertStatus(200);

        $this->assertCount(1, $response->json('data.data'));
        $this->assertEquals('Apple Juice', $response->json('data.data.0.name'));
    }

    public function test_manager_can_update_product(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $product = Product::create($this->productAttributes([
            'name' => 'Cola',
            'sku' => 'SKU-UPD',
            'barcode' => null,
        ]));

        $this->actingAs($manager)
            ->putJson("/api/products/{$product->id}", [
                'category_id' => $this->category->id,
                'name' => 'Cola Large',
                'sku' => 'SKU-UPD',
                'cost_price' => 0.80,
                'selling_price' => 1.80,
                'status' => false,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Cola Large')
            ->assertJsonPath('data.status', false);
    }

    public function test_admin_can_delete_empty_product(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = Product::create($this->productAttributes([
            'sku' => 'SKU-DEL',
            'barcode' => null,
            'stock_qty' => 0,
        ]));

        $this->actingAs($admin)
            ->deleteJson("/api/products/{$product->id}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }
}
