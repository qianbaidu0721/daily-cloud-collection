<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clouds', function (Blueprint $table) {
            $table->string('public_caption', 160)->nullable();
            $table->unsignedTinyInteger('public_mood')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clouds', function (Blueprint $table) {
            $table->dropColumn(['public_caption', 'public_mood']);
        });
    }
};
