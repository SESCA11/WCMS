<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->nullable()->constrained('complaints')->nullOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->string('event', 120);
            $table->string('activity_key', 64);
            $table->timestamps();
            $table->unique(['recipient_id', 'complaint_id', 'event', 'activity_key'], 'complaint_notification_delivery_unique');
            $table->index(['complaint_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_notification_deliveries');
    }
};
