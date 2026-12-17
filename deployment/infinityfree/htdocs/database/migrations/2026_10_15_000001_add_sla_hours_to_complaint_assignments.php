<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('complaint_assignments', function (Blueprint $table): void {
            $table->unsignedInteger('sla_hours')->nullable()->after('deadline');
        });
    }

    public function down(): void
    {
        Schema::table('complaint_assignments', function (Blueprint $table): void {
            $table->dropColumn('sla_hours');
        });
    }
};
