<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\TransientToken;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
    $identifier = trim($request->identifier);

    // Find user by username, staff ID, or email address.
    $users = User::with('roleRecord')
        ->where(function ($query) use ($identifier) {
            $query->where('username', $identifier)
                ->orWhere('staff_id', $identifier)
                ->orWhere('email', $identifier);
        })
        ->limit(2)
        ->get();

    $user = $users->count() === 1
        ? $users->first()
        : null;

    // Check user and password
    if (
        !$user ||
        !Hash::check($request->password, $user->password)
    ) {
        return response()->json([
            'success' => false,
            'message' => 'Invalid username, staff ID or password.',
        ], 401);
    }

    // Check account status
    if (!$user->status) {
        return response()->json([
            'success' => false,
            'message' => 'Your account is inactive.',
        ], 403);
    }

    // Check role status
    if (!$user->roleRecord || !$user->roleRecord->status) {
        return response()->json([
            'success' => false,
            'message' => 'Account access is unavailable.',
        ], 403);
    }

    // Update last login
    $user->last_login_at = now();
    $user->save();

    // Generate token
    $token = $user->createToken('pos-api-token')
        ->plainTextToken;

    return response()->json([
        'success' => true,
        'message' => 'Login successful',
        'data' => [
            'user' => array_merge(
                $user->toArray(),
                ['role' => $user->role]
            ),
            'token' => $token,
        ],
    ]);

    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token && ! $token instanceof TransientToken) {
            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logout successful',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $request->user(),
        ]);
    }
}
