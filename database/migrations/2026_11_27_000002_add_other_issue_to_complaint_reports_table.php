<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaint_reports', function (Blueprint $table): void {
            $table->string('other_issue', 500)->nullable()->after('issue_type');
        });
    }

    public function down(): void
    {
        Schema::table('complaint_reports', function (Blueprint $table): void {
            $table->dropColumn('other_issue');
        });
    }
};
