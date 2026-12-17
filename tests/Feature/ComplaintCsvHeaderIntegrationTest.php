<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ComplaintCsvHeaderIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_downloaded_cs_template_can_be_uploaded_back_and_three_rows_are_saved(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $template = $this->actingAs($cs)->get(route('complaints.template'))->assertOk();
        $this->assertStringContainsString('"No. Resi 3PL *"', $template->getContent());
        $this->assertStringNotContainsString('"Nama 3PL *"', $template->getContent());
        // The real download is a header-only template, so add three records below it.
        $csv = "\xEF\xBB\xBF".$template->getContent().implode("\r\n", [
            'WB-ROUNDTRIP-1,3PL-ROUNDTRIP-1,Agen Contoh,AG-RT-1,Bekasi,Semarang,2026-10-14,BKS-01,Dalam pengiriman,Damage,Paket rusak satu.',
            'WB-ROUNDTRIP-2,3PL-ROUNDTRIP-2,Agen Contoh,AG-RT-2,Bekasi,Semarang,2026-10-14,BKS-01,Dalam pengiriman,Damage,Paket rusak dua.',
            'WB-ROUNDTRIP-3,3PL-ROUNDTRIP-3,Agen Contoh,AG-RT-3,Bekasi,Semarang,2026-10-14,BKS-01,Dalam pengiriman,Damage,Paket rusak tiga.',
        ])."\r\n";

        $preview = $this->post(route('complaints.import'), ['csv' => UploadedFile::fake()->createWithContent('template-roundtrip.csv', $csv)])
            ->assertOk();
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.monitoring'))->assertSessionHas('ok');

        $this->assertDatabaseCount('complaints', 3);
        $this->assertDatabaseHas('complaints', ['waybill_no' => 'WB-ROUNDTRIP-1', 'third_party_waybill' => '3PL-ROUNDTRIP-1', 'created_by' => $cs->id, 'source' => 'CS', 'status' => 'New']);
        $this->actingAs($cs)->get(route('complaints.monitoring'))->assertOk()->assertSee('WB-ROUNDTRIP-1')->assertSee('WB-ROUNDTRIP-3');
    }

    public function test_cs_accepts_utf8_bom_semicolon_mixed_case_extra_spaces_and_reordered_headers(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $headers = [' Keluhan * ', 'JENIS KOMPLAIN *', 'status TERAKHIR *', 'Kode Kantor Tujuan *', 'Tanggal Resi Dibuat *', 'Tujuan Pengiriman *', 'Kota Asal Agen *', 'ID Agen *', 'Nama Agen *', 'No. Resi 3PL *', 'No. Resi Wahana '];
        $values = ['Paket belum sampai.', 'Damage', 'Dalam pengiriman', 'BKS-02', '2026-10-14', 'Semarang', 'Bekasi', 'AG-BOM-1', 'Agen BOM', '3PL-BOM-1', 'WB-BOM-1'];
        $csv = "\xEF\xBB\xBF".implode(';', $headers)."\r\n".implode(';', $values)."\r\n";

        $preview = $this->actingAs($cs)->post(route('complaints.import'), ['csv' => UploadedFile::fake()->createWithContent('bom-semicolon.csv', $csv)])
            ->assertOk();
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.monitoring'))->assertSessionHas('ok');

        $this->assertDatabaseHas('complaints', ['waybill_no' => 'WB-BOM-1', 'third_party_waybill' => '3PL-BOM-1', 'agent_id' => 'AG-BOM-1', 'description' => 'Paket belum sampai.']);
    }

    public function test_cs_reports_missing_required_header_by_name(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $csv = "No. Resi Wahana,No. Resi 3PL *,Nama Agen *,ID Agen *,Kota Asal Agen *,Tujuan Pengiriman *,Tanggal Resi Dibuat *,Kode Kantor Tujuan *,Status Terakhir *,Keluhan *\r\n"
            ."WB-MISSING-HEADER,3PL-MISS,Agen,AG-MISS,Bekasi,Semarang,2026-10-14,BKS-01,Dalam pengiriman,Paket rusak\r\n";

        $this->actingAs($cs)->post(route('complaints.import'), ['csv' => UploadedFile::fake()->createWithContent('missing-header.csv', $csv)])
            ->assertRedirect()->assertSessionHasErrors('csv');
        $this->assertStringContainsString('header csv tidak sesuai template', mb_strtolower(session('errors')->first('csv')));
        $this->assertDatabaseCount('complaints', 0);
    }

    public function test_cs_accepts_older_csv_template_and_ignores_the_legacy_threepl_name_column(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $csv = "No. Resi Wahana *,Nama 3PL *,Nama Agen *,ID Agen *,Kota Asal Agen *,Tujuan Pengiriman *,Tanggal Resi Dibuat *,Kode Kantor Tujuan *,Status Terakhir *,Jenis Komplain *,Keluhan *\r\n"
            ."WB-LEGACY-TEMPLATE,Vendor Lama,Agen Contoh,AG-LEGACY,Bekasi,Semarang,2026-10-14,BKS-01,Dalam pengiriman,Damage,Paket rusak.\r\n";

        $preview = $this->actingAs($cs)->post(route('complaints.import'), [
            'csv' => UploadedFile::fake()->createWithContent('legacy-template.csv', $csv),
        ])->assertOk();
        $this->assertTrue($preview->viewData('rows')[0]['valid']);

        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.monitoring'));

        $complaint = Complaint::query()->where('waybill_no', 'WB-LEGACY-TEMPLATE')->firstOrFail();
        $this->assertNull($complaint->third_party_waybill);
        $this->assertNull($complaint->recommended_vendor_id);
    }

    public function test_cs_rejects_blank_required_data_and_duplicate_resi_without_partial_duplicate_ticket(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $header = 'No. Resi Wahana,No. Resi 3PL *,Nama Agen *,ID Agen *,Kota Asal Agen *,Tujuan Pengiriman *,Tanggal Resi Dibuat *,Kode Kantor Tujuan *,Status Terakhir *,Jenis Komplain *,Keluhan *';
        $blank = $header."\r\nWB-BLANK,3PL-BLANK,,AG-BLANK,Bekasi,Semarang,2026-10-14,BKS-01,Dalam pengiriman,Damage,Paket rusak\r\n";
        $this->actingAs($cs)->post(route('complaints.import'), ['csv' => UploadedFile::fake()->createWithContent('blank-required.csv', $blank)])
            ->assertOk()->assertViewHas('rows', fn (array $rows) => count($rows) === 1 && $rows[0]['valid'] === false);
        $this->assertDatabaseCount('complaints', 0);

        $valid = $header."\r\nWB-DUPLICATE,3PL-DUP-1,Agen Contoh,AG-DUP-1,Bekasi,Semarang,2026-10-14,BKS-01,Dalam pengiriman,Damage,Deskripsi pertama.\r\n";
        $firstPreview = $this->post(route('complaints.import'), ['csv' => UploadedFile::fake()->createWithContent('first.csv', $valid)])->assertOk();
        $this->post(route('complaints.import.confirm'), ['token' => $firstPreview->viewData('token')])->assertRedirect();
        $duplicatePreview = $this->post(route('complaints.import'), ['csv' => UploadedFile::fake()->createWithContent('duplicate.csv', $valid)])
            ->assertOk()->assertViewHas('rows', fn (array $rows) => count($rows) === 1 && $rows[0]['valid'] === false);
        $this->assertDatabaseCount('complaints', 1);
    }

    public function test_vm_accepts_bom_and_reordered_headers_and_rejects_missing_required_headers(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $headers = [' DESKRIPSI / KELUHAN ', 'Jenis Komplain', 'Alamat / Lokasi Keluhan', 'No. Resi 3PL *', 'No. Resi Wahana'];
        $csv = "\xEF\xBB\xBF".implode(',', $headers)."\r\nPaket rusak.,Damage,Bekasi,3PL-VM-BOM,WB-VM-BOM\r\n";
        $preview = $this->actingAs($vm)->post(route('complaints.import'), ['csv' => UploadedFile::fake()->createWithContent('vm-bom.csv', $csv)])
            ->assertOk()->assertViewHas('rows', fn (array $rows) => count($rows) === 1 && $rows[0]['valid'] === true);
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])->assertRedirect(route('complaints.list'));
        $this->assertDatabaseHas('complaints', ['waybill_no' => 'WB-VM-BOM', 'third_party_waybill' => '3PL-VM-BOM', 'source' => 'VM', 'created_by' => $vm->id]);

        $badCsv = "No. Resi Wahana,Deskripsi / Keluhan\nWB-VM-BAD,Paket rusak\n";
        $this->post(route('complaints.import'), ['csv' => UploadedFile::fake()->createWithContent('vm-missing.csv', $badCsv)])
            ->assertSessionHasErrors('csv');
        $this->assertDatabaseCount('complaints', 1);
    }
}
