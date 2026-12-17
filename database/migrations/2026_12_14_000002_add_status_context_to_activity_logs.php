<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->string('from_status')->nullable()->after('action');
            $table->string('to_status')->nullable()->after('from_status');
            $table->string('activity_key', 64)->nullable()->after('to_status');
            $table->index(['complaint_id', 'activity_key']);
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->dropIndex('activity_logs_complaint_id_activity_key_index');
            $table->dropColumn(['from_status', 'to_status', 'activity_key']);
        });
    }
};
