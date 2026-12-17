<?php

namespace Tests\Feature;

use App\Models\Closure;
use App\Models\Complaint;
use App\Models\User;
use App\Models\Vendor;
use App\Models\ThreeplComplaint;
use App\Models\FollowUp;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkflowRevisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_threepl_vm_actions_keep_new_status_and_reuse_the_same_ticket(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl']);
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX-ACTION', 'active' => true]);
        $threepl->update(['vendor_id' => $vendor->id]);
        $ticket = Complaint::create(['ticket_no' => '3PL-001', 'waybill_no' => 'WB-LOST', 'category' => 'Lost', 'description' => 'Paket hilang.', 'source' => '3PL', 'status' => 'New', 'created_by' => $threepl->id, 'vendor_id' => $vendor->id]);
        ThreeplComplaint::create(['complaint_id' => $ticket->id, 'vendor_id' => $vendor->id, 'created_by' => $threepl->id, 'issue_type' => 'Lost', 'details' => 'Paket hilang.']);

        $this->actingAs($vm)->post(route('complaints.review', $ticket), ['decision' => 'followup', 'note' => 'Mohon cek paket ke vendor.'])->assertRedirect();
        $this->assertSame('New', $ticket->fresh()->status);
        $this->assertSame(0, $ticket->fresh()->assignments()->count());
        $this->assertDatabaseHas('activity_logs', ['complaint_id' => $ticket->id, 'action' => 'vm_push_3pl']);

        $this->actingAs($vm)->post(route('complaints.review', $ticket), ['decision' => 'csinfo', 'note' => 'Mohon konfirmasi customer.'])->assertRedirect();
        $this->assertSame('New', $ticket->fresh()->status);
        $this->assertDatabaseHas('complaint_messages', ['complaint_id' => $ticket->id, 'recipient_role' => 'cs']);
    }

    public function test_direct_threepl_final_close_moves_the_same_ticket_to_history(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $threepl = User::factory()->create(['role' => '3pl']);
        $vendor = Vendor::create(['name' => 'IDX Close', 'code' => 'IDX-CLOSE', 'active' => true]);
        $threepl->update(['vendor_id' => $vendor->id]);
        $ticket = Complaint::create(['ticket_no' => '3PL-002', 'waybill_no' => 'WB-CLOSE', 'category' => 'Lost', 'description' => 'Selesai.', 'source' => '3PL', 'status' => 'New', 'created_by' => $threepl->id, 'vendor_id' => $vendor->id]);
        ThreeplComplaint::create(['complaint_id' => $ticket->id, 'vendor_id' => $vendor->id, 'created_by' => $threepl->id, 'issue_type' => 'Lost', 'details' => 'Selesai.']);

        $this->actingAs($vm)->post(route('complaints.review', $ticket), ['decision' => 'close', 'note' => 'Selesai dikonfirmasi VM.'])->assertRedirect();
        $this->assertSame('Closed', $ticket->fresh()->status);
        $this->assertNotNull($ticket->fresh()->closed_at);
        $this->assertDatabaseHas('complaint_closures', ['complaint_id' => $ticket->id, 'closed_by' => $vm->id]);
    }

    public function test_cs_followup_on_direct_threepl_ticket_sets_24_hour_sla_and_auto_closes(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl']);
        $vendor = Vendor::create(['name' => 'IDX CS', 'code' => 'IDX-CS', 'active' => true]);
        $threepl->update(['vendor_id' => $vendor->id]);
        $createdAt = now()->subHour();
        $ticket = Complaint::create(['ticket_no' => '3PL-003', 'waybill_no' => 'WB-CS', 'category' => 'Lost', 'description' => 'Perlu follow-up CS.', 'source' => '3PL', 'status' => 'New', 'created_by' => $threepl->id, 'vendor_id' => $vendor->id, 'created_at' => $createdAt, 'updated_at' => $createdAt, 'sla_started_at' => $createdAt, 'sla_deadline' => $createdAt->copy()->addHours(24), 'sla_history' => [['type' => 'initial', 'hours' => 24]]]);
        ThreeplComplaint::create(['complaint_id' => $ticket->id, 'vendor_id' => $vendor->id, 'created_by' => $threepl->id, 'issue_type' => 'Lost', 'details' => 'Perlu follow-up CS.']);
        $root = FollowUp::create(['complaint_id' => $ticket->id, 'created_by' => $vm->id, 'assigned_cs_id' => $cs->id, 'cs_assigned_at' => now(), 'request_submission_token' => (string) Str::uuid(), 'method' => 'VM', 'result' => 'Mohon konfirmasi customer.', 'status' => 'Waiting', 'issue_type' => 'Konfirmasi Penerima', 'issue_details' => 'Mohon konfirmasi customer.', 'follow_up_status' => 'Menunggu Konfirmasi CS']);

        $this->actingAs($vm)->post(route('complaints.review', $ticket), ['decision' => 'csinfo', 'note' => 'Mohon konfirmasi customer.'])->assertRedirect();
        $csDeadline = $ticket->fresh()->sla_deadline;
        $this->assertTrue($csDeadline->greaterThan(now()->addHours(23)));
        $this->actingAs($cs)->put(route('customer-followups.update', $root), ['submission_token' => (string) Str::uuid(), 'follow_up_status' => 'Berhasil Dikonfirmasi', 'result' => 'Customer sudah menerima penjelasan.'])->assertRedirect()->assertSessionHasNoErrors();
        $fresh = $ticket->fresh();
        $this->assertSame('Closed', $fresh->status);
        $this->assertSame('Closed', $fresh->sla_status);
        $this->assertSame($csDeadline->toDateTimeString(), $fresh->sla_deadline?->toDateTimeString());
        $this->assertCount(2, $fresh->sla_history);
        $this->assertDatabaseHas('activity_logs', ['complaint_id' => $ticket->id, 'action' => 'complaint_closed']);
        $this->assertDatabaseHas('complaint_closures', ['complaint_id' => $ticket->id, 'closed_by' => $cs->id]);
        $this->actingAs($cs)->get(route('customer-followups.index'))->assertOk()->assertSee('Tidak ada permintaan follow-up');
        $this->actingAs($vm)->get(route('vm.monitoring'))->assertOk();
        $this->actingAs($threepl)->get(route('3pl.monitoring'))->assertOk();
    }

    public function test_final_cs_confirmation_closes_the_main_ticket_in_one_workflow(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $vendor = Vendor::create(['name' => 'IDX', 'code' => 'IDX', 'active' => true]);
        $ticket = Complaint::create([
            'ticket_no' => 'CS-FINAL-001', 'waybill_no' => 'WB-FINAL-001', 'category' => 'Damage',
            'description' => 'Menunggu konfirmasi akhir customer.', 'source' => 'CS', 'status' => 'Menunggu Informasi CS',
            'created_by' => $cs->id, 'vendor_id' => $vendor->id,
        ]);

        $this->actingAs($cs)->post(route('complaints.cs-information', $ticket), [
            'response' => 'Customer sudah menerima penyelesaian dan menyatakan selesai.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame('Closed', $ticket->status);
        $this->assertNotNull($ticket->closed_at);
        $this->assertSame(1, $ticket->closures()->count());
        $this->assertSame($cs->id, $ticket->closures()->first()->closed_by);
        $this->assertDatabaseHas('status_histories', ['complaint_id' => $ticket->id, 'to_status' => 'Closed']);

        $this->actingAs($cs)->post(route('complaints.cs-information', $ticket), ['response' => 'Kirim ulang'])
            ->assertStatus(409);
    }

    public function test_reopen_push_delivery_only_records_fake_pod_without_resetting_sla(): void
    {
        [$vm, $ticket] = $this->closedTicket('Push Delivery');
        $deadline = now()->addHours(10)->startOfSecond();
        $ticket->update(['sla_deadline' => $deadline]);

        $this->actingAs($vm)->post(route('complaints.reopen', $ticket), [
            'reason' => 'POD perlu diperiksa ulang.', 'reopen_category' => 'Fake Return',
        ])->assertSessionHasErrors('reopen_category');
        $this->assertSame($deadline->toDateTimeString(), $ticket->fresh()->sla_deadline?->toDateTimeString());

        $this->actingAs($vm)->post(route('complaints.reopen', $ticket), [
            'reason' => 'POD perlu diperiksa ulang.', 'reopen_category' => 'Fake POD',
        ])->assertRedirect();
        $ticket->refresh();
        $this->assertSame('Reopen', $ticket->status);
        $this->assertSame('Push Delivery', $ticket->reopen_original_category);
        $this->assertSame('Fake POD', $ticket->reopen_follow_up_category);
        $this->assertSame($deadline->toDateTimeString(), $ticket->sla_deadline?->toDateTimeString());
        $this->assertSame(1, $ticket->closures()->count());
    }

    public function test_reopen_return_only_records_fake_return(): void
    {
        [$vm, $ticket] = $this->closedTicket('Push Return');

        $this->actingAs($vm)->post(route('complaints.reopen', $ticket), [
            'reason' => 'Return dibalik tetapi barang belum diterima Wahana.',
        ])->assertRedirect();

        $this->assertSame('Fake Return', $ticket->fresh()->reopen_follow_up_category);
    }

    private function closedTicket(string $category): array
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $vendor = Vendor::create(['name' => 'Vendor '.$category, 'code' => strtoupper(substr(md5($category), 0, 8)), 'active' => true]);
        $ticket = Complaint::create([
            'ticket_no' => 'REOPEN-'.strtoupper(substr(md5($category), 0, 8)), 'waybill_no' => 'WB-REOPEN',
            'category' => $category, 'description' => 'Tiket untuk uji reopen.', 'source' => 'CS',
            'status' => 'Closed', 'created_by' => $cs->id, 'vendor_id' => $vendor->id, 'closed_at' => now(),
        ]);
        Closure::create(['complaint_id' => $ticket->id, 'closed_by' => $vm->id, 'evaluation' => 'Selesai', 'closing_note' => 'Selesai', 'closed_at' => now()]);

        return [$vm, $ticket];
    }
}
