<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Complaint;
use App\Models\Evidence;
use App\Models\Handling;
use App\Models\Message;
use App\Models\Revision;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ComplaintIntakeIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_cs_and_vm_manual_forms_include_third_party_waybill_input(): void
    {
        Storage::fake('public');
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $logoPath = 'vendors/idx-master-logo.png';
        Storage::disk('public')->put($logoPath, 'master-logo-bytes');
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'logo_path' => $logoPath, 'active' => true]);
        $placeholderVendor = Vendor::create(['name' => 'Vendor Tanpa Logo', 'code' => 'NO-LOGO', 'active' => true]);
        Vendor::create(['name' => 'Vendor Nonaktif', 'code' => 'OFF', 'active' => false]);

        $this->actingAs($cs)->get(route('complaints.create'))->assertOk()
            ->assertSee('name="third_party_waybill"', false)
            ->assertSee('name="recommended_vendor_id"', false)
            ->assertDontSee('name="office_code"', false)
            ->assertSee($vendor->logoUrl(), false)
            ->assertSee('wcms-vendor-logo-placeholder', false)
            ->assertSee($placeholderVendor->name)
            ->assertSee('Nama 3PL')
            ->assertSee($vendor->name)
            ->assertDontSee('Vendor Nonaktif');
        $vmForm = $this->actingAs($vm)->get(route('complaints.create'))->assertOk()
            ->assertSee('Nama 3PL')
            ->assertSee('name="recommended_vendor_id"', false)
            ->assertSee($vendor->logoUrl(), false)
            ->assertDontSee('name="agent_name"', false)
            ->assertDontSee('name="agent_id"', false)
            ->assertDontSee('name="complaint_location"', false);
        foreach (['waybill_no', 'third_party_waybill', 'category', 'description'] as $field) {
            $vmForm->assertSee('name="'.$field.'"', false);
        }
    }

    public function test_vendor_logo_uses_only_its_master_data_path_across_edit_and_vm_verification(): void
    {
        Storage::fake('public');
        $logoPath = 'vendors/vendor-logo.png';
        Storage::disk('public')->put($logoPath, 'master-logo-bytes');
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'logo_path' => $logoPath, 'active' => true]);
        $withoutLogo = Vendor::create(['name' => 'Vendor Tanpa Logo', 'code' => 'NO-LOGO', 'active' => true]);
        $ticket = Complaint::create([
            'ticket_no' => 'LOGO-'.strtoupper(uniqid()), 'waybill_no' => 'WB-LOGO-'.uniqid(),
            'category' => 'Damage', 'description' => 'Pemeriksaan logo vendor.', 'source' => 'CS',
            'created_by' => $cs->id, 'recommended_vendor_id' => $vendor->id,
            'status' => 'Menunggu Verifikasi',
        ]);

        $this->assertSame(Storage::disk('public')->url($logoPath), $vendor->logoUrl());
        $this->assertNull($withoutLogo->logoUrl());
        $this->actingAs($cs)->get(route('complaints.edit', $ticket))->assertOk()
            ->assertSee($vendor->logoUrl(), false)
            ->assertSee('wcms-vendor-logo', false);
        $this->get(route('complaints.show', $ticket))->assertOk()
            ->assertSee($vendor->logoUrl(), false)
            ->assertSee('complaint-vendor-detail-logo', false);
        $this->actingAs($vm)->get(route('complaints.show', $ticket))->assertOk()
            ->assertSee($vendor->logoUrl(), false)
            ->assertSee('name="vendor_id" value="'.$vendor->id.'"', false)
            ->assertSee('checked', false)
            ->assertDontSee('assets/vendor-logos/idx.png', false);
    }

    public function test_cs_can_read_vm_threepl_conversation_handling_history_and_evidence(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('evidence/hasil-penanganan.jpg', 'evidence-bytes');

        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $vendor = Vendor::create(['name' => 'Vendor Uji', 'code' => 'V-UJI', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $complaint = Complaint::create([
            'ticket_no' => 'CS-READ-' . uniqid(),
            'waybill_no' => 'WB-CS-READ-' . uniqid(),
            'category' => 'Damage',
            'description' => 'Paket rusak saat diterima.',
            'source' => 'CS',
            'created_by' => $cs->id,
            'vendor_id' => $vendor->id,
            'status' => 'Dalam Penanganan',
        ]);
        Message::create(['complaint_id' => $complaint->id, 'user_id' => $vm->id, 'body' => 'VM meminta foto kondisi paket.']);
        Message::create(['complaint_id' => $complaint->id, 'user_id' => $threepl->id, 'body' => '3PL sudah memeriksa paket dan mengirim foto.']);
        Message::create(['complaint_id' => $complaint->id, 'user_id' => $vm->id, 'body' => 'Catatan internal VM tidak untuk CS.', 'internal' => true]);
        Handling::create([
            'complaint_id' => $complaint->id,
            'user_id' => $threepl->id,
            'version' => 1,
            'action_detail' => 'Pengecekan kondisi paket',
            'investigation' => 'Kemasan robek pada sisi kanan.',
            'action' => 'Pengecekan POD',
            'follow_up' => 'Foto diteruskan kepada VM.',
            'status' => 'Submitted',
            'submitted_at' => now(),
        ]);
        Revision::create([
            'complaint_id' => $complaint->id,
            'user_id' => $vm->id,
            'type' => 'handling',
            'reason' => 'Mohon unggah foto sisi lain paket.',
            'status' => 'Open',
        ]);
        $evidence = Evidence::create([
            'complaint_id' => $complaint->id,
            'user_id' => $threepl->id,
            'title' => 'Foto kondisi paket',
            'description' => 'Foto setelah pemeriksaan.',
            'path' => 'evidence/hasil-penanganan.jpg',
        ]);

        $this->actingAs($cs)->get(route('complaints.show', $complaint))
            ->assertOk()
            ->assertSee('Percakapan')
            ->assertSee('VM meminta foto kondisi paket.')
            ->assertSee('3PL sudah memeriksa paket dan mengirim foto.')
            ->assertDontSee('Catatan internal VM tidak untuk CS.')
            ->assertSee('Pengecekan kondisi paket')
            ->assertSee('Mohon unggah foto sisi lain paket.')
            ->assertSee('Foto kondisi paket')
            ->assertSee(route('evidence.preview', $evidence), false);

        $this->get(route('evidence.preview', $evidence))->assertOk();
    }

    public function test_cs_manual_intake_is_shared_with_vm_but_monitoring_stays_owner_scoped(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $otherCs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);

        $this->actingAs($cs)->post(route('complaints.store'), [
            'waybill_no' => 'WB-INTAKE-CS-001',
            'third_party_waybill' => '3PL-INTAKE-CS-001',
            'recommended_vendor_id' => $vendor->id,
            'agent_name' => 'Agen Contoh',
            'agent_id' => 'AG-INTAKE-CS',
            'agent_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => now()->subDay()->toDateString(),
            'pic' => 'PIC CS',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Damage',
            'description' => 'Paket rusak saat diterima.',
        ])->assertRedirect(route('complaints.monitoring'));

        $complaint = Complaint::query()->where('waybill_no', 'WB-INTAKE-CS-001')->firstOrFail();
        $this->assertSame($cs->id, $complaint->created_by);
        $this->assertSame('CS', $complaint->source);
        $this->assertSame('3PL-INTAKE-CS-001', $complaint->third_party_waybill);
        $this->assertNull($complaint->office_code);
        $this->assertSame($vendor->id, $complaint->recommended_vendor_id);
        $this->assertSame('New', $complaint->status);
        $this->assertSame(1, $vm->fresh()->notifications()->where('data->event', 'ticket_created')->where('data->complaint_id', $complaint->id)->count());

        $this->actingAs($vm)->get(route('complaints.list'))->assertOk()->assertSee($complaint->ticket_no);
        $this->actingAs($vm)->get(route('complaints.show', $complaint))->assertOk()
            ->assertSee('Kode Kantor')
            ->assertSee('BKS-01')
            ->assertDontSee('Data belum lengkap.');
        $this->actingAs($cs)->get(route('complaints.monitoring'))->assertOk()->assertSee($complaint->ticket_no)->assertSee('3PL-INTAKE-CS-001');
        $this->actingAs($otherCs)->get(route('complaints.monitoring'))->assertOk()->assertDontSee($complaint->ticket_no);
        $this->get(route('complaints.show', $complaint))->assertForbidden();
        $this->actingAs($cs)->get(route('complaints.show', $complaint))->assertOk();
    }

    public function test_vm_manual_intake_notifies_other_active_verifiers_and_enters_the_shared_queue(): void
    {
        Category::create(['name' => 'Damage', 'active' => true]);
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $otherVm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $inactiveVm = User::factory()->create(['role' => 'vm', 'active' => false]);

        $this->actingAs($vm)->post(route('complaints.store'), [
            'recommended_vendor_id' => Vendor::create(['name' => 'VM Intake Vendor', 'code' => 'VM-INTAKE', 'active' => true])->id,
            'waybill_no' => 'WB-INTAKE-VM-001',
            'third_party_waybill' => '3PL-INTAKE-001',
            'category' => 'Damage',
            'description' => 'Paket rusak.',
        ])->assertRedirect(route('complaints.list'));

        $complaint = Complaint::query()->where('waybill_no', 'WB-INTAKE-VM-001')->firstOrFail();
        $this->assertSame($vm->id, $complaint->created_by);
        $this->assertSame('VM', $complaint->source);
        $this->assertSame('3PL-INTAKE-001', $complaint->third_party_waybill);
        $this->assertSame('New', $complaint->status);
        $this->assertSame(1, $otherVm->fresh()->notifications()->where('data->event', 'ticket_created')->where('data->complaint_id', $complaint->id)->count());
        $this->assertSame(0, $vm->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());
        $this->assertSame(0, $inactiveVm->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());

        $this->get(route('complaints.list'))->assertOk()->assertSee($complaint->ticket_no)->assertSee('3PL-INTAKE-001');
        $this->get(route('notifications.live'))->assertOk()->assertJsonPath('task_counts.list', 1);
    }

    public function test_vm_csv_new_ticket_notifies_once_and_reupload_is_rejected_as_duplicate(): void
    {
        Category::create(['name' => 'Damage', 'active' => true]);
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $otherVm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $csv = "No. Resi Wahana,No. Resi 3PL *,Alamat / Lokasi Keluhan,Jenis Komplain,Deskripsi / Keluhan\n"
            . "WB-INTAKE-VM-CSV,3PL-INTAKE-CSV,Bekasi,Damage,Paket rusak saat pengiriman.\n";

        $preview = $this->actingAs($vm)->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('vm-intake.csv', $csv),
        ])->assertOk();
        $preview->assertViewHas('rows', fn (array $rows) => count($rows) === 1 && $rows[0]['valid'] === true);
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])->assertRedirect(route('complaints.list'));

        $complaint = Complaint::query()->where('waybill_no', 'WB-INTAKE-VM-CSV')->firstOrFail();
        $this->assertSame('VM', $complaint->source);
        $this->assertSame($vm->id, $complaint->created_by);
        $this->assertSame(1, $otherVm->fresh()->notifications()->where('data->event', 'ticket_created')->where('data->complaint_id', $complaint->id)->count());
        $this->get(route('complaints.list'))->assertOk()->assertSee($complaint->ticket_no)->assertSee('3PL-INTAKE-CSV');

        $duplicatePreview = $this->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('vm-intake-duplicate.csv', $csv),
        ])->assertOk();
        $duplicatePreview->assertViewHas('rows', fn (array $rows) => count($rows) === 1 && $rows[0]['valid'] === false);
        $this->assertDatabaseCount('complaints', 1);
        $this->assertSame(1, $otherVm->fresh()->notifications()->where('data->event', 'ticket_created')->where('data->complaint_id', $complaint->id)->count());
    }

    public function test_cs_monitoring_badge_counts_shared_vm_tickets_and_followup_badge_keeps_shared_vm_work(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $anotherVm = User::factory()->create(['role' => 'vm', 'active' => true]);
        Complaint::create([
            'ticket_no' => 'BADGE-VM-FOLLOWUP',
            'category' => 'Damage',
            'description' => 'Follow-up customer.',
            'source' => 'VM',
            'status' => 'Menunggu Follow-up Customer',
            'created_by' => $anotherVm->id,
        ]);

        $this->actingAs($cs)->getJson(route('notifications.live'))->assertOk()
            ->assertJsonPath('task_counts.monitoring', 1)
            ->assertJsonPath('task_counts.followup', 1)
            ->assertJsonPath('task_counts.customer_followup', 1);
    }

    public function test_cs_csv_import_creates_vm_queue_ticket_and_duplicate_upload_does_not_notify_again(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $csv = "No. Resi Wahana,No. Resi 3PL *,Nama Agen *,ID Agen *,Kota Asal Agen *,Tujuan Pengiriman *,Tanggal Resi Dibuat *,Kode Kantor Tujuan *,Status Terakhir *,Jenis Komplain *,Keluhan *\n"
            . "WB-INTAKE-CS-CSV,3PL-INTAKE-CS-CSV,Agen CSV,AG-INTAKE-CS-CSV,Bekasi,Semarang,2026-10-14,BKS-01,Dalam pengiriman,Damage,Paket rusak.\n";

        $preview = $this->actingAs($cs)->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('cs-intake.csv', $csv),
        ])->assertOk();
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.monitoring'));

        $complaint = Complaint::query()->where('waybill_no', 'WB-INTAKE-CS-CSV')->firstOrFail();
        $this->assertSame('CS', $complaint->source);
        $this->assertSame('3PL-INTAKE-CS-CSV', $complaint->third_party_waybill);
        $this->assertNull($complaint->recommended_vendor_id);
        $this->assertSame($cs->id, $complaint->created_by);
        $this->assertSame(1, $vm->fresh()->notifications()->where('data->event', 'ticket_created')->where('data->complaint_id', $complaint->id)->count());
        $this->actingAs($vm)->get(route('complaints.list'))->assertOk()->assertSee($complaint->ticket_no);
        $this->actingAs($cs)->get(route('complaints.monitoring'))->assertOk()->assertSee($complaint->ticket_no)->assertSee('3PL-INTAKE-CS-CSV');

        $duplicatePreview = $this->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('cs-intake-duplicate.csv', $csv),
        ])->assertOk()->assertViewHas('rows', fn (array $rows) => count($rows) === 1 && $rows[0]['valid'] === false);
        $this->assertDatabaseCount('complaints', 1);
        $this->assertSame(1, $vm->fresh()->notifications()->where('data->event', 'ticket_created')->where('data->complaint_id', $complaint->id)->count());
    }
}
