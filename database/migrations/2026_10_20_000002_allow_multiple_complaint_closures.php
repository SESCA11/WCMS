<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('complaint_closures', function (Blueprint $table): void {
            // Keep a supporting FK index in place while removing the original unique index.
            $table->index('complaint_id', 'complaint_closures_complaint_id_index');
            $table->dropUnique('complaint_closures_complaint_id_unique');
            $table->index(['complaint_id', 'closed_at'], 'complaint_closures_complaint_closed_index');
        });
    }

    public function down(): void
    {
        Schema::table('complaint_closures', function (Blueprint $table): void {
            $table->dropIndex('complaint_closures_complaint_closed_index');
            $table->unique('complaint_id');
            $table->dropIndex('complaint_closures_complaint_id_index');
        });
    }
};
