<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('complaint_handlings', 'input_method')) {
            Schema::table('complaint_handlings', function (Blueprint $table): void {
                $table->string('input_method', 20)->nullable()->after('handling_note');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('complaint_handlings', 'input_method')) {
            Schema::table('complaint_handlings', function (Blueprint $table): void {
                $table->dropColumn('input_method');
            });
        }
    }
};
