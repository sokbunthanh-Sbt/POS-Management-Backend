<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Services\ReceiptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PaymentController extends Controller
{
    public function __construct(private ReceiptService $receiptService) {}

    public function index(Request $request): JsonResponse
    {
        $query = Sale::query()
            ->whereHas('payment')
            ->with(['payment', 'user:id,full_name'])
            ->latest();

        if ($method = $request->query('method')) {
            $query->whereHas('payment', fn ($q) => $q->where('payment_method', strtoupper($method)));
        }

        if ($from = $request->query('from')) {
            $query->where('sale_date', '>=', Carbon::parse($from)->startOfDay());
        }

        if ($to = $request->query('to')) {
            $query->where('sale_date', '<', Carbon::parse($to)->addDay()->startOfDay());
        }

        if ($request->user()->isCashier()) {
            $query->where('user_id', $request->user()->id);
        }

        $payments = $query->paginate($request->integer('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $payments,
        ]);
    }

    public function receipt(Request $request, int $saleId): JsonResponse
    {
        $sale = Sale::findOrFail($saleId);

        if ($request->user()->isCashier() && $sale->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'This action is unauthorized.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $this->receiptService->build($sale),
        ]);
    }
}
