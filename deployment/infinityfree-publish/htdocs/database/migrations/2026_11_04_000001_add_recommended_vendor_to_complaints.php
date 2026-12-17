<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->foreignId('recommended_vendor_id')->nullable()->after('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->dateTime('recommended_vendor_selected_at')->nullable()->after('recommended_vendor_id');
        });
    }

    public function down(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('recommended_vendor_id');
            $table->dropColumn('recommended_vendor_selected_at');
        });
    }
};
