<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('customer_follow_ups', function (Blueprint $table): void {
            $table->uuid('request_submission_token')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('customer_follow_ups', function (Blueprint $table): void {
            $table->dropUnique(['request_submission_token']);
            $table->dropColumn('request_submission_token');
        });
    }
};
