<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordRecoveryController extends Controller
{
    private const CODE_LIFETIME_MINUTES = 10;

    public function sendCode(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:150']]);
        $email = strtolower(trim($data['email']));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->where('status', true)->first();

        if ($user) {
            $code = (string) random_int(100000, 999999);
            DB::table('password_recovery_codes')->updateOrInsert(
                ['email' => $email],
                [
                    'code_hash' => Hash::make($code),
                    'reset_token_hash' => null,
                    'expires_at' => now()->addMinutes(self::CODE_LIFETIME_MINUTES),
                    'verified_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            Mail::raw("Your POS password reset code is {$code}. It expires in 10 minutes.", function ($message) use ($email) {
                $message->to($email)->subject('POS password reset code');
            });
        }

        return response()->json([
            'success' => true,
            'message' => 'If an active account exists for that email, a verification code has been sent.',
        ]);
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'code' => ['required', 'digits:6'],
        ]);
        $email = strtolower(trim($data['email']));
        $record = DB::table('password_recovery_codes')->where('email', $email)->first();

        if (!$record || now()->greaterThan($record->expires_at) || !Hash::check($data['code'], $record->code_hash)) {
            throw ValidationException::withMessages(['code' => ['The code is invalid or expired. Request a new code and try again.']]);
        }

        $token = Str::random(64);
        DB::table('password_recovery_codes')->where('email', $email)->update([
            'reset_token_hash' => Hash::make($token),
            'verified_at' => now(),
            'expires_at' => now()->addMinutes(self::CODE_LIFETIME_MINUTES),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'data' => ['reset_token' => $token]]);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'reset_token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'min:8', 'regex:/[0-9]/', 'confirmed'],
        ]);
        $email = strtolower(trim($data['email']));

        DB::transaction(function () use ($data, $email) {
            $record = DB::table('password_recovery_codes')->where('email', $email)->lockForUpdate()->first();

            if (!$record || !$record->verified_at || !$record->reset_token_hash || now()->greaterThan($record->expires_at) || !Hash::check($data['reset_token'], $record->reset_token_hash)) {
                throw ValidationException::withMessages(['reset_token' => ['The password reset session is invalid or expired. Request a new code.']]);
            }

            $user = User::whereRaw('LOWER(email) = ?', [$email])->where('status', true)->first();
            if (!$user) {
                throw ValidationException::withMessages(['email' => ['This account is unavailable.']]);
            }

            $user->password = Hash::make($data['password']);
            $user->save();
            $user->tokens()->delete();
            DB::table('password_recovery_codes')->where('email', $email)->delete();
        });

        return response()->json(['success' => true, 'message' => 'Password reset successfully.']);
    }
}
