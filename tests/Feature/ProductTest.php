<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_admin_can_create_product(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->postJson('/api/products', $this->productAttributes());

        $response->assertStatus(201)
            ->assertJsonPath('data.sku', 'SKU-COLA-500');

        $this->assertDatabaseHas('products', ['sku' => 'SKU-COLA-500', 'stock_qty' => 20]);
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
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Cola Large');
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
