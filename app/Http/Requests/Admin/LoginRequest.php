<?php

namespace App\Http\Requests\Admin;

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
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => '请输入账号',
            'email.string' => '账号格式不正确',
            'email.max' => '账号长度不能超过 255 个字符',
            'password.required' => '请输入密码',
            'password.min' => '密码至少 6 位',
        ];
    }
}
