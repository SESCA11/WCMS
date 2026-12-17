<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Assignment;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VmUiRefreshTest extends TestCase
{
    use RefreshDatabase;

    public function test_cs_and_vm_ticket_forms_use_master_vendor_select_and_edit_keeps_selection(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);

        $this->actingAs($cs)->get(route('complaints.create'))->assertOk()
            ->assertSee('<select id="recommended_vendor_id" class="form-select" name="recommended_vendor_id" required>', false)
            ->assertSee('IDX Express (IDX)')->assertDontSee('type="radio"', false);
        $this->actingAs($vm)->get(route('complaints.create'))->assertOk()
            ->assertSee('<select id="recommended_vendor_id" class="form-select" name="recommended_vendor_id" required>', false)
            ->assertSee('IDX Express (IDX)')->assertDontSee('type="radio"', false);

        $ticket = Complaint::create([
            'ticket_no' => 'UI-SELECT-EDIT-1', 'waybill_no' => 'UI-SELECT-WB-1',
            'recommended_vendor_id' => $vendor->id, 'category' => 'Damage',
            'description' => 'Paket rusak', 'created_by' => $cs->id, 'source' => 'CS', 'status' => 'New',
        ]);
        $this->actingAs($cs)->get(route('complaints.edit', $ticket))->assertOk()
            ->assertSee('value="'.$vendor->id.'"', false)->assertSee('selected', false);
    }

    public function test_vm_monitoring_uses_collapsible_advanced_filters_and_distinct_status_labels(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $ticket = Complaint::create([
            'ticket_no' => 'UI-MONITOR-1', 'waybill_no' => 'UI-MONITOR-WB-1', 'third_party_waybill' => 'IDX-WB-1',
            'recommended_vendor_id' => $vendor->id, 'vendor_id' => $vendor->id, 'category' => 'Damage',
            'description' => 'Paket rusak', 'priority' => 'Critical', 'created_by' => $vm->id,
            'source' => 'VM', 'status' => 'Dalam Penanganan', 'sla_deadline' => null,
        ]);
        Assignment::create([
            'complaint_id' => $ticket->id, 'vendor_id' => $vendor->id, 'assigned_by' => $vm->id,
            'instruction' => 'Periksa paket', 'assigned_at' => now(), 'deadline' => now()->addDay(),
        ]);

        $this->actingAs($vm)->get(route('vm.monitoring'))->assertOk()
            ->assertSee('Filter Lanjutan')
            ->assertSee('name="search"', false)
            ->assertSee('name="priority"', false)
            ->assertSee('name="category"', false)
            ->assertSee('name="input_by"', false)
            ->assertSee('Menunggu Informasi CS')
            ->assertSee('Follow-up Customer')
            ->assertSee('IDX Express')
            ->assertDontSee('IDX IDX');

        $this->actingAs($vm)->get(route('vm.monitoring', [
            'search' => 'UI-MONITOR-1', 'vendor_id' => $vendor->id, 'status' => 'Dalam Penanganan',
            'category' => 'Damage', 'priority' => 'Critical', 'input_by' => $vm->id,
            'sla_status' => 'no_deadline', 'from' => now()->toDateString(), 'to' => now()->toDateString(),
        ]))->assertOk()->assertSee('UI-MONITOR-1')->assertSee('IDX Express')->assertSee($vm->name);
    }
}
