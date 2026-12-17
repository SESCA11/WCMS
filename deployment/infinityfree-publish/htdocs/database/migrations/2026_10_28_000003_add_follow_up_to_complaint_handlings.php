<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaint_handlings', function (Blueprint $table): void {
            if (! Schema::hasColumn('complaint_handlings', 'follow_up')) {
                $table->text('follow_up')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('complaint_handlings', function (Blueprint $table): void {
            if (Schema::hasColumn('complaint_handlings', 'follow_up')) {
                $table->dropColumn('follow_up');
            }
        });
    }
};
