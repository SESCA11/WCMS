<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('complaint_handlings', function (Blueprint $table): void {
            if (! Schema::hasColumn('complaint_handlings', 'handling_note')) {
                $table->text('handling_note')->nullable();
            }
            if (! Schema::hasColumn('complaint_handlings', 'reviewed_by')) $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            if (! Schema::hasColumn('complaint_handlings', 'reviewed_at')) $table->dateTime('reviewed_at')->nullable();
            if (! Schema::hasColumn('complaint_handlings', 'review_status')) $table->string('review_status')->nullable();
            if (! Schema::hasColumn('complaint_handlings', 'revision_reason')) $table->text('revision_reason')->nullable();
        });

        Schema::table('evidences', function (Blueprint $table): void {
            if (! Schema::hasColumn('evidences', 'handling_id')) {
                $table->foreignId('handling_id')->nullable()->after('assignment_id')->constrained('complaint_handlings')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('evidences', function (Blueprint $table): void {
            if (Schema::hasColumn('evidences', 'handling_id')) {
                $table->dropConstrainedForeignId('handling_id');
            }
        });
        Schema::table('complaint_handlings', function (Blueprint $table): void {
            foreach (['reviewed_by', 'reviewed_at', 'review_status', 'revision_reason'] as $column) {
                if (! Schema::hasColumn('complaint_handlings', $column)) continue;
                if ($column === 'reviewed_by') $table->dropConstrainedForeignId($column);
                else $table->dropColumn($column);
            }
            if (Schema::hasColumn('complaint_handlings', 'handling_note')) {
                $table->dropColumn('handling_note');
            }
        });
    }
};
