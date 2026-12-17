<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VmVendorMiniCardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_vm_sees_master_vendor_cards_and_ticket_vendor_remains_selected_through_assignment(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $selected = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $other = Vendor::create(['name' => 'J&T Express', 'code' => 'JNT', 'active' => true]);
        $threePl = User::factory()->create(['role' => '3pl', 'vendor_id' => $selected->id]);
        $complaint = Complaint::create([
            'ticket_no' => 'VM-MINI-VENDOR-001', 'waybill_no' => 'WB-MINI-001',
            'agent_name' => 'Agen Uji', 'agent_id' => 'AG-001', 'agent_city' => 'Bekasi',
            'destination' => 'Semarang', 'waybill_date' => now()->subDay()->toDateString(),
            'office_code' => 'BKS-01', 'last_status' => 'Dalam pengiriman',
            'category' => 'Paket hilang', 'description' => 'Paket belum diterima.',
            'source' => 'CS', 'status' => 'Menunggu Verifikasi', 'created_by' => $cs->id,
            'recommended_vendor_id' => $selected->id, 'recommended_vendor_selected_at' => now(),
        ]);

        $this->actingAs($vm)->get(route('complaints.show', $complaint))->assertOk()
            ->assertSee('vendor-mini-grid', false)->assertSee('IDX Express')->assertSee('J&T Express')
            ->assertSee('Dipilih CS')->assertSee($cs->name)
            ->assertDontSee('name="vendor_id"', false);

        $this->post(route('complaints.verify', $complaint), [
            'decision' => 'accept', 'priority' => 'Medium', 'vendor_id' => $other->id,
        ])->assertRedirect(route('vm.monitoring'));

        $this->assertSame($selected->id, (int) $complaint->fresh()->vendor_id);
        $this->assertDatabaseHas('complaint_assignments', [
            'complaint_id' => $complaint->id, 'vendor_id' => $selected->id,
        ]);
        $this->actingAs($threePl)->get(route('3pl.complaints'))->assertOk()->assertSee($complaint->ticket_no);
    }

    public function test_inactive_ticket_vendor_is_shown_and_blocks_assignment(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $vendor = Vendor::create(['name' => 'Vendor Nonaktif', 'code' => 'OFF', 'active' => false]);
        $complaint = Complaint::create([
            'ticket_no' => 'VM-MINI-VENDOR-OFF', 'waybill_no' => 'WB-MINI-OFF',
            'agent_name' => 'Agen Uji', 'agent_id' => 'AG-001', 'agent_city' => 'Bekasi',
            'destination' => 'Semarang', 'waybill_date' => now()->subDay()->toDateString(),
            'office_code' => 'BKS-01', 'last_status' => 'Dalam pengiriman',
            'category' => 'Paket hilang', 'description' => 'Paket belum diterima.',
            'source' => 'CS', 'status' => 'Menunggu Verifikasi', 'created_by' => $cs->id,
            'recommended_vendor_id' => $vendor->id, 'recommended_vendor_selected_at' => now(),
        ]);

        $this->actingAs($vm)->get(route('complaints.show', $complaint))->assertOk()
            ->assertSee('Tidak aktif')->assertSee('disabled', false);
        $this->from(route('complaints.show', $complaint))->post(route('complaints.verify', $complaint), [
            'decision' => 'accept', 'priority' => 'Medium',
        ])->assertSessionHasErrors('vendor_id');
        $this->assertDatabaseMissing('complaint_assignments', ['complaint_id' => $complaint->id]);
        $this->assertSame('Menunggu Verifikasi', $complaint->fresh()->status);
    }
}
