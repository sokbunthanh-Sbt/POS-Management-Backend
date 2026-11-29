<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create(['name' => 'Beverages']);
        $this->product = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Cola 500ml',
            'sku' => 'SKU-COLA-500',
            'cost_price' => 0.80,
            'selling_price' => 1.50,
            'stock_qty' => 10,
        ]);
    }

    private function cashier(): User
    {
        return User::factory()->create(['role' => 'cashier']);
    }

    private function manager(): User
    {
        return User::factory()->create(['role' => 'manager']);
    }

    public function test_cashier_can_checkout_with_sufficient_stock(): void
    {
        $cashier = $this->cashier();

        $response = $this->actingAs($cashier)->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 3],
            ],
            'payment_method' => 'CASH',
            'cash_received' => 10.00,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['invoice_no', 'grand_total', 'items', 'payment']]);

        $this->product->refresh();
        $this->assertEquals(7, $this->product->stock_qty);

        $sale = Sale::first();
        $this->assertEquals(4.50, (float) $sale->grand_total);
        $this->assertEquals(Sale::STATUS_COMPLETED, $sale->status);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->product->id,
            'movement_type' => 'OUT',
            'quantity' => -3,
            'stock_before' => 10,
            'stock_after' => 7,
        ]);

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'payment_method' => 'CASH',
            'payment_status' => 'PAID',
            'amount_paid' => 4.50,
            'cash_received' => 10.00,
            'change_amount' => 5.50,
        ]);
    }

    public function test_checkout_fails_with_insufficient_stock(): void
    {
        $cashier = $this->cashier();

        $response = $this->actingAs($cashier)->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 99],
            ],
            'payment_method' => 'CASH',
            'cash_received' => 100.00,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->product->refresh();
        $this->assertEquals(10, $this->product->stock_qty);
        $this->assertEquals(0, Sale::count());
    }

    public function test_checkout_rejects_insufficient_cash(): void
    {
        $cashier = $this->cashier();

        $this->actingAs($cashier)->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 5],
            ],
            'payment_method' => 'CASH',
            'cash_received' => 1.00,
        ])->assertStatus(422);

        $this->product->refresh();
        $this->assertEquals(10, $this->product->stock_qty);
        $this->assertEquals(0, Sale::count());
    }

    public function test_khqr_checkout_creates_pending_payment(): void
    {
        $cashier = $this->cashier();

        $response = $this->actingAs($cashier)->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2],
            ],
            'payment_method' => 'KHQR',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.status', Sale::STATUS_PENDING)
            ->assertJsonPath('data.payment.payment_status', 'PENDING')
            ->assertJsonPath('data.payment.payment_method', 'KHQR');

        $this->assertEquals(8, $this->product->fresh()->stock_qty);
    }

    public function test_manager_can_void_sale_and_stock_is_restored(): void
    {
        $cashier = $this->cashier();
        $manager = $this->manager();

        $saleResponse = $this->actingAs($cashier)->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 4],
            ],
            'payment_method' => 'CASH',
            'cash_received' => 10.00,
        ]);

        $saleResponse->assertStatus(201);
        $saleId = $saleResponse->json('data.id');
        $this->assertEquals(6, $this->product->fresh()->stock_qty);

        $this->actingAs($manager)
            ->postJson("/api/sales/{$saleId}/void", ['reason' => 'Customer requested cancellation'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', Sale::STATUS_VOIDED)
            ->assertJsonPath('data.void_reason', 'Customer requested cancellation');

        $this->assertEquals(10, $this->product->fresh()->stock_qty);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->product->id,
            'movement_type' => 'ADJUSTMENT',
            'quantity' => 4,
            'stock_before' => 6,
            'stock_after' => 10,
        ]);
    }

    public function test_cashier_cannot_void_sale(): void
    {
        $cashier = $this->cashier();

        $saleResponse = $this->actingAs($cashier)->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ],
            'payment_method' => 'CASH',
            'cash_received' => 2.00,
        ]);

        $saleId = $saleResponse->json('data.id');

        $this->actingAs($cashier)
            ->postJson("/api/sales/{$saleId}/void", ['reason' => 'Not authorized'])
            ->assertStatus(403);
    }

    public function test_cashier_only_sees_own_sales(): void
    {
        $cashier1 = $this->cashier();
        $cashier2 = $this->cashier();

        $this->actingAs($cashier1)->postJson('/api/sales', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payment_method' => 'CASH',
            'cash_received' => 2.00,
        ])->assertStatus(201);

        $this->actingAs($cashier2)->postJson('/api/sales', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payment_method' => 'CASH',
            'cash_received' => 2.00,
        ])->assertStatus(201);

        $response = $this->actingAs($cashier1)->getJson('/api/sales');
        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data.data'));
    }

    public function test_sale_items_preserve_product_history(): void
    {
        $cashier = $this->cashier();

        $response = $this->actingAs($cashier)->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2],
            ],
            'payment_method' => 'CASH',
            'cash_received' => 5.00,
        ]);

        $itemId = $response->json('data.items.0.id');
        $this->assertDatabaseHas('sale_items', [
            'id' => $itemId,
            'product_name' => 'Cola 500ml',
            'product_sku' => 'SKU-COLA-500',
            'unit_price' => 1.50,
            'unit_cost' => 0.80,
            'quantity' => 2,
            'line_total' => 3.00,
        ]);
    }
}
