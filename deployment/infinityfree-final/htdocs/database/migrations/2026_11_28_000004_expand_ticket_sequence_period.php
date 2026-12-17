<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ticket_number_sequences')) {
            return;
        }

        Schema::table('ticket_number_sequences', function (Blueprint $table): void {
            $table->string('period', 20)->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ticket_number_sequences')) {
            return;
        }

        Schema::table('ticket_number_sequences', function (Blueprint $table): void {
            $table->string('period', 7)->change();
        });
    }
};
