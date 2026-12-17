<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('customer_follow_ups', function (Blueprint $table): void {
            $table->string('follow_up_source', 10)->nullable()->after('issue_type')->index();
        });
        DB::table('customer_follow_ups')
            ->whereNull('parent_follow_up_id')
            ->where('method', 'Permintaan 3PL')
            ->whereNotNull('issue_type')
            ->update(['follow_up_source' => '3PL']);
    }

    public function down(): void
    {
        Schema::table('customer_follow_ups', function (Blueprint $table): void {
            $table->dropColumn('follow_up_source');
        });
    }
};
