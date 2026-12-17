<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Complaint;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ComplaintCsvWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_cs_csv_requires_wahana_waybill_and_template_marks_it_required(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        Category::create(['name' => 'Loss / Hilang', 'active' => true]);

        $template = $this->actingAs($cs)->get(route('complaints.template'));
        $template->assertOk();
        $this->assertStringContainsString('"No. Resi Wahana *"', $template->getContent());
        $this->assertStringNotContainsString('"Nama 3PL *"', $template->getContent());
        $this->assertStringContainsString('"Kota Asal Agen *"', $template->getContent());
        $this->assertStringNotContainsString('"Kota Asal *"', $template->getContent());

        $csv = "No. Resi Wahana *,No. Resi 3PL *,Nama Agen *,ID Agen *,Kota Asal Agen *,Tujuan Pengiriman *,Tanggal Resi Dibuat *,Kode Kantor Tujuan *,Status Terakhir *,Jenis Komplain *,Keluhan *\n"
            . "WB-CS-001,3PL-CS-001,Agen Contoh,AG-001,Kota Asal Manual,Kota Tujuan Manual,2026-10-14,BKS-01,Dalam pengiriman,Loss / Hilang,Paket belum diterima\n";
        $preview = $this->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('tiket.csv', $csv),
        ])->assertOk();

        $this->assertTrue($preview->viewData('rows')[0]['valid']);
        $this->assertDatabaseCount('complaints', 0);
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.monitoring'));

        $this->assertDatabaseCount('complaints', 1);
        $this->assertDatabaseHas('complaints', [
            'created_by' => $cs->id,
            'source' => 'CS',
            'waybill_no' => 'WB-CS-001',
            'agent_id' => 'AG-001',
            'agent_city' => 'Kota Asal Manual',
            'destination' => 'Kota Tujuan Manual',
            'status' => 'New',
        ]);
    }

    public function test_cs_manual_ticket_cannot_be_saved_without_wahana_waybill(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        Category::create(['name' => 'Loss / Hilang', 'active' => true]);

        $this->actingAs($cs)->post(route('complaints.store'), [
            'agent_name' => 'Agen Contoh',
            'agent_id' => 'AG-NO-WAYBILL',
            'agent_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => now()->subDay()->toDateString(),
            'pic' => 'PIC CS',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Loss / Hilang',
            'description' => 'Paket belum diterima.',
        ])->assertSessionHasErrors('waybill_no');

        $this->assertDatabaseCount('complaints', 0);
    }

    public function test_cs_csv_row_cannot_be_imported_without_wahana_waybill(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        Category::create(['name' => 'Loss / Hilang', 'active' => true]);
        $csv = "No. Resi Wahana *,No. Resi 3PL *,Nama Agen *,ID Agen *,Kota Asal Agen *,Tujuan Pengiriman *,Tanggal Resi Dibuat *,Kode Kantor Tujuan *,Status Terakhir *,Jenis Komplain *,Keluhan *\n"
            . ",3PL-NO-WAYBILL,Agen Contoh,AG-NO-WAYBILL,Bekasi,Semarang,2026-10-14,BKS-01,Dalam pengiriman,Loss / Hilang,Paket belum diterima\n";

        $preview = $this->actingAs($cs)->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('tiket-tanpa-resi.csv', $csv),
        ])->assertOk();

        $this->assertFalse($preview->viewData('rows')[0]['valid']);
        $this->assertStringContainsString('No. Resi Wahana', implode(' ', $preview->viewData('rows')[0]['errors']));

        $this->assertDatabaseCount('complaints', 0);
    }

    public function test_cs_can_save_waybill_with_city_not_yet_in_the_master(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        Category::create(['name' => 'Loss / Hilang', 'active' => true]);

        $this->actingAs($cs)->post(route('complaints.store'), [
            'waybill_no' => 'WB-INVALID-CITY',
            'third_party_waybill' => '3PL-INVALID-CITY',
            'recommended_vendor_id' => $vendor->id,
            'agent_name' => 'Agen Contoh',
            'agent_id' => 'AG-002',
            'agent_city' => 'Kota Tidak Terdaftar',
            'destination' => 'Semarang',
            'waybill_date' => '2026-10-14',
            'pic' => 'PIC CS',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Loss / Hilang',
            'description' => 'Paket belum diterima',
        ])->assertRedirect();

        $this->assertDatabaseHas('complaints', [
            'waybill_no' => 'WB-INVALID-CITY',
            'agent_city' => 'Kota Tidak Terdaftar',
            'destination' => 'Semarang',
        ]);
    }

    public function test_vm_csv_updates_existing_cs_ticket_once_and_export_is_available(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $complaint = Complaint::create([
            'ticket_no' => 'WCMS-CSV-001',
            'waybill_no' => null,
            'agent_name' => 'Agen Contoh',
            'agent_id' => 'AG-001',
            'agent_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'pic' => 'PIC CS',
            'category' => 'Loss / Hilang',
            'description' => 'Paket belum diterima',
            'source' => 'CS',
            'status' => 'Baru',
            'created_by' => $cs->id,
        ]);

        $template = $this->actingAs($vm)->get(route('complaints.template'));
        $template->assertOk()->assertSee('No. Resi Wahana')->assertSee('No. Resi 3PL')->assertSee('Alamat / Lokasi Keluhan')->assertSee('Jenis Komplain')->assertSee('Deskripsi / Keluhan');

        $csv = "No. Tiket *,No. Resi Wahana,No. Resi 3PL,Kota / Alamat Keluhan,Keluhan / Deskripsi\n"
            . "WCMS-CSV-001,WB-123,3PL-456,bEkAsI,Informasi keluhan dilengkapi VM\n";
        $preview = $this->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('vm.csv', $csv),
        ])->assertOk();
        $preview->assertViewHas('rows', fn (array $rows) => count($rows) === 1 && $rows[0]['valid'] === true);
        $token = $preview->viewData('token');

        $this->post(route('complaints.import.confirm'), ['token' => $token])->assertRedirect(route('complaints.list'));
        $this->assertDatabaseCount('complaints', 1);
        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'waybill_no' => 'WB-123',
            'third_party_waybill' => '3PL-456',
            'complaint_location' => 'Bekasi',
            'description' => 'Paket belum diterima',
        ]);

        $export = $this->get(route('complaints.export.csv'));
        $export->assertOk();
        $this->assertStringContainsString('WCMS-CSV-001', $export->streamedContent());
    }

    public function test_vm_csv_completes_matching_ticket_without_creating_duplicate_or_changing_status(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $complaint = Complaint::create([
            'ticket_no' => 'VM-FILL-001', 'waybill_no' => 'WB-VM-FILL-001', 'third_party_waybill' => null,
            'complaint_location' => null, 'category' => 'Damage', 'description' => 'Keluhan awal',
            'source' => 'VM', 'status' => 'Baru', 'created_by' => $vm->id,
        ]);
        $other = Complaint::create([
            'ticket_no' => 'VM-FILL-OTHER', 'waybill_no' => 'WB-VM-FILL-OTHER', 'third_party_waybill' => 'TP-ALREADY-USED',
            'category' => 'Damage', 'description' => 'Tiket lain', 'source' => 'CS', 'status' => 'New', 'created_by' => $cs->id,
        ]);
        $csv = "No. Resi Wahana,No. Resi 3PL,Alamat / Lokasi Keluhan,Jenis Komplain,Deskripsi / Keluhan\n"
            ."WB-VM-FILL-001,TP-VM-FILL-001,Bekasi,Damage,Deskripsi dilengkapi\n"
            ."WB-VM-NEW-001,TP-ALREADY-USED,Bekasi,Damage,Tiket baru dengan resi 3PL bentrok\n";

        $preview = $this->actingAs($vm)->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('vm-completion.csv', $csv),
        ])->assertOk()->assertSee('Data Pelengkapan Tiket')->assertSee('Data Duplikat')->assertSee('Sudah Lengkap');
        $rows = $preview->viewData('rows');
        $this->assertSame('completion', $rows[0]['status']);
        $this->assertSame($complaint->ticket_no, $rows[0]['matched_ticket_no']);
        $this->assertSame('invalid', $rows[1]['status']);
        $this->assertStringContainsString('No. Resi 3PL sudah terhubung dengan tiket lain', implode(' ', $rows[1]['errors']));

        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.list'))->assertSessionHas('ok', 'Import selesai: 1 berhasil, 1 gagal.');
        $this->assertDatabaseCount('complaints', 2);
        $this->assertDatabaseHas('complaints', ['id' => $complaint->id, 'ticket_no' => 'VM-FILL-001', 'waybill_no' => 'WB-VM-FILL-001', 'third_party_waybill' => 'TP-VM-FILL-001', 'complaint_location' => 'Bekasi', 'description' => 'Keluhan awal', 'status' => 'Baru']);
        $this->assertDatabaseHas('complaints', ['id' => $other->id, 'third_party_waybill' => 'TP-ALREADY-USED']);
        $this->assertDatabaseMissing('complaints', ['waybill_no' => 'WB-VM-NEW-001']);
    }

    public function test_vm_csv_marks_registered_complete_ticket_without_mutating_it(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $complaint = Complaint::create([
            'ticket_no' => 'VM-COMPLETE-001', 'waybill_no' => 'WB-VM-COMPLETE-001', 'agent_name' => 'Agen', 'agent_id' => 'AG-2',
            'agent_city' => 'Bekasi', 'destination' => 'Semarang', 'waybill_date' => '2026-10-14', 'office_code' => 'BKS-01',
            'last_status' => 'Dalam perjalanan', 'category' => 'Damage', 'description' => 'Sudah lengkap', 'source' => 'CS',
            'status' => 'Menunggu Verifikasi', 'created_by' => $cs->id,
        ]);
        $csv = "No. Resi Wahana,No. Resi 3PL,Alamat / Lokasi Keluhan,Jenis Komplain,Deskripsi / Keluhan\n"
            ."WB-VM-COMPLETE-001,TP-COMPLETE-NEW,Bekasi,Damage,Coba lengkapi ulang\n";
        $preview = $this->actingAs($vm)->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('vm-complete.csv', $csv),
        ])->assertOk()->assertSee('Sudah Lengkap');
        $this->assertSame('complete', $preview->viewData('rows')[0]['status']);
        $this->assertSame($complaint->ticket_no, $preview->viewData('rows')[0]['matched_ticket_no']);
        $this->assertDatabaseCount('complaints', 1);
        $this->assertDatabaseHas('complaints', ['id' => $complaint->id, 'third_party_waybill' => null, 'description' => 'Sudah lengkap', 'status' => 'Menunggu Verifikasi']);
    }

    public function test_vm_csv_rechecks_current_database_status_and_rolls_back_batch_when_ticket_changes_after_preview(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $complaint = Complaint::create([
            'ticket_no' => 'VM-CSV-STALE-001', 'waybill_no' => 'WB-VM-CSV-STALE-001',
            'category' => 'Damage', 'description' => 'Keluhan awal', 'source' => 'CS',
            'status' => 'Menunggu Verifikasi', 'created_by' => User::factory()->create(['role' => 'cs'])->id,
        ]);
        $csv = "No. Resi Wahana,No. Resi 3PL *,Alamat / Lokasi Keluhan,Jenis Komplain,Deskripsi / Keluhan\n"
            . "WB-VM-CSV-STALE-001,TP-STALE-001,Bekasi,Damage,Isi tambahan\n"
            . "WB-VM-CSV-STILL-VALID,TP-STILL-VALID,Bekasi,Damage,Baris ini tetap boleh disimpan\n";

        $preview = $this->actingAs($vm)->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('vm-stale-status.csv', $csv),
        ])->assertOk();
        $this->assertSame(2, collect($preview->viewData('rows'))->where('valid', true)->count());

        $complaint->update(['status' => 'Dalam Penanganan']);
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertOk()
            ->assertViewHas('databaseError');

        $this->assertDatabaseHas('complaints', ['id' => $complaint->id, 'status' => 'Dalam Penanganan', 'third_party_waybill' => null]);
        $this->assertDatabaseMissing('complaints', ['waybill_no' => 'WB-VM-CSV-STILL-VALID']);
        $this->assertDatabaseCount('complaints', 1);
    }

    public function test_vm_csv_rejects_assigned_handling_and_closed_tickets_using_stored_status(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $vendor = \App\Models\Vendor::create(['name' => 'Vendor CSV Status', 'code' => 'V-CSV-STATUS']);
        $assigned = Complaint::create([
            'ticket_no' => 'VM-CSV-ASSIGNED', 'waybill_no' => 'WB-CSV-ASSIGNED', 'category' => 'Damage',
            'description' => 'Keluhan', 'source' => 'VM', 'status' => 'Siap Assignment', 'created_by' => $vm->id,
        ]);
        \App\Models\Assignment::create([
            'complaint_id' => $assigned->id, 'vendor_id' => $vendor->id, 'assigned_by' => $vm->id,
            'instruction' => 'Tindak lanjuti', 'assigned_at' => now(), 'deadline' => now()->addDay(),
        ]);
        Complaint::create([
            'ticket_no' => 'VM-CSV-HANDLING', 'waybill_no' => 'WB-CSV-HANDLING', 'category' => 'Damage',
            'description' => 'Keluhan', 'source' => 'CS', 'status' => 'Dalam Penanganan', 'created_by' => $vm->id,
        ]);
        Complaint::create([
            'ticket_no' => 'VM-CSV-CLOSED', 'waybill_no' => 'WB-CSV-CLOSED', 'category' => 'Damage',
            'description' => 'Keluhan', 'source' => 'CS', 'status' => 'Closed', 'created_by' => $vm->id,
        ]);
        $csv = "No. Resi Wahana,No. Resi 3PL *,Alamat / Lokasi Keluhan,Jenis Komplain,Deskripsi / Keluhan\n"
            . "WB-CSV-ASSIGNED,TP-CSV-A,Bekasi,Damage,Isi\n"
            . "WB-CSV-HANDLING,TP-CSV-H,Bekasi,Damage,Isi\n"
            . "WB-CSV-CLOSED,TP-CSV-C,Bekasi,Damage,Isi\n";

        $preview = $this->actingAs($vm)->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('vm-processed-tickets.csv', $csv),
        ])->assertOk();

        $rows = $preview->viewData('rows');
        $this->assertCount(3, $rows);
        foreach ($rows as $row) {
            $this->assertFalse($row['valid']);
            $this->assertStringContainsString('status database', implode(' ', $row['errors']));
        }
        $this->assertDatabaseCount('complaints', 3);
    }

    public function test_vm_manual_input_without_ticket_number_creates_complaint_with_automatic_ticket_number(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        Category::create(['name' => 'Partial Loss / Hilang Sebagian', 'active' => true]);

        $this->actingAs($vm)->post(route('complaints.store'), [
            'waybill_no' => 'WB-VM-NEW-001',
            'third_party_waybill' => '3PL-VM-NEW-001',
            'complaint_location' => 'Bekasi',
            'agent_name' => 'Agen VM',
            'agent_id' => 'AG-VM-001',
            'agent_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Partial Loss / Hilang Sebagian',
            'description' => 'Paket perlu diperiksa.',
        ])->assertRedirect(route('complaints.list'));

        $complaint = Complaint::query()->where('waybill_no', 'WB-VM-NEW-001')->firstOrFail();
        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'ticket_no' => $complaint->ticket_no,
            'third_party_waybill' => '3PL-VM-NEW-001',
            'complaint_location' => 'Bekasi',
            'description' => 'Paket perlu diperiksa.',
            'category' => 'Partial Loss / Hilang Sebagian',
            'created_by' => $vm->id,
            'source' => 'VM',
            'status' => 'New',
            'verified_by' => null,
        ]);
        $this->assertNull($complaint->fresh()->vm_status);
        $this->assertDatabaseHas('status_histories', ['complaint_id' => $complaint->id, 'user_id' => $vm->id]);
    }

    public function test_vm_csv_without_ticket_number_creates_complaints_with_automatic_ticket_numbers(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $csv = "No. Resi Wahana,No. Resi 3PL,Alamat / Lokasi Keluhan,Jenis Komplain,Deskripsi / Keluhan\n"
            . "WB-VM-CSV-001,3PL-VM-CSV-001,Bekasi,Damage,Paket perlu diperiksa.\n";

        $preview = $this->actingAs($vm)->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('vm.csv', $csv),
        ])->assertOk();
        $preview->assertViewHas('rows', fn (array $rows) => count($rows) === 1 && $rows[0]['valid'] === true);

        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])->assertRedirect(route('complaints.list'));

        $complaint = Complaint::query()->where('waybill_no', 'WB-VM-CSV-001')->firstOrFail();
        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'third_party_waybill' => '3PL-VM-CSV-001',
            'complaint_location' => 'Bekasi',
            'description' => 'Paket perlu diperiksa.',
            'category' => 'Damage',
            'created_by' => $vm->id,
            'source' => 'VM',
            'status' => 'New',
            'verified_by' => null,
        ]);
        $this->assertNull($complaint->fresh()->vm_status);
    }

    public function test_vm_csv_imports_two_and_five_rows_with_sequential_numbers_visible_in_ticket_list(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $firstCsTicketNo = wcmsTicketNumber();
        Complaint::create([
            'ticket_no' => $firstCsTicketNo, 'waybill_no' => 'WB-CS-SEQUENCE-001',
            'category' => 'Damage', 'description' => 'Tiket pembanding dari CS',
            'source' => 'CS', 'status' => 'New', 'created_by' => $cs->id,
        ]);

        $importedWaybills = [];
        foreach ([2, 5] as $batch => $rowCount) {
            $csvRows = ['"No. Resi Wahana","No. Resi 3PL *","Alamat / Lokasi Keluhan","Jenis Komplain","Deskripsi / Keluhan"'];
            for ($index = 1; $index <= $rowCount; $index++) {
                $waybill = 'WB-VM-BATCH-'.$batch.'-'.$index;
                $importedWaybills[] = $waybill;
                $csvRows[] = '"'.$waybill.'","TP-'.$batch.'-'.$index.'","Bekasi","Damage","Contoh keluhan '.$batch.'-'.$index.'"';
            }

            $preview = $this->actingAs($vm)->post(route('complaints.import'), [
                'csv' => UploadedFile::fake()->createWithContent('vm-batch-'.$rowCount.'.csv', implode("\r\n", $csvRows)),
            ])->assertOk();
            $this->assertSame($rowCount, collect($preview->viewData('rows'))->where('valid', true)->count());
            $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
                ->assertRedirect(route('complaints.list'))
                ->assertSessionHas('ok', "Import selesai: $rowCount berhasil, 0 gagal.");
        }

        $ticketNumbers = Complaint::query()->whereIn('waybill_no', $importedWaybills)->orderBy('id')->pluck('ticket_no')->all();
        $this->assertCount(7, $ticketNumbers);
        $this->assertCount(7, array_unique($ticketNumbers));
        $this->assertSame(range((int) substr($firstCsTicketNo, -6) + 1, (int) substr($firstCsTicketNo, -6) + 7), array_map(fn ($number) => (int) substr($number, -6), $ticketNumbers));
        $this->assertSame(8, Complaint::query()->count());

        foreach ($importedWaybills as $waybill) {
            $complaint = Complaint::query()->where('waybill_no', $waybill)->firstOrFail();
            $this->assertSame('VM', $complaint->source);
            $this->assertSame('New', $complaint->status);
            $this->assertSame(1, Complaint::query()->where('waybill_no', $waybill)->count());
        }

        $list = $this->get(route('complaints.list'))->assertOk();
        foreach ($ticketNumbers as $ticketNumber) $list->assertSee($ticketNumber);
        foreach ($importedWaybills as $waybill) $list->assertSee($waybill);
    }

    public function test_vm_csv_generates_ticket_number_only_for_the_valid_row_after_preview(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $firstNumber = wcmsTicketNumber();
        Complaint::create([
            'ticket_no' => $firstNumber, 'waybill_no' => 'WB-CS-SEQUENCE-PARTIAL',
            'category' => 'Damage', 'description' => 'Nomor awal CS', 'source' => 'CS',
            'status' => 'New', 'created_by' => $cs->id,
        ]);
        $csv = "No. Resi Wahana,No. Resi 3PL *,Alamat / Lokasi Keluhan,Jenis Komplain,Deskripsi / Keluhan\n"
            . "WB-VM-PARTIAL-VALID,TP-VM-PARTIAL-VALID,Bekasi,Damage,Data valid\n"
            . "WB-VM-PARTIAL-INVALID,TP-VM-PARTIAL-INVALID,Bekasi,Kategori Salah,Data kategori tidak valid\n";

        $preview = $this->actingAs($vm)->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('vm-partial-valid.csv', $csv),
        ])->assertOk();
        $rows = $preview->viewData('rows');
        $this->assertTrue($rows[0]['valid']);
        $this->assertFalse($rows[1]['valid']);
        $this->assertDatabaseMissing('ticket_number_sequences', ['period' => now()->format('Y-m')]);

        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.list'))
            ->assertSessionHas('ok', 'Import selesai: 1 berhasil, 1 gagal.');

        $created = Complaint::query()->where('waybill_no', 'WB-VM-PARTIAL-VALID')->firstOrFail();
        $this->assertSame('WCM-CS-'.str_pad((string) ((int) substr($firstNumber, -6) + 1), 6, '0', STR_PAD_LEFT), $created->ticket_no);
        $this->assertDatabaseMissing('ticket_number_sequences', ['period' => now()->format('Y-m')]);
        $this->assertDatabaseMissing('complaints', ['waybill_no' => 'WB-VM-PARTIAL-INVALID']);
        $this->assertSame(2, Complaint::query()->count());
        $this->get(route('complaints.list'))->assertOk()->assertSee($created->ticket_no)->assertSee('WB-VM-PARTIAL-VALID');
    }

    private function romanMonth(int $month): string
    {
        return [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'][$month];
    }

    public function test_city_search_is_case_insensitive_and_returns_relevant_matches(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);

        $this->actingAs($cs)
            ->getJson(route('cities.search', ['q' => 'bEk']))
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Bekasi')
            ->assertJsonMissing(['name' => 'Semarang']);

        $this->getJson(route('cities.search', ['q' => 'sem']))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Semarang']);
    }

    public function test_cs_create_and_edit_forms_render_city_autocomplete_fields(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        Category::create(['name' => 'Loss / Hilang', 'active' => true]);
        $complaint = Complaint::create([
            'ticket_no' => 'WCMS-CITY-FORM',
            'waybill_no' => null,
            'agent_name' => 'Agen Contoh',
            'agent_id' => 'AG-003',
            'agent_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'pic' => 'PIC CS',
            'category' => 'Loss/hilang',
            'description' => 'Paket belum diterima',
            'source' => 'CS',
            'status' => 'Menunggu Verifikasi',
            'created_by' => $cs->id,
        ]);

        $this->actingAs($cs)->get(route('complaints.create'))
            ->assertOk()
            ->assertDontSee('Ketik nama kota. Jika tidak ada di daftar', false)
            ->assertSee('name="waybill_no"', false)
            ->assertSee('Wajib diisi. Nomor resi ini akan digunakan VM', false)
            ->assertSee('Kota Asal Agen')
            ->assertSee('Tujuan Pengiriman')
            ->assertSee('data-city-autocomplete', false);

        $this->get(route('complaints.edit', $complaint))
            ->assertOk()
            ->assertDontSee('Ketik nama kota. Jika tidak ada di daftar', false)
            ->assertSee('name="waybill_no"', false)
            ->assertSee('No. Resi Wahana')
            ->assertSee('Kota Asal Agen')
            ->assertSee('Tujuan Pengiriman')
            ->assertSee('data-city-autocomplete', false);

        $this->put(route('complaints.update', $complaint), [
            'agent_name' => 'Agen Contoh',
            'agent_id' => 'AG-003',
            'agent_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'pic' => 'PIC CS',
            'category' => 'Loss / Hilang',
            'description' => 'Paket belum diterima',
        ])->assertSessionHasErrors('waybill_no');
    }

    public function test_vm_edit_form_updates_delivery_fields_without_changing_cs_intake_fields(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        Category::create(['name' => 'Loss / Hilang', 'active' => true]);
        Category::create(['name' => 'Damage', 'active' => true]);
        $complaint = Complaint::create([
            'ticket_no' => 'WCMS-VM-EDIT-CITY',
            'waybill_no' => null,
            'agent_name' => 'Agen Contoh',
            'agent_id' => 'AG-004',
            'agent_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Loss / Hilang',
            'description' => 'Keluhan awal dari CS',
            'source' => 'CS',
            'status' => 'Menunggu Verifikasi',
            'created_by' => $cs->id,
        ]);

        $this->actingAs($vm)->get(route('complaints.edit', $complaint))
            ->assertOk()
            ->assertSee('No. Resi Wahana')
            ->assertSee('No. Resi 3PL')
            ->assertSee('Alamat / Lokasi Keluhan')
            ->assertDontSee('Nama Agen')
            ->assertDontSee('ID Agen')
            ->assertDontSee('Kota Asal Agen')
            ->assertDontSee('Tanggal Resi Dibuat')
            ->assertSee('Jenis Komplain')
            ->assertSee('Bukti Pendukung')
            ->assertSee('name="description"', false)
            ->assertSee('name="category"', false);

        $this->put(route('complaints.update', $complaint), [
            'waybill_no' => 'WB-VM-EDIT',
            'third_party_waybill' => '3PL-VM-EDIT',
            'complaint_location' => 'Bekasi',
            'category' => 'Damage',
            'description' => 'Keluhan diperbarui VM',
            'status' => 'Closed',
            'vendor_id' => 999,
            'verified_by' => 999,
        ])->assertRedirect(route('complaints.list'));

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'waybill_no' => 'WB-VM-EDIT',
            'third_party_waybill' => '3PL-VM-EDIT',
            'complaint_location' => 'Bekasi',
            'agent_name' => 'Agen Contoh',
            'agent_id' => 'AG-004',
            'agent_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => '2026-10-14 00:00:00',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'description' => 'Keluhan diperbarui VM',
            'category' => 'Damage',
        ]);
        $editLog = \App\Models\ActivityLog::query()->where('complaint_id', $complaint->id)
            ->where('user_id', $vm->id)->where('action', 'complaint_data_updated')->latest('id')->firstOrFail();
        $this->assertSame('Data complaint diperbarui oleh VM.', $editLog->details);
        $this->assertSame('Menunggu Verifikasi', $complaint->fresh()->status);
        $this->assertNull($complaint->fresh()->vendor_id);
        $this->assertNull($complaint->fresh()->verified_by);

        $vendor = \App\Models\Vendor::create(['name' => 'Vendor Edit Scope', 'code' => 'V-EDIT-SCOPE']);
        $threePl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $this->actingAs($threePl)->get(route('complaints.edit', $complaint))->assertForbidden();
        $this->put(route('complaints.update', $complaint), [])->assertForbidden();
    }

    public function test_vm_input_menu_manual_form_updates_selected_cs_ticket_without_duplicate(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        Category::create(['name' => 'Loss / Hilang', 'active' => true]);
        $complaint = Complaint::create([
            'ticket_no' => 'WCMS-VM-MANUAL-001',
            'waybill_no' => null,
            'agent_name' => 'Agen Contoh',
            'agent_id' => 'AG-VM-001',
            'agent_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Loss / Hilang',
            'description' => 'Keluhan dari CS',
            'source' => 'CS',
            'status' => 'Menunggu Verifikasi',
            'created_by' => $cs->id,
        ]);

        $this->actingAs($vm)->get(route('complaints.create', ['ticket_no' => $complaint->ticket_no]))
            ->assertOk();

        $this->put(route('complaints.update', $complaint), [
            'waybill_no' => 'WB-VM-MANUAL',
            'third_party_waybill' => '3PL-VM-MANUAL',
            'complaint_location' => 'Bekasi',
            'agent_name' => 'Agen Contoh',
            'agent_id' => 'AG-VM-001',
            'agent_city' => 'Bekasi',
            'destination' => 'Semarang',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Loss / Hilang',
            'description' => 'Keluhan dilengkapi VM',
        ])->assertRedirect(route('complaints.list'));

        $this->assertDatabaseCount('complaints', 1);
        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'waybill_no' => 'WB-VM-MANUAL',
            'third_party_waybill' => '3PL-VM-MANUAL',
            'complaint_location' => 'Bekasi',
            'description' => 'Keluhan dilengkapi VM',
            'category' => 'Loss / Hilang',
        ]);
    }
}




