<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('report_no')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->cascadeOnDelete();
            $table->string('waybill_no')->index();
            $table->string('vendor_waybill')->index();
            $table->string('issue_type');
            $table->text('details');
            $table->string('evidence_path')->nullable();
            $table->string('evidence_original_name')->nullable();
            $table->string('evidence_mime')->nullable();
            $table->unsignedBigInteger('evidence_size')->nullable();
            $table->string('recipient_role', 10)->index();
            $table->string('status')->default('New')->index();
            $table->dateTime('submitted_at')->index();
            $table->string('dedupe_hash', 64)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_reports');
    }
};
