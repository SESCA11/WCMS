<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('customer_follow_ups', function (Blueprint $table): void {
            $table->foreignId('assigned_cs_id')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->foreignId('cs_assigned_by_vm_id')->nullable()->after('assigned_cs_id')->constrained('users')->nullOnDelete();
            $table->timestamp('cs_assigned_at')->nullable()->after('cs_assigned_by_vm_id');
            $table->foreignId('result_forwarded_by_vm_id')->nullable()->after('sent_to_vendor_at')->constrained('users')->nullOnDelete();
            $table->index(['assigned_cs_id', 'cs_assigned_at', 'follow_up_status'], 'customer_followups_cs_queue_index');
        });
    }

    public function down(): void
    {
        Schema::table('customer_follow_ups', function (Blueprint $table): void {
            $table->dropIndex('customer_followups_cs_queue_index');
            $table->dropForeign(['assigned_cs_id']);
            $table->dropForeign(['cs_assigned_by_vm_id']);
            $table->dropForeign(['result_forwarded_by_vm_id']);
            $table->dropColumn(['assigned_cs_id', 'cs_assigned_by_vm_id', 'cs_assigned_at', 'result_forwarded_by_vm_id']);
        });
    }
};
