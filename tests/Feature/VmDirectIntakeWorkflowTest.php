<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Complaint;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VmDirectIntakeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_vm_manual_intake_opens_verification_directly_and_then_monitoring(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $vendor = Vendor::create(['name' => 'Vendor Direct', 'code' => 'VDIR', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id, 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);

        $response = $this->actingAs($vm)->post(route('complaints.store'), [
            'waybill_no' => 'WB-DIRECT-001',
            'third_party_waybill' => 'TP-DIRECT-001',
            'recommended_vendor_id' => $vendor->id,
            'complaint_location' => 'Bekasi',
            'description' => 'Paket belum diterima customer.',
        ]);

        $complaint = Complaint::query()->where('waybill_no', 'WB-DIRECT-001')->firstOrFail();
        $response->assertRedirect(route('complaints.show', $complaint));
        $this->assertSame('VM', $complaint->source);
        $this->assertSame('New', $complaint->status);
        $this->assertSame(1, Complaint::query()->where('waybill_no', 'WB-DIRECT-001')->count());

        $this->actingAs($vm)->get(route('complaints.show', $complaint))
            ->assertOk()
            ->assertSee('VERIFIKASI &amp; ASSIGNMENT', false)
            ->assertSee($complaint->ticket_no);
        $this->actingAs($vm)->get(route('complaints.list'))
            ->assertOk()
            ->assertDontSee($complaint->ticket_no);

        $this->actingAs($vm)->post(route('complaints.verify', $complaint), [
            'decision' => 'accept',
            'category' => 'Loss / Hilang',
            'priority' => 'Medium',
            'vendor_id' => $vendor->id,
            'note' => 'Data diverifikasi VM.',
        ])->assertRedirect(route('vm.monitoring'));

        $complaint->refresh();
        $this->assertSame('Dalam Penanganan', $complaint->status);
        $this->assertSame(1, Assignment::query()->where('complaint_id', $complaint->id)->count());
        $this->assertSame($vendor->id, $complaint->vendor_id);
        $this->actingAs($vm)->get(route('vm.monitoring'))
            ->assertOk()->assertSee($complaint->ticket_no);

        $this->actingAs($cs)->get(route('complaints.show', $complaint))->assertForbidden();
        $this->actingAs($threepl)->get(route('complaints.show', $complaint))->assertRedirect(route('3pl.handling.show', $complaint));
    }

    public function test_vm_verification_menu_resumes_an_unfinished_manual_intake(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $vendor = Vendor::create(['name' => 'Vendor Resume', 'code' => 'VRES', 'active' => true]);
        $complaint = Complaint::create([
            'ticket_no' => 'VM-RESUME-001',
            'waybill_no' => 'WB-RESUME-001',
            'third_party_waybill' => 'TP-RESUME-001',
            'recommended_vendor_id' => $vendor->id,
            'complaint_location' => 'Jakarta',
            'description' => 'Tiket menunggu verifikasi.',
            'category' => Complaint::UNCLASSIFIED_CATEGORY,
            'source' => 'VM',
            'status' => 'New',
            'created_by' => $vm->id,
        ]);

        $this->actingAs($vm)->get(route('vm.verification'))
            ->assertRedirect(route('complaints.show', $complaint));
    }

    public function test_vm_input_joins_existing_cs_ticket_and_keeps_it_in_daftar_keluhan(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vendor = Vendor::create(['name' => 'Vendor Shared', 'code' => 'VSHR', 'active' => true]);

        $this->actingAs($cs)->post(route('complaints.store'), [
            'waybill_no' => ' shared-001 ',
            'third_party_waybill' => 'TP-SHARED-001',
            'recommended_vendor_id' => $vendor->id,
            'agent_name' => 'Agen Shared',
            'agent_id' => 'AG-SHARED',
            'agent_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => now()->toDateString(),
            'pic' => 'PIC CS',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Damage',
            'description' => 'Keluhan dari CS.',
        ])->assertRedirect();

        $csTicket = Complaint::query()->whereRaw('LOWER(TRIM(waybill_no)) = ?', ['shared-001'])->firstOrFail();
        $this->actingAs($vm)->post(route('complaints.store'), [
            'waybill_no' => 'SHARED-001',
            'third_party_waybill' => 'TP-SHARED-001',
            'recommended_vendor_id' => $vendor->id,
            'complaint_location' => 'Bekasi',
            'category' => 'Damage',
            'description' => 'Laporan VM yang digabung.',
        ])->assertRedirect(route('complaints.list'));

        $this->assertSame(1, Complaint::query()->whereRaw('LOWER(TRIM(waybill_no)) = ?', ['shared-001'])->count());
        $this->actingAs($vm)->get(route('complaints.list'))
            ->assertOk()
            ->assertSee($csTicket->ticket_no)
            ->assertSee('Damage');
    }

    public function test_cs_can_open_a_vm_ticket_after_linking_the_same_complaint(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vendor = Vendor::create(['name' => 'Vendor CS Link', 'code' => 'VCSL', 'active' => true]);

        $this->actingAs($vm)->post(route('complaints.store'), [
            'waybill_no' => 'VM-CS-LINK-001',
            'third_party_waybill' => 'TP-VM-CS-LINK-001',
            'recommended_vendor_id' => $vendor->id,
            'complaint_location' => 'Bekasi',
            'category' => 'Damage',
            'description' => 'Laporan awal VM.',
        ])->assertRedirect(route('complaints.show', Complaint::query()->where('waybill_no', 'VM-CS-LINK-001')->firstOrFail()));

        $ticket = Complaint::query()->where('waybill_no', 'VM-CS-LINK-001')->firstOrFail();
        $this->actingAs($cs)->post(route('complaints.store'), [
            'waybill_no' => ' vm-cs-link-001 ',
            'recommended_vendor_id' => $vendor->id,
            'agent_name' => 'Agen Link', 'agent_id' => 'AG-LINK',
            'agent_city' => 'Bekasi', 'destination' => 'Semarang',
            'waybill_date' => now()->toDateString(), 'pic' => 'PIC CS',
            'last_status' => 'Dalam pengiriman', 'category' => 'Damage',
            'description' => 'Laporan CS yang digabungkan.',
        ])->assertRedirect(route('complaints.monitoring'));

        $this->actingAs($cs)->get(route('complaints.show', $ticket))->assertOk()->assertSee($ticket->ticket_no);
        $this->actingAs($cs)->get(route('complaints.monitoring'))->assertOk()->assertSee($ticket->ticket_no);
        $this->assertSame(1, Complaint::query()->where('waybill_no', 'VM-CS-LINK-001')->count());
    }
}
