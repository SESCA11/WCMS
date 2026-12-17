<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\ComplaintReport;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ThreeplInputTicketFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_threepl_input_creates_one_new_ticket_for_vm_list_and_monitoring(): void
    {
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX-3PL', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id, 'active' => true]);
        User::factory()->create(['role' => 'vm', 'active' => true]);

        $this->actingAs($threepl)->post(route('3pl.input.store'), [
            'waybill_no' => 'WB-3PL-001',
            'vendor_waybill' => 'V-3PL-001',
            'issue_type' => 'Salah Rute',
            'details' => 'Paket diarahkan ke hub yang tidak sesuai dengan tujuan pengiriman.',
        ])->assertRedirect(route('3pl.input'));

        $ticket = Complaint::query()->where('source', '3PL')->firstOrFail();
        $this->assertSame('New', $ticket->status);
        $this->assertSame($ticket->created_at->copy()->addHours(48)->toDateTimeString(), $ticket->sla_deadline?->toDateTimeString());
        $this->assertSame($threepl->id, $ticket->created_by);
        $this->assertSame($threepl->id, $ticket->submitted_by);
        $this->assertSame($vendor->id, $ticket->vendor_id);
        $this->assertSame(0, $ticket->assignments()->count());
        $this->assertDatabaseHas('threepl_complaint_details', [
            'complaint_id' => $ticket->id,
            'vendor_id' => $vendor->id,
            'created_by' => $threepl->id,
            'issue_type' => 'Salah Rute',
        ]);

        $this->actingAs($threepl)->get(route('3pl.complaints'))->assertOk()
            ->assertSee($ticket->ticket_no)
            ->assertSee('Tangani');
        $this->actingAs($threepl)->get(route('3pl.handling.show', $ticket))->assertOk();

        $vm = User::query()->where('role', 'vm')->firstOrFail();
        $list = $this->actingAs($vm)->get(route('complaints.list'))->assertOk();
        $this->assertFalse($list->viewData('complaints')->contains('id', $ticket->id));
        $this->assertTrue($list->viewData('threeplComplaints')->contains('id', $ticket->id));
        $list->assertSee('Keluhan dari VM dan CS')->assertDontSee('Tiket Inputan 3PL');

        $this->get(route('vm.monitoring'))->assertOk()
            ->assertSee($ticket->ticket_no)
            ->assertSee('Tiket Input Mandiri 3PL')
            ->assertSee('New')
            ->assertSee($vendor->name)
            ->assertSee('Salah Rute');
        $this->actingAs(User::query()->where('role', 'vm')->firstOrFail())->get(route('vm.complaints.review', $ticket))
            ->assertOk()->assertDontSee('vmVerificationForm');
    }

    public function test_direct_threepl_ticket_can_submit_handling_without_assignment_or_verification(): void
    {
        $vendor = Vendor::create(['name' => 'IDX Submit', 'code' => 'IDX-SUB', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id, 'active' => true]);
        User::factory()->create(['role' => 'vm', 'active' => true]);

        $this->actingAs($threepl)->post(route('3pl.input.store'), [
            'waybill_no' => 'WB-SUBMIT-001',
            'issue_type' => 'Salah Rute',
            'details' => 'Paket perlu ditindaklanjuti oleh vendor dan VM.',
        ])->assertRedirect();

        $ticket = Complaint::query()->where('source', '3PL')->firstOrFail();
        $this->actingAs($threepl)->post(route('3pl.handling.save', $ticket), [
            'intent' => 'submit',
            'source' => 'manual',
            'action' => 'Pengecekan Paket Salah Sortir',
            'investigation' => 'Paket sudah diperiksa dan hasilnya dicatat.',
        ])->assertRedirect(route('3pl.monitoring'))->assertSessionHasNoErrors();

        $this->assertSame(0, $ticket->assignments()->count());
        $this->assertSame(1, $ticket->handlings()->where('status', 'Submitted')->count());
        $this->assertSame('Dalam Penanganan', $ticket->fresh()->status);
        $this->assertSame('Sedang Ditangani', $ticket->fresh()->threepl_status);
    }

    public function test_all_threepl_issue_types_follow_the_official_destination_and_sla_mapping(): void
    {
        $vendor = Vendor::create(['name' => 'IDX Mapping', 'code' => 'IDX-MAP', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id, 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        User::factory()->create(['role' => 'vm', 'active' => true]);

        foreach (ComplaintReport::ROUTING_MAP as $issue => $routing) {
            if ($issue === 'Lost') continue; // legacy alias, not a current form option
            $payload = [
                'waybill_no' => 'WB-MAP-'.strtoupper(substr(md5($issue), 0, 8)),
                'issue_type' => $issue,
                'details' => 'Pengujian routing resmi untuk jenis kendala '.$issue.'.',
            ];
            if ($issue === 'Lainnya') $payload['other_issue'] = 'Kendala lain untuk pengujian routing.';

            $this->actingAs($threepl)->post(route('3pl.input.store'), $payload)->assertRedirect();
            $ticket = Complaint::query()->where('waybill_no', $payload['waybill_no'])->firstOrFail();

            $this->assertSame($routing['sla_hours'], (int) $ticket->sla_history[0]['hours']);
            $this->assertSame($routing['role'] === 'cs' ? 1 : 0, $ticket->followUps()->whereNull('parent_follow_up_id')->count(), $issue);
            if ($routing['role'] === 'cs') {
                $this->assertSame($cs->id, $ticket->followUps()->value('assigned_cs_id'));
            } else {
                $this->assertDatabaseMissing('customer_follow_ups', ['complaint_id' => $ticket->id]);
            }
        }
    }

    public function test_customer_followup_from_threepl_ticket_returns_to_vm_and_only_its_threepl(): void
    {
        $vendor = Vendor::create(['name' => 'IDX Followup', 'code' => 'IDX-FU', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id, 'active' => true]);
        $otherThreepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id, 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);

        $this->actingAs($threepl)->post(route('3pl.input.store'), [
            'waybill_no' => 'WB-FU-001',
            'vendor_waybill' => 'V-FU-001',
            'issue_type' => 'Penerima Tidak Merespons',
            'details' => 'Customer perlu dikonfirmasi untuk nomor telepon dan alamat alternatif.',
        ])->assertRedirect(route('3pl.input'));

        $ticket = Complaint::query()->where('source', '3PL')->firstOrFail();
        $request = $ticket->followUps()->whereNull('parent_follow_up_id')->firstOrFail();
        $this->assertSame($cs->id, $request->assigned_cs_id);
        $this->actingAs($cs)->get(route('customer-followups.index'))->assertOk()->assertSee($ticket->ticket_no);

        $this->actingAs($cs)->put(route('customer-followups.update', $request), [
            'submission_token' => (string) Str::uuid(),
            'follow_up_status' => 'Berhasil Dikonfirmasi',
            'result' => 'Customer mengonfirmasi alamat pengiriman terbaru.',
            'customer_address' => 'Jl. Alternatif No. 10, Bekasi',
            'customer_phone' => '081234567890',
            'additional_note' => 'Kurir dapat menghubungi nomor alternatif.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $result = $request->fresh()->children()->latest()->firstOrFail();
        $this->assertSame($ticket->id, $result->complaint_id);
        $this->assertSame('Jl. Alternatif No. 10, Bekasi', $result->customer_address);
        $this->assertSame('081234567890', $result->customer_phone);
        $this->assertSame('Customer mengonfirmasi alamat pengiriman terbaru.', $result->result);
        $this->assertSame(1, Complaint::whereKey($ticket->id)->count());

        $this->actingAs($vm)->get(route('vm.monitoring'))->assertOk()
            ->assertSee($ticket->ticket_no)
            ->assertSee('Tiket Input Mandiri 3PL');
        $this->assertDatabaseHas('customer_follow_ups', [
            'complaint_id' => $ticket->id,
            'result' => 'Customer mengonfirmasi alamat pengiriman terbaru.',
            'customer_address' => 'Jl. Alternatif No. 10, Bekasi',
        ]);
        $this->assertSame('Closed', $ticket->fresh()->status);
        $this->actingAs($threepl)->get(route('reports.complaint.show', $ticket))->assertOk()
            ->assertSee($ticket->ticket_no);
        $this->assertDatabaseHas('complaint_closures', ['complaint_id' => $ticket->id, 'closed_by' => $cs->id]);
        $this->actingAs($otherThreepl)->get(route('3pl.handling.show', $ticket))->assertForbidden();
    }

    public function test_vm_monitoring_places_the_latest_ticket_update_first(): void
    {
        $vendor = Vendor::create(['name' => 'IDX Sortir', 'code' => 'IDX-SORT', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id, 'active' => true]);
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);

        foreach (['Tiket lama', 'Tiket terbaru'] as $index => $label) {
            Complaint::create([
                'ticket_no' => 'RPT-ORDER-'.$index,
                'waybill_no' => 'ORDER-'.$index,
                'category' => 'Salah Rute',
                'description' => $label,
                'source' => '3PL',
                'status' => 'New',
                'vm_status' => 'New',
                'threepl_status' => 'New',
                'vendor_id' => $vendor->id,
                'created_by' => $threepl->id,
                'submitted_by' => $threepl->id,
                'created_at' => now()->subMinutes(20 - ($index * 5)),
                'updated_at' => now()->subMinutes(20 - ($index * 5)),
            ]);
        }

        $tickets = $this->actingAs($vm)->get(route('vm.monitoring'))->viewData('threeplComplaints')->getCollection();
        $this->assertSame('RPT-ORDER-1', $tickets->first()->ticket_no);
    }
}
