<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaint_handlings', function (Blueprint $table): void {
            $table->text('investigation')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('complaint_handlings', function (Blueprint $table): void {
            $table->text('investigation')->nullable(false)->change();
        });
    }
};
