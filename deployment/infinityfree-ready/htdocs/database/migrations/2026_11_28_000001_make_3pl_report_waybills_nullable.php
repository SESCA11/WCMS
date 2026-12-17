<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaint_reports', function (Blueprint $table): void {
            $table->string('waybill_no')->nullable()->change();
            $table->string('vendor_waybill')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('complaint_reports', function (Blueprint $table): void {
            $table->string('waybill_no')->nullable(false)->change();
            $table->string('vendor_waybill')->nullable(false)->change();
        });
    }
};
