<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('complaints', 'reporting_vendor_id')) {
            Schema::table('complaints', function (Blueprint $table): void {
                $table->foreignId('reporting_vendor_id')->nullable()->after('vendor_id')->constrained('vendors')->nullOnDelete();
            });
        }

        DB::table('complaints')
            ->where('source', '3PL')
            ->whereNull('reporting_vendor_id')
            ->whereNotNull('vendor_id')
            ->update(['reporting_vendor_id' => DB::raw('vendor_id')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('complaints', 'reporting_vendor_id')) {
            Schema::table('complaints', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('reporting_vendor_id');
            });
        }
    }
};
