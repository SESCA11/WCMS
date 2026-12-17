<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('complaint_handlings', function (Blueprint $table): void {
            $table->timestamp('vm_read_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('complaint_handlings', function (Blueprint $table): void {
            $table->dropIndex(['vm_read_at']);
            $table->dropColumn('vm_read_at');
        });
    }
};
