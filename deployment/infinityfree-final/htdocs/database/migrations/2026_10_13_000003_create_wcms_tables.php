<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('role')->default('cs')->index();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('complaints', function (Blueprint $table): void {
            $table->id();
            $table->string('ticket_no')->unique();
            $table->string('waybill_no')->nullable()->index();
            $table->string('agent_name')->nullable();
            $table->string('agent_id')->nullable();
            $table->string('agent_city')->nullable();
            $table->string('origin_city')->nullable();
            $table->string('destination')->nullable();
            $table->date('waybill_date')->nullable();
            $table->string('office_code')->nullable();
            $table->string('last_status')->nullable();
            $table->string('category');
            $table->text('description');
            $table->string('source')->default('CS');
            $table->string('status')->default('New')->index();
            $table->string('priority')->nullable();
            $table->dateTime('sla_deadline')->nullable()->index();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('verification_note')->nullable();
            $table->text('handling_result')->nullable();
            $table->text('handling_action')->nullable();
            $table->text('review_note')->nullable();
            $table->text('follow_up_result')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('evidences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('path');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evidences');
        Schema::dropIfExists('status_histories');
        Schema::dropIfExists('complaints');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('vendor_id');
            $table->dropColumn('role');
        });
        Schema::dropIfExists('vendors');
    }
};
