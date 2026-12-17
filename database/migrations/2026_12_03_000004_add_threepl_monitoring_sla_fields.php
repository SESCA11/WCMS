<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->dateTime('sla_started_at')->nullable()->after('sla_deadline');
            $table->json('sla_history')->nullable()->after('sla_started_at');
        });
        DB::table('complaints')->where('source', '3PL')->whereNull('sla_started_at')->update(['sla_started_at' => DB::raw('created_at')]);
        $deadlineExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "datetime(created_at, '+48 hours')"
            : 'DATE_ADD(created_at, INTERVAL 48 HOUR)';
        DB::table('complaints')->where('source', '3PL')->whereNotIn('status', ['Closed', 'Rejected'])->update(['sla_deadline' => DB::raw($deadlineExpression), 'sla_status' => 'On Track']);
    }

    public function down(): void
    {
        Schema::table('complaints', function (Blueprint $table): void { $table->dropColumn(['sla_started_at', 'sla_history']); });
    }
};
