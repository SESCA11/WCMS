<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->text('origin_address')->nullable();
            $table->string('origin_district')->nullable();
            $table->string('origin_village')->nullable();
            $table->string('origin_postal_code', 20)->nullable();
            $table->text('origin_detail')->nullable();
            $table->text('destination_address')->nullable();
            $table->string('destination_city')->nullable();
            $table->string('destination_district')->nullable();
            $table->string('destination_village')->nullable();
            $table->string('destination_postal_code', 20)->nullable();
            $table->text('destination_detail')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->dropColumn([
                'origin_address', 'origin_district', 'origin_village', 'origin_postal_code', 'origin_detail',
                'destination_address', 'destination_city', 'destination_district', 'destination_village',
                'destination_postal_code', 'destination_detail',
            ]);
        });
    }
};
