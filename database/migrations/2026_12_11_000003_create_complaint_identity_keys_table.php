<?php

use App\Services\ComplaintIdentityService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_identity_keys', function (Blueprint $table): void {
            $table->id();
            $table->string('waybill_key', 100);
            $table->string('category_key', 150);
            $table->foreignId('complaint_id')->nullable()->constrained('complaints')->nullOnDelete();
            $table->timestamps();
            $table->unique(['waybill_key', 'category_key']);
        });

        // Backfill only the first legacy record. No ticket is deleted or edited.
        DB::table('complaints')->orderBy('id')->get(['id', 'waybill_no', 'category'])->each(function ($complaint): void {
            $waybill = ComplaintIdentityService::normalizeWaybill($complaint->waybill_no);
            $category = ComplaintIdentityService::normalizeCategory($complaint->category);
            if ($waybill === '' || $category === '') return;
            DB::table('complaint_identity_keys')->insertOrIgnore([
                'waybill_key' => $waybill,
                'category_key' => $category,
                'complaint_id' => $complaint->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_identity_keys');
    }
};
