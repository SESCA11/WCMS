<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Complaint;
use App\Models\Message;
use App\Services\ComplaintWorkflowService;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ThreeplAssignedWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_threepl_ticket_detail_shows_shared_conversation_and_notifies_vm_on_reply(): void
    {
        [$threepl, , $vm, $ticket] = $this->makeAssignedTicket();
        $cs = User::where('role', 'cs')->firstOrFail();
        $csMessage = Message::create(['complaint_id' => $ticket->id, 'user_id' => $cs->id, 'body' => 'Informasi dari CS yang boleh dibaca 3PL.']);
        $vmMessage = Message::create(['complaint_id' => $ticket->id, 'user_id' => $vm->id, 'body' => 'Mohon koordinasikan pengecekan.', 'internal' => false]);
        $internalMessage = Message::create(['complaint_id' => $ticket->id, 'user_id' => $vm->id, 'body' => 'Catatan internal VM rahasia.', 'internal' => true]);

        $this->actingAs($threepl)->get(route('3pl.handling.show', $ticket))->assertOk()
            ->assertSee('Riwayat Penanganan')->assertSee('Informasi dari CS yang boleh dibaca 3PL.')
            ->assertSee('Mohon koordinasikan pengecekan.')
            ->assertDontSee('Catatan internal VM rahasia.')
            ->assertSee('name="body"', false);
        $this->assertDatabaseHas('complaint_message_reads', ['message_id' => $csMessage->id, 'user_id' => $threepl->id]);
        $this->assertDatabaseHas('complaint_message_reads', ['message_id' => $vmMessage->id, 'user_id' => $threepl->id]);
        $this->assertDatabaseMissing('complaint_message_reads', ['message_id' => $internalMessage->id, 'user_id' => $threepl->id]);

        $this->post(route('complaints.message', $ticket), ['body' => 'Hasil awal sudah kami cek.'])->assertRedirect();
        $this->post(route('complaints.message', $ticket), ['body' => 'Tindak lanjut kedua untuk tiket yang sama.'])->assertRedirect();
        $this->assertDatabaseHas('complaint_messages', ['complaint_id' => $ticket->id, 'user_id' => $threepl->id, 'body' => 'Hasil awal sudah kami cek.', 'internal' => false]);
        $this->assertSame(2, Message::where('complaint_id', $ticket->id)->where('user_id', $threepl->id)->count());
        $this->assertSame(2, $vm->fresh()->notifications()->where('data->complaint_id', $ticket->id)->where('data->title', 'like', 'Pesan baru%')->count());
        $this->actingAs($vm)->get(route('complaints.show', $ticket))->assertOk()->assertSee('Hasil awal sudah kami cek.')->assertSee('Tindak lanjut kedua untuk tiket yang sama.');
        $threeplMessage = Message::query()->where('complaint_id', $ticket->id)->where('user_id', $threepl->id)->firstOrFail();
        $this->assertDatabaseHas('complaint_message_reads', ['message_id' => $threeplMessage->id, 'user_id' => $vm->id]);
    }

    public function test_threepl_dashboard_counts_closed_assignments_and_excludes_other_vendors(): void
    {
        [$threepl, $vendor, $vm, $closedTicket] = $this->makeAssignedTicket();
        $closedTicket->update(['status' => 'Closed', 'closed_at' => now()]);
        $otherVendor = Vendor::create(['name' => 'Vendor Lain', 'code' => 'V-LAIN', 'active' => true]);
        $otherThreepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $otherVendor->id]);
        $otherTicket = Complaint::create(['ticket_no' => 'OTHER-CLOSED', 'category' => 'Damage', 'description' => 'Tiket vendor lain.', 'source' => 'CS', 'created_by' => User::where('role', 'cs')->firstOrFail()->id, 'vendor_id' => $otherVendor->id, 'status' => 'Closed', 'closed_at' => now()]);
        Assignment::create(['complaint_id' => $otherTicket->id, 'vendor_id' => $otherVendor->id, 'assigned_by' => $vm->id, 'instruction' => 'Vendor lain.', 'assigned_at' => now(), 'deadline' => now()->addDay()]);

        $dashboard = $this->actingAs($threepl)->get(route('dashboard'))->assertOk();
        $this->assertSame(1, $dashboard->viewData('stats')['total']);
        $this->assertSame(1, $dashboard->viewData('stats')['closed']);
        $this->assertNotSame($threepl->vendor_id, $otherThreepl->vendor_id);
    }

    public function test_vm_assignment_moves_the_same_ticket_through_threepl_queues_until_final_close(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $vendor = Vendor::create(['name' => 'Vendor Assigned '.uniqid(), 'code' => 'VA'.strtoupper(substr(uniqid(), -6)), 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $ticket = Complaint::create([
            'ticket_no' => 'ASSIGNED-'.strtoupper(uniqid()), 'waybill_no' => 'WB-'.strtoupper(uniqid()),
            'agent_name' => 'Agen Contoh', 'agent_id' => 'AG-'.uniqid(), 'agent_city' => 'Bekasi',
            'destination' => 'Semarang', 'waybill_date' => now()->subDay()->toDateString(),
            'office_code' => 'BKS-01', 'last_status' => 'Dalam pengiriman', 'category' => 'Damage',
            'description' => 'Paket perlu ditelusuri.', 'source' => 'CS', 'created_by' => $cs->id,
            'status' => 'Siap Assignment', 'verified_by' => $vm->id, 'priority' => 'High',
        ]);

        app(ComplaintWorkflowService::class)->assign($ticket, $vm, $vendor, 24, 'Periksa paket dan hubungi kurir.', null, 'High');
        $ticket->refresh();
        $this->assertSame('Dalam Penanganan', $ticket->status);
        $this->assertSame('Baru', $ticket->threepl_status);
        $this->assertSame(1, $ticket->assignments()->count());
        $this->assertSame(1, $threepl->fresh()->unreadNotifications()->count());

        $this->actingAs($threepl)->get(route('3pl.complaints'))->assertViewHas('complaints', fn ($complaints) => $complaints->contains('ticket_no', $ticket->ticket_no));
        $this->get(route('3pl.monitoring'))->assertViewHas('complaints', fn ($complaints) => ! $complaints->contains('ticket_no', $ticket->ticket_no));
        $this->get(route('notifications.live'))->assertJsonPath('task_counts.complaints', 1)->assertJsonPath('task_counts.monitoring', 0);

        $progress = ['action_detail' => 'Kurir dihubungi.', 'action' => 'Koordinasi dengan Kurir', 'investigation' => 'Paket sedang ditelusuri.', 'follow_up' => 'Menunggu pembaruan kurir.'];
        $this->post(route('3pl.handling.save', $ticket), $progress + ['intent' => 'progress', 'source' => 'manual'])->assertRedirect();
        $this->assertSame(1, Complaint::whereKey($ticket->id)->count());
        $this->get(route('3pl.complaints'))->assertViewHas('complaints', fn ($complaints) => $complaints->contains('ticket_no', $ticket->ticket_no));
        $this->get(route('3pl.monitoring'))->assertViewHas('complaints', fn ($complaints) => $complaints->contains('ticket_no', $ticket->ticket_no));
        $this->get(route('notifications.live'))->assertJsonPath('task_counts.complaints', 1)->assertJsonPath('task_counts.monitoring', 1);

        $reply = $progress + ['investigation' => 'Kurir menemukan paket dan penerima sudah dihubungi.'];
        $this->post(route('3pl.handling.save', $ticket), $reply + [
            'intent' => 'submit', 'source' => 'manual', 'evidence_method' => 'file',
            'evidence_title' => 'Bukti pengecekan', 'evidence_file' => UploadedFile::fake()->create('pod.jpg', 10, 'image/jpeg'),
        ])->assertRedirect();
        $this->actingAs($vm)->post(route('complaints.review', $ticket), ['decision' => 'revise', 'note' => 'Mohon lampirkan hasil konfirmasi penerima.'])->assertRedirect();
        $this->actingAs($threepl)->get(route('3pl.monitoring'))->assertViewHas('complaints', fn ($complaints) => $complaints->contains('ticket_no', $ticket->ticket_no));

        $revised = $reply + ['investigation' => 'Penerima mengonfirmasi paket telah diterima.', 'follow_up' => 'Tidak ada tindak lanjut.'];
        $this->post(route('3pl.handling.save', $ticket), $revised + ['intent' => 'submit', 'source' => 'manual'])->assertRedirect();
        $this->actingAs($vm)->post(route('complaints.review', $ticket), ['decision' => 'close', 'note' => 'Hasil penanganan diterima.'])->assertRedirect();
        $this->assertSame('Closed', $ticket->fresh()->status);
        $this->actingAs($threepl)->get(route('3pl.monitoring'))->assertViewHas('complaints', fn ($complaints) => ! $complaints->contains('ticket_no', $ticket->ticket_no));
        $this->get(route('reports.index'))->assertSee($ticket->ticket_no);
        $this->assertSame(1, Complaint::whereKey($ticket->id)->count());
    }

    public function test_assignment_starts_work_and_progress_can_be_saved_then_sent_and_revised_without_losing_history(): void
    {
        [$threepl, $vendor, $vm, $ticket] = $this->makeAssignedTicket();

        $this->actingAs($threepl)->post(route('complaints.accept', $ticket))->assertRedirect();
        $ticket->refresh();
        $this->assertSame('On Process', $ticket->simpleStatusForRole('3pl'));
        $this->assertNotNull($ticket->accepted_at);
        $this->get(route('3pl.complaints'))->assertSee($ticket->ticket_no);
        $this->get(route('3pl.monitoring'))->assertViewHas('complaints', fn ($complaints) => $complaints->contains('ticket_no', $ticket->ticket_no));
        $this->assertSame(1, $vm->fresh()->notifications()->where('data->complaint_id', $ticket->id)->where('data->title', '3PL mulai menangani')->count());

        $progress = ['action_detail' => 'Menghubungi kurir dan memeriksa gudang.', 'action' => 'POD', 'investigation' => 'Paket sedang ditelusuri.'];
        $this->actingAs($threepl)->post(route('3pl.handling.save', $ticket), $progress + ['intent' => 'progress', 'source' => 'manual'])->assertRedirect();
        $this->assertSame('Dalam Penanganan', $ticket->fresh()->statusForRole('3pl'));
        $this->get(route('3pl.complaints'))->assertSee($ticket->ticket_no);
        $this->get(route('3pl.monitoring'))->assertSee($ticket->ticket_no);
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'action_detail' => $progress['action_detail'], 'status' => 'Progress']);
        $detailPage = $this->get(route('3pl.handling.show', $ticket))->assertOk()
            ->assertSee('Hasil Pengecekan')
            ->assertSee('Jenis Penanganan Lainnya')
            ->assertSee('value="Pengecekan POD (Proof of Delivery)"', false)
            ->assertSee('value="Penelusuran Paket"', false)
            ->assertSee('value="Pengecekan Hub / Transit"', false)
            ->assertSee('Push Hasil Penanganan ke VM')
            ->assertSee('Upload Bukti Penanganan');
        $this->assertSame($progress['action_detail'], $detailPage->viewData('draft')?->action_detail);

        $reply = $progress + ['investigation' => 'Kurir mengonfirmasi paket masih dalam proses pencarian.', 'handling_note' => 'Pemeriksaan awal selesai.'];
        $this->post(route('3pl.handling.save', $ticket), $reply + [
            'intent' => 'submit', 'source' => 'manual', 'evidence_method' => 'file',
            'evidence_title' => 'Bukti pengecekan', 'evidence_file' => UploadedFile::fake()->create('pod.jpg', 10, 'image/jpeg'),
        ])->assertRedirect();
        $this->assertSame('Menunggu Review', $ticket->fresh()->statusForRole('3pl'));
        $this->assertSame(1, $ticket->handlings()->where('status', 'Submitted')->count());
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'handling_note' => 'Pemeriksaan awal selesai.']);
        $reportId = $ticket->handlings()->where('status', 'Submitted')->value('id');
        $this->assertDatabaseHas('evidences', ['complaint_id' => $ticket->id, 'handling_id' => $reportId, 'title' => 'Bukti pengecekan']);
        $this->assertSame(3, $vm->fresh()->notifications()->where('data->complaint_id', $ticket->id)->count());
        $this->actingAs($vm)->get(route('vm.complaints.review', $ticket))->assertOk()
            ->assertSee('Riwayat Penanganan')
            ->assertSee('Status pemeriksaan VM')
            ->assertSee('Bukti pengecekan');
        $this->actingAs($threepl);
        $this->post(route('3pl.handling.save', $ticket), $reply + ['intent' => 'submit', 'source' => 'manual'])->assertSessionHasErrors('status');
        $this->assertSame(1, $ticket->handlings()->where('status', 'Submitted')->count());

        $this->actingAs($vm)->post(route('complaints.review', $ticket), ['decision' => 'revise', 'note' => 'Mohon lampirkan hasil konfirmasi penerima.'])->assertRedirect(route('vm.monitoring'));
        $this->assertSame('Perlu Revisi', $ticket->fresh()->statusForRole('3pl'));
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'review_status' => 'Revision Requested', 'revision_reason' => 'Mohon lampirkan hasil konfirmasi penerima.']);
        $this->get(route('vm.complaints.review', $ticket))->assertOk()->assertSee('Mohon lampirkan hasil konfirmasi penerima.');
        $this->actingAs($threepl)->get(route('3pl.monitoring'))->assertOk()->assertSee($ticket->ticket_no)->assertSee('Mohon lampirkan hasil konfirmasi penerima.');

        $revised = ['action_detail' => 'Menghubungi penerima dan kurir.', 'action' => 'Konfirmasi Penerima', 'investigation' => 'Penerima mengonfirmasi paket sudah diterima.', 'handling_note' => 'Laporan perbaikan.'];
        $this->post(route('3pl.handling.save', $ticket), $revised + ['intent' => 'progress', 'source' => 'manual'])->assertRedirect();
        $this->assertSame('Dalam Penanganan', $ticket->fresh()->status);
        $this->get(route('3pl.monitoring'))->assertSee($ticket->ticket_no);
        $this->assertSame(2, $ticket->handlings()->where('status', 'Progress')->count(), 'Each successful progress save must append a new history record.');
        $this->post(route('3pl.handling.save', $ticket), $revised + ['intent' => 'submit', 'source' => 'manual'])->assertRedirect();
        $this->assertSame(2, $ticket->handlings()->where('status', 'Submitted')->count());
        $this->assertSame(4, $vm->fresh()->notifications()->where('data->complaint_id', $ticket->id)->count());
        $this->get(route('3pl.handling.show', $ticket))->assertOk()->assertSee('Laporan #2')->assertSee('Laporan #1')->assertSee('Catatan revisi VM');

        $this->actingAs($vm)->post(route('complaints.review', $ticket), ['decision' => 'close', 'note' => 'Hasil revisi disetujui.'])->assertRedirect(route('vm.monitoring'));
        $this->assertSame('Closed', $ticket->fresh()->status);
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'review_status' => 'Accepted', 'reviewed_by' => $vm->id]);
        $csViewer = User::findOrFail($ticket->created_by);
        $this->actingAs($csViewer)->get(route('complaints.show', $ticket))->assertOk()
            ->assertSee('Laporan perbaikan.')
            ->assertSee('Status pemeriksaan VM')
            ->assertSee('Bukti pengecekan')
            ->assertSee('Diterima');
        $this->post(route('3pl.handling.save', $ticket), ['intent' => 'submit'])->assertForbidden();
        $closedQueue = $this->actingAs($threepl)->get(route('3pl.complaints'))->assertOk();
        $this->assertSame(0, $closedQueue->viewData('complaints')->total());
        $this->get(route('reports.index'))->assertOk()->assertSee($ticket->ticket_no);
        $this->get(route('reports.complaint.show', $ticket))->assertOk()->assertSee('Riwayat penanganan 3PL');
        $this->post(route('complaints.message', $ticket), ['body' => 'Push setelah tiket ditutup'])->assertForbidden();
    }

    public function test_csv_preview_validates_rows_and_progress_import_updates_only_assigned_existing_ticket(): void
    {
        [$threepl, $vendor, $vm, $ticket] = $this->makeAssignedTicket();
        $ticket->update(['accepted_at' => now(), 'accepted_by' => $threepl->id, 'threepl_status' => 'Sedang Ditangani']);
        $secondTicket = Complaint::create(['ticket_no' => 'CSV-'.strtoupper(uniqid()), 'waybill_no' => 'WB-CSV-'.strtoupper(uniqid()), 'category' => 'Damage', 'description' => 'Tiket kedua untuk CSV.', 'source' => 'CS', 'created_by' => User::where('role', 'cs')->firstOrFail()->id, 'vendor_id' => $vendor->id, 'status' => 'Dalam Penanganan', 'threepl_status' => 'Sedang Ditangani', 'accepted_at' => now(), 'accepted_by' => $threepl->id]);
        Assignment::create(['complaint_id' => $secondTicket->id, 'vendor_id' => $vendor->id, 'assigned_by' => $vm->id, 'instruction' => 'Tindak lanjuti tiket kedua.', 'assigned_at' => now(), 'deadline' => now()->addDay()]);
        $otherVendor = Vendor::create(['name' => 'Vendor External '.uniqid(), 'code' => 'VE'.strtoupper(substr(uniqid(), -6)), 'active' => true]);
        $foreignTicket = Complaint::create(['ticket_no' => 'FOREIGN-'.strtoupper(uniqid()), 'waybill_no' => 'WB-F'.strtoupper(uniqid()), 'category' => 'Damage', 'description' => 'Tiket vendor lain.', 'source' => 'CS', 'created_by' => User::where('role', 'cs')->firstOrFail()->id, 'vendor_id' => $otherVendor->id, 'status' => 'Dalam Penanganan', 'threepl_status' => 'Baru']);
        Assignment::create(['complaint_id' => $foreignTicket->id, 'vendor_id' => $otherVendor->id, 'assigned_by' => $vm->id, 'instruction' => 'Vendor lain.', 'assigned_at' => now(), 'deadline' => now()->addDay()]);
        $headers = implode(',', \App\Http\Controllers\ThreeplHandlingImportController::CSV_HEADERS);
        $csv = $headers."\n"
            .$ticket->ticket_no.',Pengecekan Gudang,,Paket sedang ditelusuri.,Koordinasi kurir.,,,,' . "\n"
            .$secondTicket->ticket_no.',Konfirmasi Penerima,,Penerima telah menerima paket.,Informasikan ke VM.,,https://example.com/pod.jpg,Bukti POD,Dokumen bukti' . "\n"
            .$foreignTicket->ticket_no.',Pengecekan POD,,Paket diperiksa.,Hubungi vendor.,,,,';

        $previewResponse = $this->actingAs($threepl)->post(route('3pl.handling.import.preview.submit'), ['csv_file' => UploadedFile::fake()->createWithContent('progress.csv', $csv)])->assertRedirect();
        preg_match('#/3pl/handling/import/preview/([a-f0-9]{48})#', $previewResponse->headers->get('Location'), $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        $token = $matches[1];
        $this->get(route('3pl.handling.import.preview', $token))->assertOk()->assertSee('2 tiket valid')->assertSee('1 baris gagal');
        $this->post(route('3pl.handling.import'), ['preview_token' => $token])->assertRedirect(route('3pl.complaints'))
            ->assertSessionHas('import_result.succeeded', 2)->assertSessionHas('import_result.failed', 1);
        $this->assertSame('Dalam Penanganan', $ticket->fresh()->statusForRole('3pl'));
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'status' => 'Progress', 'action' => 'Pengecekan Gudang']);
        $this->assertDatabaseHas('evidences', ['complaint_id' => $secondTicket->id, 'url' => 'https://example.com/pod.jpg', 'title' => 'Bukti POD']);
        $this->assertSame('Dalam Penanganan', $secondTicket->fresh()->status);

        $badCsv = $headers."\n"
            .$ticket->ticket_no.',Pengecekan Gudang,,Progres,Koordinasi,,,,'."\n"
            .$ticket->ticket_no.',Pengecekan Gudang,,Progres,Koordinasi,,,,';
        $badResponse = $this->post(route('3pl.handling.import.preview.submit'), ['csv_file' => UploadedFile::fake()->createWithContent('duplicates.csv', $badCsv)])->assertRedirect();
        preg_match('#/3pl/handling/import/preview/([a-f0-9]{48})#', $badResponse->headers->get('Location'), $badMatches);
        $this->get(route('3pl.handling.import.preview', $badMatches[1]))->assertOk()->assertSee('gagal')->assertSee('duplikat');
    }

    public function test_csv_template_uses_the_import_header_and_preloads_the_selected_ticket_identity(): void
    {
        [$threepl, , , $ticket] = $this->makeAssignedTicket();
        $response = $this->actingAs($threepl)->get(route('3pl.handling.template', $ticket))->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString(implode(',', \App\Http\Controllers\ThreeplHandlingImportController::CSV_HEADERS), $csv);
        $this->assertStringContainsString($ticket->ticket_no, $csv);
        $this->assertStringContainsString('evidence_url', $csv);
        $this->assertStringContainsString('Pengecekan POD', $csv);
        $this->assertStringContainsString('Contoh hasil pengecekan', $csv);
    }

    public function test_import_accepts_template_bom_and_reports_allowed_actions(): void
    {
        [$threepl, , , $ticket] = $this->makeAssignedTicket();
        $ticket->update(['accepted_at' => now(), 'accepted_by' => $threepl->id, 'threepl_status' => 'Sedang Ditangani']);
        $headers = implode(',', \App\Http\Controllers\ThreeplHandlingImportController::CSV_HEADERS);
        $csv = "\xEF\xBB\xBF".$headers."\r\n"
            .$ticket->ticket_no.',Bukan Tindakan,,Hasil pengecekan,Tindak lanjut,,,,';

        $response = $this->actingAs($threepl)->post(route('3pl.handling.import.preview.submit'), [
            'csv_file' => UploadedFile::fake()->createWithContent('invalid-action.csv', $csv),
        ])->assertRedirect();
        preg_match('#/3pl/handling/import/preview/([a-f0-9]{48})#', $response->headers->get('Location'), $matches);
        $this->get(route('3pl.handling.import.preview', $matches[1]))
            ->assertOk()->assertSee('action tidak valid')->assertSee('Pengecekan POD')->assertSee('Baris CSV');
        $this->assertDatabaseMissing('complaint_handlings', ['complaint_id' => $ticket->id]);
    }

    public function test_import_requires_template_header_order_and_comma_delimiter(): void
    {
        [$threepl] = $this->makeAssignedTicket();
        $headers = \App\Http\Controllers\ThreeplHandlingImportController::CSV_HEADERS;
        $csv = implode(';', array_reverse($headers))."\n";
        $this->actingAs($threepl)->post(route('3pl.handling.import.preview.submit'), [
            'csv_file' => UploadedFile::fake()->createWithContent('wrong-format.csv', $csv),
        ])->assertSessionHasErrors('csv_import');
    }

    public function test_csv_commit_keeps_successful_rows_when_a_database_write_fails_for_another_row(): void
    {
        [$threepl, $vendor, $vm, $ticket] = $this->makeAssignedTicket();
        $failedTicket = Complaint::create([
            'ticket_no' => 'DBFAIL-'.strtoupper(uniqid()), 'waybill_no' => 'WB-DBFAIL-'.strtoupper(uniqid()),
            'category' => 'Damage', 'description' => 'Simulasi kegagalan simpan.', 'source' => 'CS',
            'created_by' => User::where('role', 'cs')->firstOrFail()->id, 'vendor_id' => $vendor->id,
            'status' => 'Dalam Penanganan', 'threepl_status' => 'Baru',
        ]);
        Assignment::create(['complaint_id' => $failedTicket->id, 'vendor_id' => $vendor->id, 'assigned_by' => $vm->id, 'instruction' => 'Tiket uji.', 'assigned_at' => now(), 'deadline' => now()->addDay()]);
        \App\Models\Handling::creating(function (\App\Models\Handling $handling): void {
            if ($handling->investigation === 'SIMULATE_DB_FAILURE') throw new \RuntimeException('Simulated database write failure.');
        });

        $headers = implode(',', \App\Http\Controllers\ThreeplHandlingImportController::CSV_HEADERS);
        $csv = $headers."\n"
            .$ticket->ticket_no.',Pengecekan POD,,POD normal.,Lanjut pantau.,,,,'."\n"
            .$failedTicket->ticket_no.',Pengecekan Gudang,,SIMULATE_DB_FAILURE,Koordinasi kurir.,,,,'."\n";
        $previewResponse = $this->actingAs($threepl)->post(route('3pl.handling.import.preview.submit'), [
            'csv_file' => UploadedFile::fake()->createWithContent('row-failure.csv', $csv),
        ])->assertRedirect();
        preg_match('#/3pl/handling/import/preview/([a-f0-9]{48})#', $previewResponse->headers->get('Location'), $matches);
        $token = $matches[1];

        $this->post(route('3pl.handling.import'), ['preview_token' => $token])
            ->assertRedirect(route('3pl.complaints'))
            ->assertSessionHas('import_result.succeeded', 1)
            ->assertSessionHas('import_result.failed', 1)
            ->assertSessionHas('import_result.errors.0.row', 3);
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'status' => 'Progress']);
        $this->assertDatabaseMissing('complaint_handlings', ['complaint_id' => $failedTicket->id]);
        $this->assertDatabaseCount('complaints', 2);
        $this->assertSame('Baru', $failedTicket->fresh()->threepl_status);
    }

    private function makeAssignedTicket(): array
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $vendor = Vendor::create(['name' => 'Vendor Flow '.uniqid(), 'code' => 'VF'.strtoupper(substr(uniqid(), -6)), 'active' => true]);
        $threepl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $ticket = Complaint::create([
            'ticket_no' => 'FLOW-'.strtoupper(uniqid()),
            'waybill_no' => 'WB-'.strtoupper(uniqid()),
            'category' => 'Damage',
            'description' => 'Paket perlu ditelusuri.',
            'source' => 'CS',
            'created_by' => $cs->id,
            'vendor_id' => $vendor->id,
            'status' => 'Dalam Penanganan',
            'threepl_status' => 'Baru',
        ]);
        Assignment::create(['complaint_id' => $ticket->id, 'vendor_id' => $vendor->id, 'assigned_by' => $vm->id, 'instruction' => 'Tindak lanjuti tiket.', 'assigned_at' => now(), 'deadline' => now()->addDay()]);

        return [$threepl, $vendor, $vm, $ticket];
    }
}
