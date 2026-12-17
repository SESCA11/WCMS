<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->string('cs_status')->nullable()->index();
            $table->string('vm_status')->nullable()->index();
            $table->string('threepl_status')->nullable()->index();
            $table->text('threepl_status_reason')->nullable();
        });

        Schema::create('complaint_role_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 20);
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->index(['complaint_id', 'role', 'created_at'], 'role_status_history_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_role_status_histories');
        Schema::table('complaints', function (Blueprint $table): void {
            $table->dropIndex(['cs_status']);
            $table->dropIndex(['vm_status']);
            $table->dropIndex(['threepl_status']);
            $table->dropColumn(['cs_status', 'vm_status', 'threepl_status', 'threepl_status_reason']);
        });
    }
};
