<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('complaint_handlings', 'vendor_id')) {
            Schema::table('complaint_handlings', function (Blueprint $table): void {
                $table->foreignId('vendor_id')->nullable()->after('complaint_id')->constrained('vendors')->nullOnDelete();
            });
        }

        DB::table('complaint_handlings as handling')
            ->join('complaints as complaint', 'complaint.id', '=', 'handling.complaint_id')
            ->whereNull('handling.vendor_id')
            ->select(['handling.id', 'complaint.vendor_id'])
            ->orderBy('handling.id')
            ->chunk(500, function ($rows): void {
                foreach ($rows as $row) {
                    if ($row->vendor_id !== null) {
                        DB::table('complaint_handlings')->where('id', $row->id)->update(['vendor_id' => $row->vendor_id]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('complaint_handlings', 'vendor_id')) {
            Schema::table('complaint_handlings', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('vendor_id');
            });
        }
    }
};
