<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('customer_follow_ups', function (Blueprint $table): void {
            $table->foreignId('parent_follow_up_id')->nullable()->after('complaint_id')->constrained('customer_follow_ups')->cascadeOnDelete();
            $table->uuid('submission_token')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('customer_follow_ups', function (Blueprint $table): void {
            $table->dropForeign(['parent_follow_up_id']);
            $table->dropUnique(['submission_token']);
            $table->dropColumn(['parent_follow_up_id', 'submission_token']);
        });
    }
};
