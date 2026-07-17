<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clouds', function (Blueprint $table) {
            $table->string('cloud_type_source', 16)->nullable()->after('cloud_type');
            $table->decimal('cloud_type_confidence', 5, 4)->nullable()->after('cloud_type_source');
        });
    }

    public function down(): void
    {
        Schema::table('clouds', function (Blueprint $table) {
            $table->dropColumn(['cloud_type_source', 'cloud_type_confidence']);
        });
    }
};
