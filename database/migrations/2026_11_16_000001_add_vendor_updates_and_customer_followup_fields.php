<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('complaint_handlings', function (Blueprint $table): void {
            $table->string('progress_status')->nullable();
            $table->text('progress_note')->nullable();
        });

        Schema::table('customer_follow_ups', function (Blueprint $table): void {
            $table->string('issue_type')->nullable();
            $table->text('issue_details')->nullable();
            $table->string('follow_up_status')->nullable();
            $table->text('customer_address')->nullable();
            $table->string('customer_phone')->nullable();
            $table->text('additional_note')->nullable();
            $table->timestamp('sent_to_vendor_at')->nullable();
            $table->timestamp('vendor_read_at')->nullable();
            $table->timestamp('cs_read_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_follow_ups', function (Blueprint $table): void {
            $table->dropColumn(['issue_type', 'issue_details', 'follow_up_status', 'customer_address', 'customer_phone', 'additional_note', 'sent_to_vendor_at', 'vendor_read_at', 'cs_read_at']);
        });
        Schema::table('complaint_handlings', function (Blueprint $table): void {
            $table->dropColumn(['progress_status', 'progress_note']);
        });
    }
};
