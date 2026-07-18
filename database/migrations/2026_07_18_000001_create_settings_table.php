<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->text('value')->nullable();
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        $defaultSocial = filter_var(env('FEATURE_SOCIAL_ENABLED', true), FILTER_VALIDATE_BOOLEAN);

        DB::table('settings')->insert([
            'key' => 'features.social_enabled',
            'value' => $defaultSocial ? '1' : '0',
            'description' => '广场与共享功能开关',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
