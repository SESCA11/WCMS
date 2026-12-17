<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Complaint;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ThreeplCustomerFollowupTest extends TestCase
{
    use RefreshDatabase;

    public function test_followup_request_and_cs_result_return_directly_to_threepl_without_duplicate_rows(): void
    {
        [$threepl, $cs, $vm, $ticket] = $this->assignedTicket();
        $deadline = $ticket->sla_deadline?->toDateTimeString();
        $requestPayload = ['complaint_id' => $ticket->id, 'request_submission_token' => (string) Str::uuid(), 'issue_type' => 'Konfirmasi Alamat', 'issue_details' => 'Mohon konfirmasi alamat penerima karena patokan belum ditemukan.'];

        $this->actingAs($threepl)->post(route('customer-followups.store'), $requestPayload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('customer-followups.store'), $requestPayload)->assertRedirect()->assertSessionHasNoErrors();
        $request = $ticket->followUps()->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->firstOrFail();
        $this->assertSame(1, $ticket->followUps()->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->count());
        $this->assertSame($cs->id, $request->assigned_cs_id);
        $this->assertSame('Menunggu Konfirmasi CS', $request->follow_up_status);
        $this->assertNotNull($request->cs_assigned_at);
        $this->assertSame(1, $cs->fresh()->unreadNotifications()->where('data->event', 'customer_followup_assigned_to_cs')->count());
        $this->assertSame(1, $vm->fresh()->unreadNotifications()->where('data->event', 'customer_followup_requested')->count());

        $this->actingAs($threepl)->get(route('customer-followups.index'))->assertOk()->assertSee($ticket->ticket_no)->assertSee('Menunggu Konfirmasi CS')->assertDontSee('Informasi Baru')->assertDontSee('Tandai sudah dibaca')->assertDontSee('>Detail</button>');
        $csTable = $this->actingAs($cs)->get(route('customer-followups.index'))->assertOk()->assertSee($ticket->ticket_no)->assertSee($ticket->waybill_no)->assertSee('Vendor Uji')->assertSee('Konfirmasi Alamat')->assertSee('Detail')->assertSee('Hasil Komunikasi')->assertSee('Bukti')->assertSee('opsional');
        $this->assertStringStartsWith('<!doctype html>', $csTable->getContent());
        $this->actingAs($vm)->get(route('customer-followups.index'))->assertForbidden();

        $resultPayload = ['submission_token' => (string) Str::uuid(), 'follow_up_status' => 'Berhasil Dikonfirmasi', 'result' => 'Customer mengonfirmasi alamat melalui patokan toko.', 'additional_note' => 'Alamat sudah diteruskan ke petugas kurir.'];
        $this->actingAs($cs)->put(route('customer-followups.update', $request), $resultPayload)->assertRedirect()->assertSessionHasNoErrors();
        $this->put(route('customer-followups.update', $request), $resultPayload)->assertRedirect()->assertSessionHasNoErrors();
        $result = $request->children()->firstOrFail();
        $this->assertSame(1, $request->children()->count());
        $this->assertSame($cs->id, $result->created_by);
        $this->assertSame($resultPayload['result'], $result->result);
        $this->assertSame($resultPayload['additional_note'], $result->additional_note);
        $this->assertNotNull($result->sent_to_vendor_at);
        $this->assertSame('Sudah Dikonfirmasi CS', $request->fresh()->follow_up_status);
        $this->assertNotNull($request->fresh()->sent_to_vendor_at);
        $this->assertSame('Dalam Penanganan', $ticket->fresh()->status);
        $this->assertSame($deadline, $ticket->fresh()->sla_deadline?->toDateTimeString());
        $this->assertSame(1, $threepl->fresh()->unreadNotifications()->where('data->event', 'customer_followup_cs_result_sent_to_vendor')->count());
        $this->actingAs($cs)->get(route('customer-followups.index'))->assertOk()->assertSee('Sudah Dikonfirmasi CS')->assertSee($resultPayload['result'])->assertSee($resultPayload['additional_note']);

        $vendorTable = $this->actingAs($threepl)->get(route('customer-followups.index'))->assertOk()->assertSee($ticket->ticket_no)->assertSee('Sudah Dikonfirmasi CS')->assertSee('Detail')->assertSee($resultPayload['result']);
        $this->assertStringStartsWith('<!doctype html>', $vendorTable->getContent());
        $this->get(route('customer-followups.index'))->assertOk()->assertSee($resultPayload['additional_note']);
        $detail = $this->get(route('3pl.handling.show', $ticket))->assertOk()->assertSee($resultPayload['result'])->assertSee($resultPayload['additional_note'])->assertSee($cs->name)->assertDontSee('Informasi Baru')->assertDontSee('Tandai sudah dibaca');
        $this->assertStringContainsString('Riwayat Follow Up Customer', $detail->getContent());
    }

    public function test_request_requires_details_and_3pl_cannot_access_another_vendor_ticket(): void
    {
        [$threepl, , , $ticket] = $this->assignedTicket();
        $payload = ['complaint_id' => $ticket->id, 'request_submission_token' => (string) Str::uuid(), 'issue_type' => 'Konfirmasi Alamat'];
        $this->actingAs($threepl)->post(route('customer-followups.store'), $payload)->assertSessionHasErrors('issue_details');
        $this->assertSame(0, $ticket->followUps()->count());

        $anotherVendor = Vendor::create(['name' => 'Vendor Lain', 'code' => 'VL-'.strtoupper(substr(uniqid(), -6)), 'active' => true]);
        $other3pl = User::factory()->create(['role' => '3pl', 'vendor_id' => $anotherVendor->id]);
        $this->actingAs($other3pl)->post(route('customer-followups.store'), $payload + ['issue_details' => 'Mohon konfirmasi.'])->assertNotFound();
        $this->actingAs($other3pl)->get(route('3pl.handling.show', $ticket))->assertForbidden();
    }

    public function test_cs_can_submit_unsuccessful_contact_and_closed_tickets_reject_requests(): void
    {
        [$threepl, $cs, , $ticket] = $this->assignedTicket();
        $this->actingAs($threepl)->post(route('customer-followups.store'), ['complaint_id' => $ticket->id, 'request_submission_token' => (string) Str::uuid(), 'issue_type' => 'Konfirmasi Alamat', 'issue_details' => 'Customer belum memberi petunjuk alamat yang jelas.'])->assertRedirect()->assertSessionHasNoErrors();
        $request = $ticket->followUps()->whereNotNull('issue_type')->firstOrFail();
        $this->actingAs($cs)->put(route('customer-followups.update', $request), ['submission_token' => (string) Str::uuid(), 'follow_up_status' => 'Tidak Berhasil Dihubungi', 'result' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $result = $request->children()->firstOrFail();
        $this->assertSame('Tidak Berhasil Dihubungi', $result->follow_up_status);
        $this->assertSame('Customer belum berhasil memberikan informasi yang di butuhkan .', $result->result);
        $this->assertNotNull($result->sent_to_vendor_at);

        $ticket->update(['status' => 'Closed', 'closed_at' => now()]);
        $this->actingAs($threepl)->post(route('customer-followups.store'), ['complaint_id' => $ticket->id, 'request_submission_token' => (string) Str::uuid(), 'issue_type' => 'Informasi Lainnya', 'issue_details' => 'Mohon konfirmasi.'])->assertNotFound();
        $this->assertSame(1, $ticket->followUps()->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->count());
    }

    private function assignedTicket(): array
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $vendor = Vendor::create(['name' => 'Vendor Uji', 'code' => 'VU-'.strtoupper(substr(uniqid(), -6)), 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $ticket = Complaint::create(['ticket_no' => 'FU-'.strtoupper(uniqid()), 'waybill_no' => 'WB-'.strtoupper(uniqid()), 'category' => 'Damage', 'description' => 'Alamat tidak jelas.', 'source' => 'CS', 'created_by' => $cs->id, 'vendor_id' => $vendor->id, 'status' => 'Dalam Penanganan', 'threepl_status' => 'Sedang Ditangani', 'sla_deadline' => now()->addHours(12)]);
        Assignment::create(['complaint_id' => $ticket->id, 'vendor_id' => $vendor->id, 'assigned_by' => $vm->id, 'instruction' => 'Tindak lanjuti.', 'assigned_at' => now(), 'deadline' => now()->addHours(12)]);
        return [$threepl, $cs, $vm, $ticket];
    }
}
