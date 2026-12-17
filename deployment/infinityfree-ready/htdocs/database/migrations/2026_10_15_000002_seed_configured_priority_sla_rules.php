<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $now = now();
        foreach ([
            ['priority' => 'Low', 'hours' => 72, 'warning_hours' => 4],
            ['priority' => 'Medium', 'hours' => 48, 'warning_hours' => 4],
            ['priority' => 'High', 'hours' => 24, 'warning_hours' => 4],
            ['priority' => 'Critical', 'hours' => 8, 'warning_hours' => 4],
        ] as $rule) {
            DB::table('sla_configurations')->insertOrIgnore($rule + [
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Keep configured business rules when rolling back unrelated app changes.
    }
};
