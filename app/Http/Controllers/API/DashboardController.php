<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $today = today();

        $salesQuery = Sale::query()->where('status', Sale::STATUS_COMPLETED);

        if ($user->isCashier()) {
            $salesQuery->where('user_id', $user->id);
        }

        $todaySales = (clone $salesQuery)->whereDate('sale_date', $today);

        $data = [
            'today' => [
                'sales_count' => (clone $todaySales)->count(),
                'revenue' => (clone $todaySales)->sum('grand_total'),
            ],
            'totals' => [
                'sales_count' => (clone $salesQuery)->count(),
                'revenue' => (clone $salesQuery)->sum('grand_total'),
                'products' => Product::count(),
                'categories' => Category::count(),
                'users' => User::count(),
            ],
            'low_stock_products' => Product::query()
                ->lowStock()
                ->orderBy('stock_qty')
                ->limit(10)
                ->get(['id', 'name', 'sku', 'stock_qty', 'min_stock_qty']),
            'recent_sales' => (clone $salesQuery)
                ->with('user:id,full_name')
                ->latest()
                ->limit(5)
                ->get(['id', 'invoice_no', 'grand_total', 'status', 'user_id', 'sale_date', 'created_at']),
        ];

        if ($user->isAdmin() || $user->isManager()) {
            $data['totals']['inventory_value'] = DB::table('products')
                ->selectRaw('COALESCE(SUM(cost_price * stock_qty), 0) as value')
                ->value('value');
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }
}
