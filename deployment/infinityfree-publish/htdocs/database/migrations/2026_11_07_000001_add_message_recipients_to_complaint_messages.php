<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaint_messages', function (Blueprint $table): void {
            $table->string('recipient_role', 10)->nullable()->after('internal')->index();
            $table->foreignId('recipient_user_id')->nullable()->after('recipient_role')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('complaint_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('recipient_user_id');
            $table->dropIndex(['recipient_role']);
            $table->dropColumn('recipient_role');
        });
    }
};
