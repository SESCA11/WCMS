<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\ExcelFixture;
use Tests\TestCase;

class ComplaintExcelImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_cs_and_vm_download_role_specific_xlsx_templates_with_text_waybill_columns(): void
    {
        Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);

        $csResponse = $this->actingAs($cs)->get(route('complaints.template'))->assertOk();
        $this->assertStringStartsWith('PK', $csResponse->streamedContent());
        $csSheet = $this->loadWorkbook($csResponse->streamedContent())->getSheet(0);
        $this->assertSame('No. Resi Wahana *', $csSheet->getCell('A1')->getValue());
        $this->assertSame('Nama 3PL *', $csSheet->getCell('C1')->getValue());
        $this->assertSame('@', $csSheet->getStyle('A2')->getNumberFormat()->getFormatCode());
        $this->assertSame('A2', $csSheet->getFreezePane());

        $vmResponse = $this->actingAs($vm)->get(route('complaints.template'))->assertOk();
        $vmSheet = $this->loadWorkbook($vmResponse->streamedContent())->getSheet(0);
        $this->assertSame(['No. Resi Wahana *', 'No. Resi 3PL *', 'Nama 3PL *', 'Alamat / Lokasi Keluhan', 'Jenis Komplain', 'Deskripsi / Keluhan'], $vmSheet->rangeToArray('A1:F1', null, true, false)[0]);
    }

    public function test_cs_can_preview_and_import_xlsx_with_leading_zero_resi_and_active_threepl(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $headers = array_keys(\App\Services\ComplaintCsvFormat::CS_HEADER_FIELDS);
        $rows = [
            $headers,
            ['000012345678', '', 'IDX Express', 'Agen Excel', '0000192', 'Bekasi', 'Semarang', '14/10/2026', 'PIC Excel', 'SMG-01', 'Dalam pengiriman', 'Damage', 'Paket rusak.'],
        ];

        $preview = $this->actingAs($cs)->post(route('complaints.import'), [
            'excel_file' => ExcelFixture::upload('complaints.xlsx', $rows, true),
        ])->assertOk()->assertViewHas('rows', fn (array $items) => count($items) === 1 && $items[0]['valid']);
        $this->assertSame(0, Complaint::query()->count(), 'Preview must never create tickets.');
        $this->assertDatabaseMissing('ticket_number_sequences', ['period' => now()->format('Y-m')]);
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.monitoring'))
            ->assertSessionHas('ok', 'Import selesai: 1 berhasil, 0 gagal.');

        $complaint = Complaint::query()->where('waybill_no', '000012345678')->firstOrFail();
        $this->assertSame('0000192', $complaint->agent_id);
        $this->assertSame($vendor->id, $complaint->recommended_vendor_id);
        $this->assertSame($cs->id, $complaint->created_by);
        $this->assertSame('CS', $complaint->source);
        $this->assertSame('PIC Excel', $complaint->pic);
        $this->assertNotEmpty($complaint->ticket_no);
        $this->actingAs($cs)->get(route('complaints.show', $complaint))->assertOk()->assertSee('PIC Excel');
        $this->actingAs($vm)->get(route('complaints.list'))->assertOk()->assertSee($complaint->ticket_no)->assertSee('PIC Excel');
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])->assertNotFound();
        $this->assertSame(1, Complaint::query()->count(), 'Reusing a completed import token must not duplicate tickets.');
        $export = $this->actingAs($vm)->get(route('complaints.export.csv'))->assertOk();
        $this->assertStringContainsString('PIC Excel', $export->streamedContent());
    }

    public function test_cs_preview_rejects_unknown_or_inactive_threepl_without_saving(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        Vendor::create(['name' => 'Vendor Nonaktif', 'code' => 'OFF', 'active' => false]);
        $rows = [
            array_keys(\App\Services\ComplaintCsvFormat::CS_HEADER_FIELDS),
            ['WB-INACTIVE', '', 'OFF', 'Agen', 'AG-1', 'Bekasi', 'Semarang', '14/10/2026', 'PIC', 'Dalam pengiriman', 'Damage', 'Paket rusak.'],
        ];

        $preview = $this->actingAs($cs)->post(route('complaints.import'), [
            'excel_file' => ExcelFixture::upload('invalid-vendor.xlsx', $rows),
        ])->assertOk();

        $this->assertFalse($preview->viewData('rows')[0]['valid']);
        $this->assertStringContainsString('tidak ditemukan atau tidak aktif', implode(' ', $preview->viewData('rows')[0]['errors']));
        $this->assertDatabaseCount('complaints', 0);
    }

    public function test_vm_can_preview_and_import_xlsx_and_non_xlsx_upload_is_rejected(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $rows = [
            array_keys(\App\Services\VmComplaintCsvImportService::HEADER_FIELDS),
            ['00000087', '0000991', 'IDX Express', 'Bekasi', 'Damage', 'Paket perlu diperiksa.'],
        ];

        $preview = $this->actingAs($vm)->post(route('complaints.import'), [
            'excel_file' => ExcelFixture::upload('vm-tickets.xlsx', $rows),
        ])->assertOk()->assertViewHas('rows', fn (array $items) => count($items) === 1 && $items[0]['valid']);
        $this->assertSame(0, Complaint::query()->count(), 'Preview must never create VM tickets.');
        $this->assertDatabaseMissing('ticket_number_sequences', ['period' => now()->format('Y-m')]);
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.list'));
        $this->assertDatabaseHas('complaints', ['waybill_no' => '00000087', 'third_party_waybill' => '0000991', 'source' => 'VM', 'created_by' => $vm->id]);

        $this->post(route('complaints.import'), [
            'excel_file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('tickets.csv', "a,b\n1,2\n"),
        ])->assertSessionHasErrors('excel_file');
    }

    public function test_cs_import_saves_valid_rows_and_reports_invalid_rows_and_ignores_blank_template_rows(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $headers = array_keys(\App\Services\ComplaintCsvFormat::CS_HEADER_FIELDS);
        $valid = ['WB-VALID', '', 'IDX Express', 'Agen', 'AG-1', 'Bekasi', 'Semarang', new \DateTimeImmutable('2026-10-14'), 'PIC', 'SMG-01', 'Dalam pengiriman', 'Damage', 'Keluhan valid'];
        $invalid = ['WB-INVALID', '', 'IDX Express', 'Agen', 'AG-2', 'Bekasi', 'Semarang', '2026-10-14', 'PIC', 'SMG-01', 'Dalam pengiriman', 'Kategori Tidak Ada', 'Resi dengan kategori salah'];
        $preview = $this->actingAs($cs)->post(route('complaints.import'), [
            'excel_file' => ExcelFixture::upload('mixed-cs.xlsx', [$headers, $valid, array_fill(0, 13, '-'), $invalid], false, 501),
        ])->assertOk();

        $this->assertTrue($preview->viewData('rows')[0]['valid'], $preview->viewData('rows')[0]['values']['waybill_date'].' / '.implode(' ', $preview->viewData('rows')[0]['errors']));
        $this->assertFalse($preview->viewData('rows')[1]['valid']);
        $this->assertSame(1, $preview->viewData('ignoredBlankRows'));
        $this->assertSame('2026-10-14', $preview->viewData('rows')[0]['values']['waybill_date']);
        $preview->assertDontSee('class="complaint-submit-button" disabled', false);
        $this->assertDatabaseCount('complaints', 0);
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.monitoring'))
            ->assertSessionHas('ok', 'Import selesai: 1 berhasil, 1 gagal.');
        $this->assertDatabaseHas('complaints', ['waybill_no' => 'WB-VALID']);
        $this->assertDatabaseMissing('complaints', ['waybill_no' => 'WB-INVALID']);
        $this->assertDatabaseCount('complaints', 1);
    }

    public function test_cs_duplicate_waybill_is_rejected_across_categories_and_3pl_name_ignores_case_and_spacing(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        Vendor::create(['name' => 'J&T', 'code' => 'JNT', 'active' => true]);
        $headers = array_keys(\App\Services\ComplaintCsvFormat::CS_HEADER_FIELDS);
        $makeRow = fn (string $category) => ['WB-DUP', '', '  j&t  ', 'Agen', 'AG-1', 'Bekasi', 'Semarang', '14/10/2026', 'PIC', 'SMG-01', 'Dalam pengiriman', $category, 'Keluhan'];
        $preview = $this->actingAs($cs)->post(route('complaints.import'), [
            'excel_file' => ExcelFixture::upload('duplicate-cs.xlsx', [$headers, $makeRow('Damage'), $makeRow('Stuck')]),
        ])->assertOk();

        $rows = $preview->viewData('rows');
        $this->assertTrue($rows[0]['valid']);
        $this->assertFalse($rows[1]['valid']);
        $this->assertStringContainsString('No. Resi Wahana', implode(' ', $rows[1]['errors']));
        $this->assertSame(1, $rows[0]['values']['recommended_vendor_id']);
    }

    public function test_cs_preview_counts_two_real_rows_and_ignores_formatted_trailing_template_rows(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $headers = array_keys(\App\Services\ComplaintCsvFormat::CS_HEADER_FIELDS);
        $makeRow = fn (string $waybill) => [$waybill, '', 'IDX Express', 'Agen', 'AG-1', 'Bekasi', 'Semarang', '14/10/2026', 'PIC', 'SMG-01', 'Dalam pengiriman', 'Damage', 'Keluhan'];

        $preview = $this->actingAs($cs)->post(route('complaints.import'), [
            'excel_file' => ExcelFixture::upload('two-real-rows.xlsx', [$headers, $makeRow('WB-TWO-1'), $makeRow('WB-TWO-2')], false, 501),
        ])->assertOk();

        $this->assertCount(2, $preview->viewData('rows'));
        $this->assertSame(2, collect($preview->viewData('rows'))->where('valid', true)->count());
        $this->assertSame(0, $preview->viewData('ignoredBlankRows'));
    }

    public function test_cs_rejects_waybill_already_in_database_regardless_of_category(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        Complaint::create(['ticket_no' => 'EXISTING-1', 'waybill_no' => 'WB-EXISTS', 'category' => 'Stuck', 'description' => 'Existing', 'created_by' => $cs->id, 'source' => 'CS', 'status' => 'New']);
        $headers = array_keys(\App\Services\ComplaintCsvFormat::CS_HEADER_FIELDS);
        $row = ['WB-EXISTS', '', 'IDX Express', 'Agen', 'AG-1', 'Bekasi', 'Semarang', '2026-10-14', 'PIC', 'SMG-01', 'Dalam pengiriman', 'Damage', 'Keluhan'];
        $preview = $this->actingAs($cs)->post(route('complaints.import'), [
            'excel_file' => ExcelFixture::upload('db-duplicate.xlsx', [$headers, $row]),
        ])->assertOk();

        $this->assertFalse($preview->viewData('rows')[0]['valid']);
        $this->assertStringContainsString('sudah terdaftar di database', implode(' ', $preview->viewData('rows')[0]['errors']));
        $this->assertDatabaseCount('complaints', 1);
    }

    public function test_vm_import_does_not_save_any_row_when_preview_contains_invalid_data(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $headers = array_keys(\App\Services\VmComplaintCsvImportService::HEADER_FIELDS);
        $valid = ['WB-VM-VALID', 'TP-VM-VALID', 'IDX Express', 'Bekasi', 'Damage', 'Keluhan valid'];
        $invalid = ['WB-VM-INVALID', 'TP-VM-INVALID', 'VENDOR-TIDAK-AKTIF', 'Bekasi', 'Damage', 'Keluhan invalid'];
        $preview = $this->actingAs($vm)->post(route('complaints.import'), [
            'excel_file' => ExcelFixture::upload('mixed-vm.xlsx', [$headers, $valid, $invalid]),
        ])->assertOk();

        $this->assertTrue($preview->viewData('rows')[0]['valid']);
        $this->assertFalse($preview->viewData('rows')[1]['valid']);
        $preview->assertSee('class="complaint-submit-button" disabled', false);
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertOk()->assertSee('Masih ada baris tidak valid');
        $this->assertDatabaseCount('complaints', 0);
        $this->assertDatabaseMissing('ticket_number_sequences', ['period' => now()->format('Y-m')]);
    }

    public function test_vm_can_preview_and_import_legacy_xls_workbook(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $rows = [
            array_keys(\App\Services\VmComplaintCsvImportService::HEADER_FIELDS),
            ['00000088', '0000992', 'IDX Express', 'Bekasi', 'Damage', 'Paket perlu diperiksa.'],
        ];

        $preview = $this->actingAs($vm)->post(route('complaints.import'), [
            'excel_file' => ExcelFixture::uploadXls('vm-tickets.xls', $rows),
        ])->assertOk()->assertViewHas('rows', fn (array $items) => count($items) === 1 && $items[0]['valid']);

        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.list'));
        $this->assertDatabaseHas('complaints', [
            'waybill_no' => '00000088',
            'third_party_waybill' => '0000992',
            'source' => 'VM',
            'created_by' => $vm->id,
        ]);
    }

    public function test_cs_manual_form_has_dynamic_threepl_field(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $this->actingAs($cs)->get(route('complaints.create'))
            ->assertOk()
            ->assertSee('name="waybill_no"', false)
            ->assertSee('name="recommended_vendor_id"', false);
    }

    public function test_cs_and_vm_manual_tickets_persist_the_selected_active_threepl(): void
    {
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);

        $this->actingAs($cs)->post(route('complaints.store'), [
            'waybill_no' => 'WB-CS-MANUAL-3PL', 'third_party_waybill' => '', 'recommended_vendor_id' => $vendor->id,
            'agent_name' => 'Agen CS', 'agent_id' => '0000019', 'agent_city' => 'Bekasi', 'destination' => 'Semarang',
            'waybill_date' => '2026-11-04', 'pic' => 'PIC CS', 'office_code' => 'SMG-01',
            'last_status' => 'Dalam pengiriman', 'category' => 'Damage', 'description' => 'Paket rusak.',
        ])->assertRedirect(route('complaints.monitoring'));
        $csTicket = Complaint::query()->where('waybill_no', 'WB-CS-MANUAL-3PL')->firstOrFail();
        $this->assertSame($vendor->id, $csTicket->recommended_vendor_id);

        $this->actingAs($vm)->post(route('complaints.store'), [
            'waybill_no' => 'WB-VM-MANUAL-3PL', 'third_party_waybill' => 'TP-VM-MANUAL-3PL', 'recommended_vendor_id' => $vendor->id,
            'complaint_location' => 'Bekasi', 'category' => 'Damage', 'description' => 'Paket perlu diperiksa.',
        ])->assertRedirect(route('complaints.list'));
        $vmTicket = Complaint::query()->where('waybill_no', 'WB-VM-MANUAL-3PL')->firstOrFail();
        $this->assertSame($vendor->id, $vmTicket->recommended_vendor_id);
    }

    private function loadWorkbook(string $contents): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'wcms-template-test-');
        file_put_contents($path, $contents);
        try {
            return IOFactory::load($path);
        } finally {
            @unlink($path);
        }
    }
}
