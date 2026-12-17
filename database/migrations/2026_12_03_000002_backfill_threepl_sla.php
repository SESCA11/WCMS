<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('complaints')
            ->where('source', '3PL')
            ->whereNull('sla_deadline')
            ->whereNotNull('created_at')
            ->orderBy('id')
            ->chunkById(200, function ($tickets): void {
                foreach ($tickets as $ticket) {
                    DB::table('complaints')->where('id', $ticket->id)->update([
                        'sla_deadline' => date('Y-m-d H:i:s', strtotime($ticket->created_at.' +24 hours')),
                        'sla_status' => 'On Track',
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Existing SLA values are intentionally preserved; this migration is
        // a one-way repair for legacy direct 3PL tickets.
    }
};
