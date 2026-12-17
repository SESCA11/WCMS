<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('users',fn(Blueprint $t)=>$t->boolean('active')->default(true)->index());
  Schema::table('complaints',function(Blueprint $t){$t->string('third_party_waybill')->nullable()->index();$t->text('complaint_location')->nullable();$t->text('handling_instruction')->nullable();$t->boolean('follow_up_required')->default(false);$t->dateTime('accepted_at')->nullable();$t->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();$t->dateTime('submitted_at')->nullable();$t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();$t->string('sla_status')->default('On Track')->index();});
  Schema::create('complaint_categories',function(Blueprint $t){$t->id();$t->string('name')->unique();$t->integer('default_sla_hours')->default(24);$t->boolean('evidence_required')->default(true);$t->boolean('active')->default(true);$t->timestamps();});
  Schema::create('complaint_assignments',function(Blueprint $t){$t->id();$t->foreignId('complaint_id')->constrained()->cascadeOnDelete();$t->foreignId('vendor_id')->constrained();$t->foreignId('assigned_by')->constrained('users');$t->text('instruction');$t->dateTime('assigned_at');$t->dateTime('deadline');$t->timestamps();});
  Schema::create('complaint_handlings',function(Blueprint $t){$t->id();$t->foreignId('complaint_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->constrained();$t->integer('version')->default(1);$t->text('investigation');$t->text('action');$t->text('obstacle')->nullable();$t->string('status');$t->dateTime('submitted_at')->nullable();$t->timestamps();});
  Schema::create('complaint_closures',function(Blueprint $t){$t->id();$t->foreignId('complaint_id')->unique()->constrained()->cascadeOnDelete();$t->foreignId('closed_by')->constrained('users');$t->text('evaluation');$t->text('closing_note');$t->dateTime('closed_at');$t->timestamps();});
  Schema::create('sla_configurations',function(Blueprint $t){$t->id();$t->string('priority')->unique();$t->integer('hours');$t->integer('warning_hours')->default(4);$t->boolean('active')->default(true);$t->timestamps();});
  Schema::create('notifications',function(Blueprint $t){$t->uuid('id')->primary();$t->string('type');$t->morphs('notifiable');$t->text('data');$t->timestamp('read_at')->nullable();$t->timestamps();});
 }
 public function down(): void {foreach(['notifications','sla_configurations','complaint_closures','complaint_handlings','complaint_assignments','complaint_categories'] as $x)Schema::dropIfExists($x);Schema::table('complaints',function(Blueprint $t){foreach(['third_party_waybill','complaint_location','handling_instruction','follow_up_required','accepted_at','accepted_by','submitted_at','submitted_by','sla_status'] as $c)$t->dropColumn($c);});Schema::table('users',fn(Blueprint $t)=>$t->dropColumn('active'));}
};
