<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('threepl_complaint_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->unique()->constrained('complaints')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('issue_type')->nullable();
            $table->string('vendor_waybill')->nullable();
            $table->text('details')->nullable();
            $table->timestamps();
            $table->index(['vendor_id', 'created_by']);
        });

        DB::table('complaints')
            ->where('source', '3PL')
            ->whereNotNull('vendor_id')
            ->whereNotNull('created_by')
            ->orderBy('id')
            ->chunkById(200, function ($tickets): void {
                foreach ($tickets as $ticket) {
                    DB::table('threepl_complaint_details')->insertOrIgnore([
                        'complaint_id' => $ticket->id,
                        'vendor_id' => $ticket->vendor_id,
                        'created_by' => $ticket->created_by,
                        'issue_type' => $ticket->category,
                        'vendor_waybill' => $ticket->third_party_waybill,
                        'details' => $ticket->description,
                        'created_at' => $ticket->created_at,
                        'updated_at' => $ticket->updated_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('threepl_complaint_details');
    }
};
