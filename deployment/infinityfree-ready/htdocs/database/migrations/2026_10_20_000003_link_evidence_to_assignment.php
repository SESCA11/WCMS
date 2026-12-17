<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('evidences', function (Blueprint $table): void {
            $table->foreignId('assignment_id')->nullable()->after('complaint_id')->constrained('complaint_assignments')->nullOnDelete();
            $table->index(['complaint_id', 'assignment_id'], 'evidences_complaint_assignment_index');
        });

        DB::table('evidences')->orderBy('id')->chunkById(500, function ($evidences): void {
            foreach ($evidences as $evidence) {
                $assignmentId = DB::table('complaint_assignments')
                    ->where('complaint_id', $evidence->complaint_id)
                    ->where('assigned_at', '<=', $evidence->created_at)
                    ->orderByDesc('assigned_at')
                    ->orderByDesc('id')
                    ->value('id');

                if ($assignmentId) {
                    DB::table('evidences')->where('id', $evidence->id)->update(['assignment_id' => $assignmentId]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('evidences', function (Blueprint $table): void {
            $table->dropIndex('evidences_complaint_assignment_index');
            $table->dropConstrainedForeignId('assignment_id');
        });
    }
};
