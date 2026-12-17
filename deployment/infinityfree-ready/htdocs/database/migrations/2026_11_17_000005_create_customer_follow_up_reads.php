<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('customer_follow_up_reads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('follow_up_id')->constrained('customer_follow_ups')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->timestamps();
            $table->unique(['follow_up_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_follow_up_reads');
    }
};
