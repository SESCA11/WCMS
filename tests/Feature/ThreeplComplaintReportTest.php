<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ThreeplComplaintReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_threepl_can_open_input_page_and_other_roles_cannot(): void
    {
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX-RPT', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $cs = User::factory()->create(['role' => 'cs']);

        $this->actingAs($threepl)->get(route('3pl.input'))->assertOk()->assertSee('Kirim Laporan Kendala');
        $this->actingAs($cs)->get(route('3pl.input'))->assertForbidden();
    }

    public function test_threepl_report_is_saved_with_secure_evidence_and_notifies_recipient(): void
    {
        Storage::fake('public');
        $vendor = Vendor::create(['name' => 'SAPX Express', 'code' => 'SAPX-RPT', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $file = UploadedFile::fake()->create('proof.pdf', 120, 'application/pdf');

        $response = $this->actingAs($threepl)->post(route('3pl.input.store'), [
            'waybill_no' => 'WAHANA-001',
            'vendor_waybill' => 'VENDOR-001',
            'issue_type' => 'Penerima Tidak Merespons',
            'details' => 'Kurir sudah mencoba menghubungi penerima sebanyak dua kali.',
            'evidence' => $file,
        ]);

        $response->assertRedirect(route('3pl.input'))->assertSessionHas('ok');
        $ticket = Complaint::query()->where('source', '3PL')->firstOrFail();
        $this->assertSame('WCM-3PL-001', $ticket->ticket_no);
        $this->assertSame($vendor->id, $ticket->vendor_id);
        $this->assertSame($vendor->id, $ticket->reporting_vendor_id);
        $this->assertSame($threepl->id, $ticket->created_by);
        Storage::disk('public')->assertExists($ticket->evidences()->firstOrFail()->path);
        $this->assertDatabaseHas('activity_logs', ['action' => 'complaint_created', 'complaint_id' => $ticket->id, 'user_id' => $threepl->id]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $cs->id, 'type' => 'App\\Notifications\\ComplaintNotification']);
        $this->actingAs($threepl)->get(route('3pl.monitoring'))->assertOk()->assertSee($ticket->ticket_no);
        $this->actingAs($cs)->get(route('customer-followups.index'))->assertOk()->assertSee($ticket->ticket_no);
        $this->actingAs($vm)->get(route('complaints.list'))->assertOk()->assertSee('SAPX Express')->assertSee($ticket->ticket_no);
        $this->actingAs($vm)->get(route('vm.monitoring'))->assertOk()->assertSee('SAPX Express')->assertSee($ticket->ticket_no);
        $this->actingAs($vm)->get(route('complaints.show', $ticket))->assertOk()
            ->assertSee('3PL Pelapor')->assertSee('SAPX Express')->assertSee($threepl->name)->assertSee('Nama Petugas Penginput');
        $this->actingAs($threepl)->post(route('3pl.input.store'), [
            'waybill_no' => 'WAHANA-001-VM',
            'vendor_waybill' => 'VENDOR-001-VM',
            'issue_type' => 'Salah Rute',
            'details' => 'Paket diarahkan ke hub yang tidak sesuai dengan tujuan pengiriman.',
        ])->assertRedirect();
        $vmTicket = Complaint::query()->where('category', 'Salah Rute')->firstOrFail();
        $this->actingAs($vm)->get(route('vm.monitoring'))->assertOk()->assertDontSee('Laporan Kendala Masuk')->assertSee($vmTicket->ticket_no);
    }

    public function test_active_duplicate_report_is_rejected_without_creating_a_second_record(): void
    {
        $vendor = Vendor::create(['name' => 'JNT Express', 'code' => 'JNT-RPT', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $payload = [
            'waybill_no' => 'WAHANA-002',
            'vendor_waybill' => 'VENDOR-002',
            'issue_type' => 'Salah Rute',
            'details' => 'Paket terbaca menuju hub yang tidak sesuai dengan rute tujuan.',
        ];

        $this->actingAs($threepl)->post(route('3pl.input.store'), $payload)->assertRedirect();
        $this->actingAs($threepl)->from(route('3pl.input'))->post(route('3pl.input.store'), $payload)->assertSessionHasErrors('waybill_no');
        $this->assertSame(1, Complaint::where('source', '3PL')->count());
    }

    public function test_threepl_waybills_are_optional(): void
    {
        $vendor = Vendor::create(['name' => 'Ninja Express', 'code' => 'NINJA-RPT', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);

        $this->actingAs($threepl)->post(route('3pl.input.store'), [
            'issue_type' => 'Lainnya',
            'other_issue' => 'Kendala operasional lain',
            'details' => 'Kendala dilaporkan tanpa nomor resi karena data resi belum tersedia.',
        ])->assertRedirect(route('3pl.input'))->assertSessionHas('ok');

        $this->assertDatabaseHas('complaints', [
            'vendor_id' => $vendor->id,
            'source' => '3PL',
            'waybill_no' => null,
            'third_party_waybill' => null,
        ]);
        $this->assertSame(0, DB::table('complaint_reports')->count());
    }

    public function test_threepl_can_search_only_resi_data_from_its_vendor(): void
    {
        $vendor = Vendor::create(['name' => 'Lion Express', 'code' => 'LION-RPT', 'active' => true]);
        $otherVendor = Vendor::create(['name' => 'Other Express', 'code' => 'OTHER-RPT', 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $owner = User::factory()->create(['role' => '3pl', 'vendor_id' => $otherVendor->id]);

        Complaint::create([
            'ticket_no' => 'TKT-RESI-LION', 'waybill_no' => 'W-LION-001', 'third_party_waybill' => 'V-LION-001',
            'category' => 'Salah Rute', 'description' => 'Data resi milik vendor yang sedang digunakan.', 'source' => '3PL',
            'status' => 'New', 'vendor_id' => $vendor->id, 'created_by' => $threepl->id,
        ]);
        Complaint::create([
            'ticket_no' => 'TKT-RESI-OTHER', 'waybill_no' => 'W-LION-001', 'third_party_waybill' => 'V-OTHER-001',
            'category' => 'Salah Rute', 'description' => 'Data resi vendor lain tidak boleh terlihat.', 'source' => '3PL',
            'status' => 'New', 'vendor_id' => $otherVendor->id, 'created_by' => $owner->id,
        ]);

        $this->actingAs($threepl)->get(route('3pl.input.waybills', ['q' => 'W-LION-001']))
            ->assertOk()
            ->assertJsonPath('data.0.ticket_no', 'TKT-RESI-LION')
            ->assertJsonMissing(['ticket_no' => 'TKT-RESI-OTHER']);
    }
}
