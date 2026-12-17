<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('complaints')) {
            return;
        }

        $expression = DB::getDriverName() === 'sqlite'
            ? "datetime(created_at, '+24 hours')"
            : 'DATE_ADD(created_at, INTERVAL 24 HOUR)';

        DB::table('complaints')
            ->where('source', '3PL')
            ->whereNotIn('status', ['Closed', 'Rejected'])
            ->update([
                'sla_started_at' => DB::raw('created_at'),
                'sla_deadline' => DB::raw($expression),
                'sla_status' => 'On Track',
            ]);
    }

    public function down(): void
    {
        // Operational SLA history must not be rewritten on rollback.
    }
};
