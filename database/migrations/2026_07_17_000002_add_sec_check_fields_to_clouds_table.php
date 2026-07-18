<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clouds', function (Blueprint $table) {
            $table->string('sec_check_status', 16)->default('skipped')->after('is_public');
            $table->string('sec_check_trace_id', 64)->nullable()->after('sec_check_status');
            $table->unsignedInteger('sec_check_label')->nullable()->after('sec_check_trace_id');

            $table->index('sec_check_trace_id');
            $table->index(['is_public', 'sec_check_status']);
        });
    }

    public function down(): void
    {
        Schema::table('clouds', function (Blueprint $table) {
            $table->dropIndex(['sec_check_trace_id']);
            $table->dropIndex(['is_public', 'sec_check_status']);
            $table->dropColumn(['sec_check_status', 'sec_check_trace_id', 'sec_check_label']);
        });
    }
};
