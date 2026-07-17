<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CloudClassifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'image' => ['required', 'file', 'mimes:jpeg,jpg,png', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.required' => '请上传云朵图片',
            'image.file' => '图片格式无效',
            'image.mimes' => '图片格式不支持，仅支持 jpeg、jpg、png',
            'image.max' => '图片大小不能超过 5MB',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $errors = $validator->errors();
        $code = 40000;
        $msg = $errors->first();

        if ($errors->has('image')) {
            $imageError = $errors->first('image');
            if (str_contains($imageError, '5MB') || str_contains($imageError, 'max')) {
                $code = 4003;
            } elseif (str_contains($imageError, '格式') || str_contains($imageError, 'mimes')) {
                $code = 4002;
            }
            $msg = $imageError;
        }

        throw new HttpResponseException(response()->json([
            'code' => $code,
            'msg' => $msg,
            'data' => null,
        ], 422));
    }
}
