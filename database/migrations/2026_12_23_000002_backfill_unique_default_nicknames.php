<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->where(function (Builder $query): void {
                $query->whereNull('nickname')->orWhere('nickname', '云朵旅人');
            })
            ->orderBy('id')
            ->eachById(function (object $user): void {
                DB::table('users')->where('id', $user->id)->update([
                    'nickname' => '云朵旅人'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT),
                ]);
            });
    }

    public function down(): void
    {
        // Default nicknames are user-visible data. Keep them on rollback.
    }
};
