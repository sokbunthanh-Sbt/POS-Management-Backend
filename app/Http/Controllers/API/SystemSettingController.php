<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SystemSettingController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => SystemSetting::current()->toArray(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.store_name' => ['sometimes', 'string', 'max:150'],
            'settings.store_logo' => ['sometimes', 'nullable', 'string', 'max:255'],
            'settings.address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'settings.phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'settings.email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'settings.currency' => ['sometimes', 'string', 'size:3', 'in:USD,KHR'],
            'settings.exchange_rate' => ['sometimes', 'numeric', 'min:1', 'max:1000000'],
            'settings.tax_enabled' => ['sometimes', 'boolean'],
            'settings.tax_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'settings.invoice_prefix' => ['sometimes', 'string', 'max:20'],
            'settings.receipt_header' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'settings.receipt_footer' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'settings.timezone' => ['sometimes', 'string', 'max:100'],
        ]);

        $settings = SystemSetting::current();
        $settings->fill($validated['settings']);
        $settings->updated_by = $request->user()->id;
        $settings->save();

        return response()->json([
            'success' => true,
            'message' => 'Settings updated successfully.',
            'data' => $settings->fresh()->toArray(),
        ]);
    }
}
