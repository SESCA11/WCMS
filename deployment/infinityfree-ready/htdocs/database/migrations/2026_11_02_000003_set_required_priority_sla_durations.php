<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (['Low' => 120, 'Medium' => 96, 'High' => 72, 'Critical' => 24] as $priority => $hours) {
            DB::table('sla_configurations')->updateOrInsert(
                ['priority' => $priority],
                ['hours' => $hours, 'warning_hours' => 4, 'active' => true, 'updated_at' => $now, 'created_at' => $now],
            );
        }
    }

    public function down(): void
    {
        // Keep SLA configuration records; assignment history depends on their snapshots.
    }
};
