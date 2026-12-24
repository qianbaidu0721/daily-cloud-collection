<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = '云朵旅人';
        DB::table('users')->select('id', 'nickname')
            ->where('nickname', 'like', $prefix.'%')
            ->eachById(function (object $user) use ($prefix): void {
                $oldDefault = $prefix.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT);
                if ($user->nickname !== $oldDefault) {
                    return;
                }

                // 再次核对旧值，避免覆盖迁移期间用户刚修改的昵称。
                DB::table('users')->where('id', $user->id)->where('nickname', $oldDefault)
                    ->update(['nickname' => $prefix]);
            });
    }

    public function down(): void
    {
        // 无法区分用户主动选择的同名昵称，回滚时保留用户数据。
    }
};
