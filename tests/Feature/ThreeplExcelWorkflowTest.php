<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ComplaintWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExcelFixture;
use Tests\TestCase;

class ThreeplExcelWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_threepl_xlsx_preview_updates_only_its_assigned_ticket(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vendor = Vendor::create(['name' => 'IDX', 'code' => 'IDX', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id, 'active' => true]);
        $ticket = Complaint::create([
            'ticket_no' => 'WCM-TEST-3PL-XLSX', 'waybill_no' => 'WB-3PL-XLSX',
            'third_party_waybill' => 'TP-3PL-XLSX', 'complaint_location' => 'Bekasi',
            'category' => 'Damage', 'description' => 'Paket rusak.', 'source' => 'VM',
            'created_by' => $cs->id, 'verified_by' => $vm->id, 'status' => 'Siap Assignment', 'priority' => 'High',
        ]);
        app(ComplaintWorkflowService::class)->assign($ticket, $vm, $vendor, 24, 'Periksa paket.', null, 'High');
        $ticket->update(['accepted_at' => now(), 'accepted_by' => $threepl->id, 'threepl_status' => 'Sedang Ditangani']);

        $headers = \App\Http\Controllers\ThreeplHandlingImportController::CSV_HEADERS;
        $rows = [$headers, [$ticket->ticket_no, 'Pengecekan POD', '', 'POD sudah diperiksa.', 'Kirim hasil ke VM.', '', '', '', '']];
        $response = $this->actingAs($threepl)->post(route('3pl.handling.import.preview.submit'), [
            'excel_file' => ExcelFixture::upload('progress.xlsx', $rows),
        ])->assertRedirect();
        preg_match('#/3pl/handling/import/preview/([a-f0-9]{48})#', $response->headers->get('Location'), $matches);
        $token = $matches[1];

        $this->get(route('3pl.handling.import.preview', $token))->assertOk()->assertSee('Pratinjau Import Excel')->assertSee('WCM-TEST-3PL-XLSX');
        $this->post(route('3pl.handling.import'), ['preview_token' => $token])->assertRedirect(route('3pl.monitoring'))
            ->assertSessionHas('import_result.succeeded', 1);

        $this->assertDatabaseCount('complaints', 1);
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'vendor_id' => $vendor->id, 'status' => 'Submitted', 'investigation' => 'POD sudah diperiksa.', 'input_method' => 'excel']);
        $this->assertSame('Sedang Ditangani', $ticket->fresh()->threepl_status);

        $again = $this->actingAs($threepl)->post(route('3pl.handling.import.preview.submit'), [
            'excel_file' => ExcelFixture::upload('progress-again.xlsx', $rows),
        ])->assertRedirect();
        preg_match('#/3pl/handling/import/preview/([a-f0-9]{48})#', $again->headers->get('Location'), $againMatches);
        $this->post(route('3pl.handling.import'), ['preview_token' => $againMatches[1]])
            ->assertRedirect(route('3pl.monitoring'))->assertSessionHas('import_result.succeeded', 1);
        $this->assertSame(2, $ticket->handlings()->where('status', 'Submitted')->count());
        $this->assertSame(1, Complaint::whereKey($ticket->id)->count());
    }

    public function test_threepl_xls_preview_updates_its_assigned_ticket(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vendor = Vendor::create(['name' => 'IDX XLS', 'code' => 'IDXXLS', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id, 'active' => true]);
        $ticket = Complaint::create([
            'ticket_no' => 'WCM-TEST-3PL-XLS', 'waybill_no' => 'WB-3PL-XLS', 'third_party_waybill' => 'TP-3PL-XLS',
            'complaint_location' => 'Bekasi', 'agent_name' => 'Agen XLS', 'agent_city' => 'Bekasi',
            'destination' => 'Jakarta', 'waybill_date' => now()->toDateString(), 'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman', 'category' => 'Damage', 'description' => 'Paket rusak.', 'source' => 'VM',
            'created_by' => $cs->id, 'verified_by' => $vm->id, 'status' => 'Siap Assignment', 'priority' => 'High',
        ]);
        app(ComplaintWorkflowService::class)->assign($ticket, $vm, $vendor, 24, 'Periksa paket.', null, 'High');
        $ticket->update(['accepted_at' => now(), 'accepted_by' => $threepl->id, 'threepl_status' => 'Sedang Ditangani']);

        $rows = [
            \App\Http\Controllers\ThreeplHandlingImportController::CSV_HEADERS,
            [$ticket->ticket_no, 'Pengecekan POD', '', 'POD diperiksa melalui XLS.', 'Kirim hasil ke VM.', '', '', '', ''],
        ];
        $response = $this->actingAs($threepl)->post(route('3pl.handling.import.preview.submit'), [
            'excel_file' => ExcelFixture::uploadXls('progress.xls', $rows),
        ])->assertRedirect();
        preg_match('#/3pl/handling/import/preview/([a-f0-9]{48})#', $response->headers->get('Location'), $matches);

        $this->get(route('3pl.handling.import.preview', $matches[1]))->assertOk()->assertSee('WCM-TEST-3PL-XLS');
        $this->post(route('3pl.handling.import'), ['preview_token' => $matches[1]])
            ->assertRedirect(route('3pl.monitoring'))->assertSessionHas('import_result.succeeded', 1);
        $this->assertDatabaseHas('complaint_handlings', [
            'complaint_id' => $ticket->id, 'status' => 'Submitted', 'investigation' => 'POD diperiksa melalui XLS.', 'input_method' => 'excel',
        ]);
    }
}
