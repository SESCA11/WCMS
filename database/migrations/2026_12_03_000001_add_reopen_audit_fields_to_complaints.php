<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->string('reopen_original_category')->nullable()->after('closed_at');
            $table->string('reopen_follow_up_category')->nullable()->after('reopen_original_category');
            $table->string('reopen_previous_status')->nullable()->after('reopen_follow_up_category');
            $table->foreignId('reopened_by')->nullable()->after('reopen_previous_status')->constrained('users')->nullOnDelete();
            $table->dateTime('reopened_at')->nullable()->after('reopened_by');
        });
    }

    public function down(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->dropForeign(['reopened_by']);
            $table->dropColumn([
                'reopen_original_category',
                'reopen_follow_up_category',
                'reopen_previous_status',
                'reopened_by',
                'reopened_at',
            ]);
        });
    }
};
