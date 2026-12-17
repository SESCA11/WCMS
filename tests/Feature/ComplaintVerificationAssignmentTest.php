<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Evidence;
use App\Models\SlaConfiguration;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ComplaintVerificationAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $vm;
    private User $cs;
    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vm = User::factory()->create(['role' => 'vm']);
        $this->cs = User::factory()->create(['role' => 'cs']);
        $this->vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        User::factory()->create(['role' => '3pl', 'vendor_id' => $this->vendor->id]);
    }

    private function completeComplaint(string $ticket = 'VERIFY-001'): Complaint
    {
        return Complaint::create([
            'ticket_no' => $ticket,
            'waybill_no' => 'WB-'.$ticket,
            'agent_name' => 'Agen Contoh',
            'agent_id' => 'AG-001',
            'agent_city' => 'Bekasi',
            'origin_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => now()->subDay()->toDateString(),
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Paket hilang',
            'description' => 'Paket belum diterima customer.',
            'source' => 'CS',
            'status' => 'Menunggu Verifikasi',
            'created_by' => $this->cs->id,
        ]);
    }

    public function test_new_ticket_stays_in_list_until_vm_sends_it_to_verification(): void
    {
        $reviewer = User::factory()->create(['role' => 'vm']);
        $complaint = Complaint::create([
            'ticket_no' => 'VERIFY-INTAKE', 'waybill_no' => 'WB-VERIFY-INTAKE',
            'category' => 'Paket hilang', 'description' => 'Paket belum diterima.',
            'source' => 'CS', 'status' => 'Baru', 'cs_status' => 'Baru', 'vm_status' => 'Baru',
            'created_by' => $this->cs->id,
        ]);

        $this->actingAs($this->vm)->get(route('complaints.list'))
            ->assertOk()->assertSee($complaint->ticket_no)
            ->assertSee(route('complaints.send-to-verification', $complaint), false);
        $this->get(route('vm.verification'))->assertOk()->assertDontSee($complaint->ticket_no);

        $this->post(route('complaints.send-to-verification', $complaint))
            ->assertRedirect(route('vm.verification'));

        $this->assertSame(1, $reviewer->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());
        $this->post(route('complaints.send-to-verification', $complaint))->assertSessionHasErrors('status');
        $this->assertSame(1, $reviewer->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());

        $this->assertSame('Menunggu Verifikasi', $complaint->fresh()->status);
        $this->actingAs($this->vm)->get(route('complaints.list'))
            ->assertViewHas('complaints', fn ($tickets) => ! $tickets->contains('ticket_no', $complaint->ticket_no));
        $this->get(route('vm.verification'))
            ->assertViewHas('complaints', fn ($tickets) => $tickets->contains('ticket_no', $complaint->ticket_no));
    }

    public function test_live_menu_badges_match_role_queues_without_counting_assigned_tickets_twice(): void
    {
        $new = Complaint::create([
            'ticket_no' => 'BADGE-NEW', 'category' => 'Paket hilang', 'description' => 'Tiket baru.',
            'source' => 'CS', 'status' => 'Baru', 'created_by' => $this->cs->id,
        ]);
        $pending = $this->completeComplaint('BADGE-VERIFY');
        $assigned = Complaint::create([
            'ticket_no' => 'BADGE-ACTIVE', 'waybill_no' => 'WB-BADGE-ACTIVE', 'category' => 'Paket hilang',
            'description' => 'Tiket aktif.', 'source' => 'CS', 'status' => 'Dalam Penanganan',
            'vendor_id' => $this->vendor->id, 'created_by' => $this->cs->id,
        ]);
        \App\Models\Assignment::create([
            'complaint_id' => $assigned->id, 'vendor_id' => $this->vendor->id, 'assigned_by' => $this->vm->id,
            'instruction' => 'Periksa paket.', 'assigned_at' => now(), 'deadline' => now()->addDay(),
        ]);

        $this->actingAs($this->vm)->get(route('notifications.live'))->assertOk()->assertJsonPath('task_counts.list', 1)
            ->assertJsonPath('task_counts.verification', 1)->assertJsonPath('task_counts.monitoring', 0);

        $threePl = User::query()->where('role', '3pl')->where('vendor_id', $this->vendor->id)->firstOrFail();
        $this->actingAs($threePl)->get(route('notifications.live'))->assertOk()
            ->assertJsonPath('task_counts.complaints', 1)->assertJsonPath('task_counts.updates', 0);

        $assigned->update(['accepted_at' => now(), 'accepted_by' => $threePl->id]);
        $this->get(route('notifications.live'))->assertOk()
            ->assertJsonPath('task_counts.complaints', 0)->assertJsonPath('task_counts.updates', 1);
    }

    public function test_vm_can_confirm_and_delete_a_new_intake_ticket(): void
    {
        Storage::fake('public');
        $complaint = Complaint::create([
            'ticket_no' => 'VERIFY-DELETE', 'waybill_no' => 'WB-VERIFY-DELETE',
            'category' => 'Paket hilang', 'description' => 'Tiket duplikat sebelum dikirim untuk verifikasi.',
            'source' => 'CS', 'status' => 'Baru', 'cs_status' => 'Baru', 'vm_status' => 'Baru',
            'created_by' => $this->cs->id,
        ]);
        $path = 'evidence/intake-delete.pdf';
        Storage::disk('public')->put($path, 'fixture');
        Evidence::create(['complaint_id'=>$complaint->id,'user_id'=>$this->cs->id,'title'=>'Bukti awal','path'=>$path]);
        \App\Models\ActivityLog::create(['complaint_id'=>$complaint->id,'user_id'=>$this->cs->id,'action'=>'complaint_created','details'=>'Tiket baru']);

        $this->actingAs($this->vm)->get(route('complaints.list'))
            ->assertOk()->assertSee(route('complaints.destroy', $complaint), false);
        $this->delete(route('complaints.destroy', $complaint))->assertRedirect(route('complaints.list'));

        $this->assertDatabaseMissing('complaints', ['id'=>$complaint->id]);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_accept_verifies_and_assigns_once_using_configured_sla(): void
    {
        $complaint = $this->completeComplaint();
        $recommendedVendor = Vendor::create(['name' => 'Nusantara Logistik', 'code' => 'NUSA', 'active' => true]);
        $complaint->update(['recommended_vendor_id' => $recommendedVendor->id, 'recommended_vendor_selected_at' => now()]);
        $complaint->update(['third_party_waybill' => '3PL-VERIFY-001']);

        $detail = $this->actingAs($this->vm)->get(route('complaints.show', $complaint))
            ->assertOk()->assertSee('No. Resi 3PL')->assertSee('3PL-VERIFY-001')
            ->assertSee('Nusantara Logistik');
        $this->assertMatchesRegularExpression('/name="vendor_id" value="'.$recommendedVendor->id.'"[^>]*checked/', $detail->getContent());
        $detail
            ->assertDontSee('Tanpa konfigurasi')->assertDontSee('name="sla_hours"', false)
            ->assertDontSee('name="third_party_waybill"', false);

        $this->actingAs($this->vm)->post(route('complaints.verify', $complaint), [
            'decision' => 'accept', 'priority' => 'Medium', 'vendor_id' => $this->vendor->id,
            'note' => 'Data sudah diperiksa.',
        ])->assertRedirect(route('vm.monitoring'));

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id, 'status' => 'Dalam Penanganan',
            'priority' => 'Medium', 'vendor_id' => $this->vendor->id,
        ]);
        $this->assertDatabaseHas('complaint_assignments', [
            'complaint_id' => $complaint->id, 'vendor_id' => $this->vendor->id,
            'sla_hours' => 96,
        ]);
        $assignment = $complaint->assignments()->firstOrFail();
        $this->assertNotNull($assignment->assigned_at);
        $this->assertSame('Asia/Jakarta', $assignment->assigned_at->timezone->getName());
        $this->assertTrue($assignment->deadline->equalTo($assignment->assigned_at->copy()->addHours(96)));
        $this->assertTrue($complaint->fresh()->sla_deadline->equalTo($assignment->deadline));
        $this->assertSame(1, $complaint->assignments()->count());
        $this->assertSame('3PL-VERIFY-001', $complaint->fresh()->third_party_waybill);
        $this->assertDatabaseHas('activity_logs', [
            'complaint_id' => $complaint->id,
            'action' => 'recommended_vendor_overridden',
        ]);
        $this->assertDatabaseHas('complaint_assignments', ['complaint_id' => $complaint->id, 'third_party_waybill' => '3PL-VERIFY-001']);
        $threePl = User::query()->where('role', '3pl')->where('vendor_id', $this->vendor->id)->firstOrFail();
        $this->assertSame(1, $threePl->notifications()->where('data->complaint_id', $complaint->id)->count());
    }

    public function test_reject_requires_reason_and_returns_the_same_ticket_to_cs(): void
    {
        $complaint = $this->completeComplaint('VERIFY-REJECT');

        $this->actingAs($this->vm)->from(route('complaints.show', $complaint))
            ->post(route('complaints.verify', $complaint), ['decision' => 'reject'])
            ->assertSessionHasErrors('rejection_reason');
        $this->assertSame('Menunggu Verifikasi', $complaint->fresh()->status);

        $this->post(route('complaints.verify', $complaint), [
            'decision' => 'reject', 'rejection_reason' => 'Mohon perbaiki alamat tujuan.',
        ])->assertRedirect(route('complaints.list'));

        $this->assertDatabaseHas('complaints', ['id' => $complaint->id, 'status' => 'Perlu Revisi Data']);
        $this->assertSame('Perlu Revisi', $complaint->fresh()->vm_status);
        $this->assertSame('Perlu Revisi', $complaint->fresh()->cs_status);
        $this->assertDatabaseMissing('complaint_assignments', ['complaint_id' => $complaint->id]);
        $this->assertSame(1, $this->cs->notifications()->count());
    }

    public function test_incomplete_data_cannot_be_accepted_or_assigned(): void
    {
        $complaint = Complaint::create([
            'ticket_no' => 'VERIFY-INCOMPLETE', 'category' => 'Paket hilang',
            'description' => 'Deskripsi', 'source' => 'CS', 'status' => 'Menunggu Verifikasi',
            'created_by' => $this->cs->id,
        ]);

        $this->actingAs($this->vm)->post(route('complaints.verify', $complaint), [
            'decision' => 'accept', 'priority' => 'Low', 'vendor_id' => $this->vendor->id,
        ])->assertSessionHasErrors('verification');

        $this->assertSame('Menunggu Verifikasi', $complaint->fresh()->status);
        $this->assertDatabaseMissing('complaint_assignments', ['complaint_id' => $complaint->id]);
    }

    public function test_verification_displays_mixed_source_data_without_optional_field_error(): void
    {
        $csTicket = Complaint::create([
            'ticket_no' => 'VERIFY-CS-PARTIAL', 'waybill_no' => 'WB-CS-PARTIAL',
            'description' => 'Data keluhan dari CS.', 'category' => 'Damage', 'recommended_vendor_id' => $this->vendor->id, 'source' => 'CS',
            'status' => 'Menunggu Verifikasi', 'created_by' => $this->cs->id,
        ]);
        $vmTicket = Complaint::create([
            'ticket_no' => 'VERIFY-VM-PARTIAL', 'waybill_no' => 'WB-VM-PARTIAL',
            'description' => 'Data tambahan dari VM.', 'category' => Complaint::UNCLASSIFIED_CATEGORY, 'source' => 'VM',
            'complaint_location' => 'Bekasi', 'status' => 'Menunggu Verifikasi',
            'created_by' => $this->vm->id,
        ]);

        $this->assertSame([], $csTicket->missingInitialData());
        $this->assertSame([], $vmTicket->missingInitialData());

        $this->actingAs($this->vm)->get(route('complaints.show', $csTicket))
            ->assertOk()
            ->assertSee('WB-CS-PARTIAL')
            ->assertSee('Data keluhan dari CS.')
            ->assertSee('Kode Kantor')
            ->assertDontSee('Data belum lengkap.');

        $this->post(route('complaints.verify', $csTicket), [
            'decision' => 'accept', 'priority' => 'Medium', 'vendor_id' => $this->vendor->id,
        ])->assertRedirect(route('vm.monitoring'));
        $this->assertDatabaseHas('complaint_assignments', ['complaint_id' => $csTicket->id]);

        $this->get(route('complaints.show', $vmTicket))
            ->assertOk()
            ->assertSee('WB-VM-PARTIAL')
            ->assertSee('Data tambahan dari VM.')
            ->assertSee('Kode Kantor')
            ->assertDontSee('Data belum lengkap.');
    }

    public function test_vm_ticket_uses_only_vm_fields_and_fixed_sla_remains_available(): void
    {
        SlaConfiguration::query()->delete();
        $complaint = Complaint::create([
            'ticket_no' => 'VERIFY-VM-SIMPLE', 'waybill_no' => 'WB-VERIFY-VM-SIMPLE',
            'third_party_waybill' => 'TP-VERIFY-VM-SIMPLE', 'complaint_location' => 'Lokasi manual',
            'category' => 'Paket hilang', 'description' => 'Paket belum diterima.',
            'source' => 'VM', 'status' => 'Menunggu Verifikasi', 'created_by' => $this->vm->id,
        ]);

        $this->actingAs($this->vm)->get(route('complaints.show', $complaint))
            ->assertOk()
            ->assertDontSee('Data belum lengkap.')
            ->assertDontSee('Konfigurasi SLA belum tersedia.')
            ->assertSee('id="vmAcceptButton"', false)
            ->assertDontSee('id="vmAcceptButton" disabled', false);

        $this->post(route('complaints.verify', $complaint), [
            'decision' => 'accept', 'priority' => 'High', 'vendor_id' => $this->vendor->id,
        ])->assertRedirect(route('vm.monitoring'));

        $assigned = $complaint->fresh();
        $this->assertSame('Dalam Penanganan', $assigned->status);
        $this->assertSame('Baru', $assigned->threepl_status);
        $this->assertSame('New', $assigned->simpleStatusForRole('3pl'));
        $this->assertSame(72, $assigned->assignments()->firstOrFail()->sla_hours);
        $this->assertNotNull($assigned->sla_deadline);
        $this->assertSame('On Track', $assigned->sla_status);
        $this->assertDatabaseHas('complaint_assignments', [
            'complaint_id' => $complaint->id, 'vendor_id' => $this->vendor->id,
            'sla_hours' => 72,
        ]);
    }

    public function test_client_cannot_override_the_configured_sla_duration(): void
    {
        $complaint = Complaint::create([
            'ticket_no' => 'VERIFY-VM-MANUAL-SLA', 'waybill_no' => 'WB-VERIFY-VM-MANUAL-SLA',
            'third_party_waybill' => 'TP-VERIFY-VM-MANUAL-SLA', 'complaint_location' => 'Lokasi manual',
            'category' => 'Paket hilang', 'description' => 'Paket belum diterima.',
            'source' => 'VM', 'status' => 'Menunggu Verifikasi', 'created_by' => $this->vm->id,
        ]);
        $before = now('Asia/Jakarta');

        $this->actingAs($this->vm)->post(route('complaints.verify', $complaint), [
            'decision' => 'accept', 'priority' => 'Critical', 'sla_hours' => 36, 'vendor_id' => $this->vendor->id,
        ])->assertRedirect(route('vm.monitoring'));

        $deadline = $complaint->fresh()->sla_deadline;
        $this->assertNotNull($deadline);
        $this->assertTrue($deadline->between($before->copy()->addHours(24)->subMinute(), $before->copy()->addHours(24)->addMinute()));
        $this->assertDatabaseHas('complaint_assignments', [
            'complaint_id' => $complaint->id, 'sla_hours' => 24,
        ]);
        $this->actingAs($this->vm)->get(route('complaints.show', $complaint))
            ->assertDontSee('name="sla_hours"', false)->assertDontSee('sla_hours');
    }

    public function test_each_fixed_priority_uses_the_assignment_time_for_its_deadline(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-02 10:00:00', 'Asia/Jakarta'));

        try {
            foreach (SlaConfiguration::HOURS_BY_PRIORITY as $priority => $hours) {
                $complaint = $this->completeComplaint('VERIFY-SLA-'.$priority);
                $this->actingAs($this->vm)->post(route('complaints.verify', $complaint), [
                    'decision' => 'accept', 'priority' => $priority, 'vendor_id' => $this->vendor->id,
                ])->assertRedirect(route('vm.monitoring'));

                $assignment = $complaint->assignments()->firstOrFail();
                $this->assertSame($hours, $assignment->sla_hours);
                $this->assertSame('2026-11-02 10:00', $assignment->assigned_at->format('Y-m-d H:i'));
                $this->assertSame($assignment->assigned_at->copy()->addHours($hours)->format('Y-m-d H:i'), $assignment->deadline->format('Y-m-d H:i'));
                $this->assertTrue($complaint->fresh()->sla_deadline->equalTo($assignment->deadline));
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_repeated_accept_request_does_not_create_a_second_assignment(): void
    {
        $complaint = $this->completeComplaint('VERIFY-DOUBLE');
        $payload = ['decision' => 'accept', 'priority' => 'High', 'vendor_id' => $this->vendor->id, 'third_party_waybill' => '3PL-VERIFY-DOUBLE'];

        $this->actingAs($this->vm)->post(route('complaints.verify', $complaint), $payload)
            ->assertRedirect(route('vm.monitoring'));
        $this->post(route('complaints.verify', $complaint), $payload)->assertSessionHasErrors('decision');

        $this->assertSame(1, $complaint->assignments()->count());
    }

    public function test_verification_queue_search_filter_and_export_use_the_same_active_filters(): void
    {
        $ready = Complaint::create([
            'ticket_no' => 'QUEUE-READY-FILTER', 'waybill_no' => 'WB-QUEUE-READY', 'complaint_location' => 'Bekasi',
            'category' => 'Paket hilang', 'description' => 'Belum diterima.', 'source' => 'VM',
            'status' => 'Siap Assignment', 'verified_by' => $this->vm->id, 'created_by' => $this->vm->id,
        ]);
        $pending = $this->completeComplaint('QUEUE-PENDING-FILTER');
        $filters = ['search' => 'QUEUE-READY-FILTER', 'status' => 'Siap Assignment'];

        $this->actingAs($this->vm)->get(route('vm.verification', $filters))
            ->assertOk()
            ->assertSee($ready->ticket_no)
            ->assertDontSee($pending->ticket_no)
            ->assertSee('name="search" value="QUEUE-READY-FILTER"', false)
            ->assertSee('value="Siap Assignment" selected', false)
            ->assertDontSee('Assignment Massal');
        $this->get(route('vm.verification'))->assertOk()
            ->assertDontSee('vmBulkAssignForm', false);

        $export = $this->get(route('complaints.export.csv', $filters + ['verification_queue' => '1']))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString($ready->ticket_no, $export->streamedContent());
        $this->assertStringNotContainsString($pending->ticket_no, $export->streamedContent());
    }

    public function test_cs_can_resubmit_the_same_ticket_after_rejection(): void
    {
        $complaint = $this->completeComplaint('VERIFY-RESUBMIT');
        $this->actingAs($this->vm)->post(route('complaints.verify', $complaint), [
            'decision' => 'reject', 'rejection_reason' => 'Perlu perbaikan.',
        ])->assertRedirect();

        $this->actingAs($this->cs)->post(route('complaints.revise-data', $complaint), [
            'waybill_no' => $complaint->waybill_no,
            'pic' => $complaint->pic ?: 'PIC CS',
            'category' => 'Paket terlambat',
            'description' => 'Data telah diperbaiki CS.',
            'agent_name' => $complaint->agent_name,
            'agent_id' => $complaint->agent_id,
            'agent_city' => $complaint->agent_city,
            'destination' => $complaint->destination,
            'waybill_date' => $complaint->waybill_date->toDateString(),
            'office_code' => $complaint->office_code,
            'last_status' => $complaint->last_status,
            'complaint_location' => $complaint->complaint_location,
        ])->assertRedirect();

        $this->assertSame('Menunggu Verifikasi', $complaint->fresh()->status);
        $this->assertNull($complaint->fresh()->verified_by);
        $this->assertSame(0, $complaint->assignments()->count());
    }

    public function test_verification_page_shows_read_only_data_sla_vendor_and_evidence_preview(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('evidence/package.png', 'image-data');
        $complaint = $this->completeComplaint('VERIFY-VIEW');
        $evidence = Evidence::create([
            'complaint_id' => $complaint->id, 'user_id' => $this->cs->id,
            'title' => 'Foto paket', 'path' => 'evidence/package.png',
        ]);

        $this->actingAs($this->vm)->get(route('complaints.show', $complaint))
            ->assertOk()
            ->assertSee('Detail Complaint')
            ->assertSee('VERIFIKASI &amp; ASSIGNMENT', false)
            ->assertSee('Nama Agen')
            ->assertSee('No. Resi 3PL')
            ->assertSee($complaint->waybill_no)
            ->assertSee('Critical')
            ->assertSee('24 Jam')
            ->assertSee('1 Hari')
            ->assertSee('IDX Express')
            ->assertSee(route('evidence.preview', $evidence), false)
            ->assertDontSee('name="waybill_no"', false)
            ->assertDontSee('type="file"', false);
    }

    public function test_vm_cannot_change_fixed_priority_sla_durations(): void
    {
        $this->actingAs($this->vm)->get(route('sla.index'))
            ->assertOk()
            ->assertSee('Konfigurasi SLA');

        $this->put(route('sla.update'), ['rules' => [
            ['priority' => 'Low', 'hours' => 12, 'warning_hours' => 8, 'active' => '0'],
            ['priority' => 'Medium', 'hours' => 12, 'warning_hours' => 4, 'active' => '0'],
            ['priority' => 'High', 'hours' => 12, 'warning_hours' => 4, 'active' => '0'],
            ['priority' => 'Critical', 'hours' => 12, 'warning_hours' => 2, 'active' => '0'],
        ]])->assertRedirect();

        foreach (SlaConfiguration::HOURS_BY_PRIORITY as $priority => $hours) {
            $this->assertDatabaseHas('sla_configurations', ['priority' => $priority, 'hours' => $hours, 'active' => 1]);
        }
        $this->assertDatabaseHas('sla_configurations', ['priority' => 'Low', 'warning_hours' => 8]);
    }
}
