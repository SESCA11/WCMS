<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaint_assignments', function (Blueprint $table): void {
            $table->string('third_party_waybill', 100)->nullable();
        });

        DB::table('complaint_assignments')->orderBy('id')->chunkById(200, function ($assignments): void {
            foreach ($assignments as $assignment) {
                $waybill = DB::table('complaints')->where('id', $assignment->complaint_id)->value('third_party_waybill');
                if (filled($waybill)) {
                    DB::table('complaint_assignments')->where('id', $assignment->id)->update(['third_party_waybill' => $waybill]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('complaint_assignments', function (Blueprint $table): void {
            $table->dropColumn('third_party_waybill');
        });
    }
};
