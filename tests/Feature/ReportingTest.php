<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportingTest extends TestCase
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

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function cashier(): User
    {
        return User::factory()->create(['role' => 'cashier']);
    }

    private function checkout(User $cashier, int $quantity = 2): int
    {
        $response = $this->actingAs($cashier)->postJson('/api/sales', [
            'items' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
            'payment_method' => 'CASH',
            'cash_received' => 20.00,
        ])->assertStatus(201);

        return $response->json('data.id');
    }

    public function test_dashboard_returns_summary(): void
    {
        $cashier = $this->cashier();
        $this->checkout($cashier);

        $response = $this->actingAs($cashier)
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertEquals(1, $response->json('data.today.sales_count'));
        $this->assertEquals(3, $response->json('data.today.revenue'));
        $this->assertEquals(1, $response->json('data.totals.products'));
    }

    public function test_inventory_adjust_and_movement_history(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/inventory/adjust', [
            'product_id' => $this->product->id,
            'quantity' => 5,
            'reason' => 'Stock count correction',
        ])->assertStatus(201);

        $this->assertEquals(15, $this->product->fresh()->stock_qty);

        $response = $this->actingAs($admin)
            ->getJson('/api/inventory/movements?type=ADJUSTMENT')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertEquals('ADJUSTMENT', $response->json('data.data.0.movement_type'));
        $this->assertEquals(10, $response->json('data.data.0.stock_before'));
        $this->assertEquals(15, $response->json('data.data.0.stock_after'));
        $this->assertEquals('Stock count correction', $response->json('data.data.0.reason'));
    }

    public function test_reports_return_sales_data(): void
    {
        $admin = $this->admin();
        $cashier = $this->cashier();
        $this->checkout($cashier);

        $daily = $this->actingAs($admin)
            ->getJson('/api/reports/daily-sales')
            ->assertStatus(200);

        $this->assertEquals(1, $daily->json('data.summary.sales_count'));
        $this->assertEquals(3, $daily->json('data.summary.revenue'));

        $revenue = $this->actingAs($admin)
            ->getJson('/api/reports/revenue?days=7')
            ->assertStatus(200);

        $this->assertEquals(3, $revenue->json('data.total_revenue'));

        $top = $this->actingAs($admin)
            ->getJson('/api/reports/top-products')
            ->assertStatus(200);

        $this->assertEquals('SKU-COLA-500', $top->json('data.0.product_sku'));
        $this->assertEquals(2, $top->json('data.0.total_quantity'));
        $this->assertEquals(3, $top->json('data.0.total_revenue'));

        $cashierSales = $this->actingAs($admin)
            ->getJson('/api/reports/cashier-sales')
            ->assertStatus(200);

        $this->assertEquals(1, $cashierSales->json('data.rows.0.sales_count'));
        $this->assertNotEmpty($cashierSales->json('data.rows.0.cashier_name'));
    }

    public function test_payments_index_and_receipt(): void
    {
        $cashier = $this->cashier();
        $saleId = $this->checkout($cashier);

        $payments = $this->actingAs($cashier)
            ->getJson('/api/payments?method=CASH')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertEquals('PAID', $payments->json('data.data.0.payment.payment_status'));

        $receipt = $this->actingAs($cashier)
            ->getJson("/api/payments/receipt/{$saleId}")
            ->assertStatus(200);

        $this->assertEquals(3, $receipt->json('data.totals.total'));
        $this->assertEquals('CASH', $receipt->json('data.payment.method'));
        $this->assertEquals(17, $receipt->json('data.payment.change'));
    }

    public function test_settings_can_be_read_and_updated(): void
    {
        $admin = $this->admin();

        $settings = $this->actingAs($admin)
            ->getJson('/api/settings')
            ->assertStatus(200);

        $this->assertEquals('USD', $settings->json('data.currency'));

        $updated = $this->actingAs($admin)
            ->putJson('/api/settings', [
                'settings' => [
                    'store_name' => 'My Store',
                    'tax_enabled' => true,
                    'tax_rate' => 10,
                ],
            ])
            ->assertStatus(200);

        $this->assertEquals('My Store', $updated->json('data.store_name'));
        $this->assertTrue($updated->json('data.tax_enabled'));
        $this->assertEquals(10, $updated->json('data.tax_rate'));
    }

    public function test_tax_rate_applies_to_checkout(): void
    {
        $admin = $this->admin();
        $cashier = $this->cashier();

        $this->actingAs($admin)->putJson('/api/settings', [
            'settings' => ['tax_enabled' => true, 'tax_rate' => 10],
        ])->assertStatus(200);

        $sale = $this->actingAs($cashier)->postJson('/api/sales', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payment_method' => 'CASH',
            'cash_received' => 20.00,
        ])->assertStatus(201);

        $this->assertEquals(3, $sale->json('data.subtotal'));
        $this->assertEquals(0.3, $sale->json('data.tax_amount'));
        $this->assertEquals(3.3, $sale->json('data.grand_total'));
        $this->assertEquals(3.3, $sale->json('data.payment.amount_paid'));
    }

    public function test_admin_can_list_and_create_users(): void
    {
        $admin = $this->admin();
        $roleId = Role::firstWhere('code', 'cashier')->id;

        $this->actingAs($admin)
            ->getJson('/api/users')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->actingAs($admin)->postJson('/api/users', [
            'role_id' => $roleId,
            'staff_id' => 'STF-9001',
            'full_name' => 'New Cashier',
            'username' => 'new.cashier',
            'email' => 'new.cashier@pos.test',
            'password' => 'secret123',
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.full_name', 'New Cashier')
            ->assertJsonPath('data.role_record.code', 'cashier');

        $this->assertDatabaseHas('users', ['staff_id' => 'STF-9001', 'status' => true]);
    }
}
