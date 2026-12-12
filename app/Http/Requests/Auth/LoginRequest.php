<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string'],
        ];
    }
     public function messages(): array
    {
        return [
            'identifier.required' => 'Enter your username or staff ID.',
            'password.required' => 'Enter your password.',
        ];
    }
}
