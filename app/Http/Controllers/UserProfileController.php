<?php

namespace App\Http\Controllers;

use App\Http\Concerns\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class UserProfileController extends Controller
{
    use ApiResponse;

    public function show(Request $request): JsonResponse
    {
        return $this->success($this->formatUser($request->user()));
    }

    public function update(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nickname' => ['required', 'string', 'max:32'],
        ], [
            'nickname.required' => '请输入昵称',
            'nickname.max' => '昵称不能超过 32 个字符',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 42201, 422);
        }

        $nickname = trim($validator->validated()['nickname']);
        if ($nickname === '') {
            return $this->error('昵称不能为空', 42201, 422);
        }

        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['nickname' => $nickname])->save();

        return $this->success($this->formatUser($user->fresh()), '资料已保存');
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'avatar.required' => '请选择头像',
            'avatar.image' => '请选择有效的图片文件',
            'avatar.mimes' => '头像仅支持 JPG、PNG 或 WebP 格式',
            'avatar.max' => '头像图片不能超过 5 MB',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 42202, 422);
        }

        /** @var User $user */
        $user = $request->user();
        $path = $request->file('avatar')->storePublicly('avatars', 'public');
        if (! $path) {
            return $this->error('头像上传失败，请稍后重试', 50004, 500);
        }

        $user->forceFill(['avatar' => Storage::disk('public')->url($path)])->save();

        return $this->success($this->formatUser($user->fresh()), '头像已更新');
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'nickname' => $user->resolvedNickname(),
            'avatar' => $user->avatar,
        ];
    }
}
