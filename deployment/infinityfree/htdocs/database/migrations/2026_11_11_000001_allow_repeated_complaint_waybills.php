<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ticket number remains the only complaint-level unique identifier.
        $existingIndexes = collect(Schema::getIndexes('complaints'))->pluck('name')->all();
        Schema::table('complaints', function (Blueprint $table) use ($existingIndexes): void {
            foreach (['waybill_no_unique', 'complaints_waybill_no_unique', 'third_party_waybill_unique', 'complaints_third_party_waybill_unique'] as $index) {
                if (in_array($index, $existingIndexes, true)) {
                    $table->dropUnique($index);
                }
            }
        });
    }

    public function down(): void
    {
        // Reintroducing uniqueness would violate the complaint identity contract.
    }
};
