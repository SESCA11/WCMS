<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Complaint;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplaintEditSourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_edit_form_and_updates_follow_persisted_ticket_source_across_repeated_edits(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $cities = City::query()->where('active', true)->orderBy('id')->take(2)->pluck('name')->all();
        if (count($cities) < 2) {
            $cities = ['Bekasi', 'Semarang'];
            foreach ($cities as $name) City::firstOrCreate(['name' => $name], ['active' => true]);
        }

        $csTicket = Complaint::create([
            'ticket_no' => 'EDIT-CS-001', 'waybill_no' => 'WB-EDIT-CS-001', 'third_party_waybill' => null,
            'recommended_vendor_id' => $vendor->id, 'agent_name' => 'Agen Awal', 'agent_id' => 'AG-001',
            'agent_city' => $cities[0], 'destination' => $cities[1], 'waybill_date' => '2026-10-14',
            'pic' => 'PIC Awal', 'office_code' => 'SMG-01', 'last_status' => 'Dalam pengiriman',
            'category' => 'Damage', 'description' => 'Keluhan CS awal', 'created_by' => $cs->id,
            'source' => 'CS', 'status' => 'New',
        ]);
        $vmTicket = Complaint::create([
            'ticket_no' => 'EDIT-VM-001', 'waybill_no' => 'WB-EDIT-VM-001', 'third_party_waybill' => 'TP-EDIT-VM-001',
            'recommended_vendor_id' => $vendor->id, 'category' => 'Damage', 'description' => 'Keluhan VM awal',
            'created_by' => $vm->id, 'source' => 'VM', 'status' => 'New',
        ]);

        $this->actingAs($vm)->get(route('complaints.list'))->assertOk()
            ->assertSee('vm-ticket-list-ticket', false)
            ->assertSee('vm-ticket-list-status', false)
            ->assertSee('EDIT-CS-001')
            ->assertSee('WB-EDIT-CS-001');

        $csEdit = $this->actingAs($cs)->get(route('complaints.edit', $csTicket))->assertOk()
            ->assertSee('Form CS mengikuti sumber input awal tiket.')
            ->assertSee('name="agent_name"', false)->assertSee('name="pic"', false)->assertDontSee('name="pic_user_id"', false)
            ->assertDontSee('name="office_code"', false)->assertSee('name="recommended_vendor_id"', false)
            ->assertDontSee('name="complaint_location"', false);
        $vmEdit = $this->actingAs($vm)->get(route('complaints.edit', $vmTicket))->assertOk()
            ->assertSee('Form VM mengikuti sumber input awal tiket.')
            ->assertSee('name="recommended_vendor_id"', false)->assertSee('name="third_party_waybill"', false)
            ->assertDontSee('name="agent_name"', false)->assertDontSee('name="pic"', false);

        $this->actingAs($cs)->put(route('complaints.update', $csTicket), [
            'waybill_no' => 'WB-EDIT-CS-001', 'third_party_waybill' => 'TP-CS-EDITED', 'recommended_vendor_id' => $vendor->id,
            'agent_name' => 'Agen Diperbarui', 'agent_id' => 'AG-001', 'agent_city' => $cities[0], 'destination' => $cities[1],
            'waybill_date' => '2026-10-15', 'pic' => 'PIC Diperbarui', 'office_code' => 'SMG-02',
            'last_status' => 'Diproses', 'category' => 'Damage', 'description' => 'Keluhan CS diperbarui',
        ])->assertRedirect(route('complaints.monitoring'));
        $this->actingAs($vm)->get(route('complaints.edit', $csTicket->fresh()))->assertOk()
            ->assertSee('Form CS mengikuti sumber input awal tiket.')
            ->assertSee('name="agent_name"', false)->assertDontSee('name="complaint_location"', false);
        $this->actingAs($cs)->put(route('complaints.update', $csTicket), [
            'waybill_no' => 'WB-EDIT-CS-001', 'third_party_waybill' => 'TP-CS-EDITED-2', 'recommended_vendor_id' => $vendor->id,
            'agent_name' => 'Agen Diperbarui Lagi', 'agent_id' => 'AG-001', 'agent_city' => $cities[0], 'destination' => $cities[1],
            'waybill_date' => '2026-10-16', 'pic' => 'PIC Diperbarui Lagi', 'office_code' => 'SMG-03',
            'last_status' => 'Diproses Lagi', 'category' => 'Damage', 'description' => 'Keluhan CS diperbarui lagi',
        ])->assertRedirect(route('complaints.monitoring'));

        $this->actingAs($vm)->put(route('complaints.update', $vmTicket), [
            'waybill_no' => 'WB-EDIT-VM-001', 'third_party_waybill' => 'TP-EDIT-VM-UPDATED',
            'recommended_vendor_id' => $vendor->id, 'category' => 'Damage', 'description' => 'Keluhan VM diperbarui',
        ])->assertRedirect(route('complaints.list'));
        $this->actingAs($vm)->get(route('complaints.edit', $vmTicket->fresh()))->assertOk()
            ->assertSee('Form VM mengikuti sumber input awal tiket.')
            ->assertSee('TP-EDIT-VM-UPDATED');
        $this->actingAs($vm)->put(route('complaints.update', $vmTicket), [
            'waybill_no' => 'WB-EDIT-VM-001', 'third_party_waybill' => 'TP-EDIT-VM-UPDATED-2',
            'recommended_vendor_id' => $vendor->id, 'category' => 'Damage', 'description' => 'Keluhan VM diperbarui lagi',
        ])->assertRedirect(route('complaints.list'));

        $this->actingAs($vm)->post(route('complaints.verify', $csTicket), [
            'decision' => 'accept', 'priority' => 'Medium', 'vendor_id' => $vendor->id,
            'third_party_waybill' => 'TP-CS-ASSIGNED',
        ])->assertRedirect(route('vm.monitoring'));

        $this->assertDatabaseHas('complaints', ['id' => $csTicket->id, 'source' => 'CS', 'pic' => 'PIC Diperbarui Lagi', 'pic_user_id' => null, 'agent_name' => 'Agen Diperbarui Lagi', 'third_party_waybill' => 'TP-CS-ASSIGNED']);
        $this->assertDatabaseHas('complaints', ['id' => $vmTicket->id, 'source' => 'VM', 'third_party_waybill' => 'TP-EDIT-VM-UPDATED-2']);
        $this->assertDatabaseCount('complaints', 2);
    }
}
