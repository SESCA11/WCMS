<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhiteboardComplaintAlignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_cs_monitoring_has_compact_status_and_no_daftar_tiket_sidebar_link(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $ticket = Complaint::create([
            'ticket_no' => 'WB-CS-001',
            'waybill_no' => 'WB-001',
            'category' => 'Push Delivery',
            'description' => 'Paket belum diterima.',
            'source' => 'CS',
            'created_by' => $cs->id,
            'status' => 'Diajukan untuk Review VM',
        ]);
        $newTicket = Complaint::create([
            'ticket_no' => 'WB-CS-NEW', 'category' => 'Damage', 'description' => 'Tiket baru.',
            'source' => 'CS', 'created_by' => $cs->id, 'status' => 'New',
        ]);
        $activeTicket = Complaint::create([
            'ticket_no' => 'WB-CS-ACTIVE', 'category' => 'Loss / Hilang', 'description' => 'Tiket ditangani.',
            'source' => 'CS', 'created_by' => $cs->id, 'status' => 'Dalam Penanganan',
        ]);

        $this->actingAs($cs)->get(route('complaints.monitoring'))
            ->assertOk()
            ->assertSee('No. Tiket')
            ->assertSee('Push Delivery')
            ->assertSee('On Process')
            ->assertSee('NEW')
            ->assertSee(route('complaints.edit', $newTicket), false)
            ->assertSee(route('complaints.edit', $ticket), false)
            ->assertSee(route('complaints.edit', $activeTicket), false)
            ->assertSee(route('complaints.destroy', $newTicket), false)
            ->assertDontSee('Daftar Komplain');
    }

    public function test_cs_input_displays_the_canonical_complaint_types(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'cs']))
            ->get(route('complaints.create'))
            ->assertOk();

        foreach (Complaint::COMPLAINT_TYPES as $type) {
            $this->assertStringContainsString('>'.$type.'</option>', $response->getContent());
        }
        $this->assertStringNotContainsString('Partial Lost', $response->getContent());
    }

    public function test_vm_ticket_input_uses_the_same_complaint_type_dropdown(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $ticket = Complaint::create([
            'ticket_no' => 'WB-VM-INPUT', 'category' => 'Push Return', 'description' => 'Keluhan.',
            'source' => 'CS', 'created_by' => $cs->id, 'status' => 'New',
        ]);

        $response = $this->actingAs($vm)->get(route('complaints.create', ['ticket_no' => $ticket->ticket_no]))
            ->assertOk()->assertSee('name="category"', false);

        foreach (Complaint::COMPLAINT_TYPES as $type) {
            $this->assertStringContainsString('>'.$type.'</option>', $response->getContent());
        }
    }

    public function test_simple_status_labels_are_display_only_and_leave_stored_status_untouched(): void
    {
        $ticket = new Complaint(['status' => 'Diajukan untuk Review VM']);

        $this->assertSame('On Process', $ticket->simpleStatusForRole('cs'));
        $this->assertSame('Diajukan untuk Review VM', $ticket->status);
        $this->assertSame('new', Complaint::statusTone('New'));
        $this->assertSame('handling', Complaint::statusTone('On Process'));
        $this->assertSame('closed', Complaint::statusTone('Closed'));
    }
}
