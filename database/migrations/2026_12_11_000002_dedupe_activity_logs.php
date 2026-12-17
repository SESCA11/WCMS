<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Keep the earliest row for exact duplicate events created within five
        // seconds. Events with a different actor/action/details are untouched.
        $kept = [];
        DB::table('activity_logs')->orderBy('id')->chunkById(500, function ($rows) use (&$kept): void {
            foreach ($rows as $row) {
                if (! $row->complaint_id || ! $row->user_id) continue;
                $key = implode('|', [(int) $row->complaint_id, (int) $row->user_id, (string) $row->action, (string) $row->details]);
                $timestamp = strtotime((string) $row->created_at);
                if (isset($kept[$key]) && abs($timestamp - $kept[$key]['timestamp']) <= 5) {
                    DB::table('activity_logs')->where('id', $row->id)->delete();
                    continue;
                }
                $kept[$key] = ['timestamp' => $timestamp, 'id' => $row->id];
            }
        });
    }

    public function down(): void
    {
        // Historical deduplication is intentionally irreversible; no data is
        // recreated during rollback.
    }
};
