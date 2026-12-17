<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Category;
use App\Models\Complaint;
use App\Models\Evidence;
use App\Models\Handling;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ComplaintReviewWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitoring_review_action_opens_the_dedicated_review_page(): void
    {
        [$vm, $complaint] = $this->makeReviewTicket();
        $closed = Complaint::create([
            'ticket_no' => 'REVIEW-CLOSED-' . uniqid(),
            'category' => 'Damage',
            'description' => 'Sudah selesai.',
            'source' => 'CS',
            'created_by' => $complaint->created_by,
            'vendor_id' => $complaint->vendor_id,
            'status' => 'Closed',
        ]);
        Assignment::create([
            'complaint_id' => $closed->id,
            'vendor_id' => $complaint->vendor_id,
            'assigned_by' => $vm->id,
            'instruction' => 'Tiket selesai.',
            'assigned_at' => now()->subDays(2),
            'deadline' => now()->subDay(),
        ]);
        $notAssigned = Complaint::create([
            'ticket_no' => 'REVIEW-UNASSIGNED-' . uniqid(),
            'category' => 'Damage',
            'description' => 'Belum ditugaskan.',
            'source' => 'CS',
            'created_by' => $complaint->created_by,
            'status' => 'Dalam Penanganan',
        ]);

        $response = $this->actingAs($vm)
            ->get(route('vm.monitoring'))
            ->assertOk()
            ->assertSee('Review')
            ->assertSee(route('vm.complaints.review', $complaint), false)
            ->assertSee('Daftar Monitoring Complaint')
            ->assertSee('vm-monitoring-kpis', false)
            ->assertSee('vm-monitoring-filterbar', false)
            ->assertSee('<th>PIC CS</th>', false)
            ->assertSee('<th>Tanggal Dibuat</th>', false)
            ->assertDontSee('<th>Nama Agen</th>', false)
            ->assertDontSee('vm-monitoring-detail', false)
            ->assertDontSee($closed->ticket_no)
            ->assertDontSee($notAssigned->ticket_no);
        $this->assertSame(1, substr_count($response->getContent(), '<table'));

        $this->get(route('vm.complaints.review', $complaint))
            ->assertOk()
            ->assertSee('Informasi Tiket')
            ->assertSee($complaint->ticket_no)
            ->assertSee($complaint->waybill_no)
            ->assertSee($complaint->description)
            ->assertSee('Kemasan luar penyok.')
            ->assertSee('Kemasan diganti dan barang diperiksa.')
            ->assertSee('Bukti kondisi')
            ->assertSee('Riwayat Penanganan')
            ->assertSee('Catatan VM')
            ->assertSee('Final Close')
            ->assertSee('Minta Revisi 3PL')
            ->assertSee('Minta Konfirmasi ke CS')
            ->assertSee('data-open-action="followup"', false)
            ->assertSee('data-open-action="revise"', false)
            ->assertDontSee('data-open-action="final-close"', false);
    }

    public function test_vm_can_open_review_for_a_direct_threepl_ticket_without_assignment(): void
    {
        [$vm, , $vendor] = $this->makeReviewTicket(false);
        $complaint = Complaint::create([
            'ticket_no' => 'REVIEW-3PL-' . strtoupper(uniqid()),
            'waybill_no' => 'WH-3PL-REVIEW',
            'category' => 'Damage',
            'description' => 'Tiket dibuat langsung oleh 3PL.',
            'source' => '3PL',
            'created_by' => $vm->id,
            'vendor_id' => $vendor->id,
            'status' => 'Dalam Penanganan',
        ]);

        $this->actingAs($vm)
            ->get(route('vm.complaints.review', $complaint))
            ->assertOk()
            ->assertSee($complaint->ticket_no)
            ->assertSee('Tiket dibuat langsung oleh 3PL.');
    }

    public function test_vm_monitoring_row_shows_workflow_status_without_threepl_reply_column(): void
    {
        [$vm, $complaint] = $this->makeReviewTicket();
        $complaint->handlings()->firstOrFail()->update(['follow_up' => 'Paket ditemukan, sedang koordinasi dengan agen.']);

        $response = $this->actingAs($vm)->get(route('vm.monitoring'))
            ->assertOk()
            ->assertSee('No. Resi Wahana')
            ->assertSee('Status Terakhir')
            ->assertSee($complaint->vendor->name)
            ->assertSee('Diajukan untuk Review VM')
            ->assertDontSee('Update / Balasan 3PL');

        preg_match('/<thead>(.*?)<\/thead>/s', $response->getContent(), $headMatch);
        preg_match('/<tbody>(.*?)<\/tbody>/s', $response->getContent(), $bodyMatch);
        $this->assertNotEmpty($headMatch[1] ?? null);
        $this->assertNotEmpty($bodyMatch[1] ?? null);
        $this->assertSame(13, preg_match_all('/<th(?:\s[^>]*)?>/i', $headMatch[1]));
        $this->assertSame(13, preg_match_all('/<td(?:\s[^>]*)?>/i', $bodyMatch[1]));
    }

    public function test_vm_decision_actions_are_available_for_active_tickets_but_not_closed_tickets(): void
    {
        [$vm, $complaint] = $this->makeReviewTicket();
        $activeStatuses = ['Dalam Penanganan', 'Diajukan untuk Review VM', 'Perlu Revisi', 'Revisi Penanganan', 'Menunggu Follow-up Customer', 'Menunggu Informasi CS', 'Siap Ditutup'];

        foreach ($activeStatuses as $status) {
            $complaint->update(['status' => $status]);
            $this->actingAs($vm)->get(route('vm.complaints.review', $complaint))
                ->assertOk()
                ->assertSee('data-open-action="followup"', false)
                ->assertSee('data-open-action="revise"', false)
                ->assertSee('data-open-action="accept"', false);
        }

        $complaint->update(['status' => 'Closed']);
        $this->get(route('vm.complaints.review', $complaint))
            ->assertOk()
            ->assertDontSee('data-open-action="followup"', false)
            ->assertDontSee('data-open-action="revise"', false)
            ->assertDontSee('data-open-action="accept"', false);
    }

    public function test_vm_can_final_close_during_active_handling_without_resetting_sla(): void
    {
        [$vm, $complaint] = $this->makeReviewTicket();
        $deadline = now()->addHours(24)->startOfSecond();
        $complaint->update(['status' => 'Dalam Penanganan', 'sla_deadline' => $deadline, 'sla_status' => 'On Track']);

        $this->actingAs($vm)->post(route('complaints.review', $complaint), [
            'decision' => 'close',
            'note' => 'Kasus ditutup sesuai keputusan VM.',
        ])->assertRedirect(route('vm.monitoring'));

        $this->assertSame('Closed', $complaint->fresh()->status);
        $this->assertTrue($complaint->fresh()->sla_deadline->equalTo($deadline));
        $this->assertDatabaseHas('complaint_closures', ['complaint_id' => $complaint->id, 'closed_by' => $vm->id]);
        $this->actingAs($vm)->get(route('vm.monitoring'))->assertDontSee($complaint->ticket_no);
    }

    public function test_monitoring_filters_accept_all_form_inputs_and_export_uses_active_filters(): void
    {
        [$vm, $selected] = $this->makeReviewTicket();
        [, $other] = $this->makeReviewTicket();
        $other->update(['waybill_no' => 'OTHER-WAYBILL', 'status' => 'Revisi Penanganan']);
        Category::create([
            'name' => $selected->category,
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);
        $assignmentDate = now()->subDays(3);
        $selected->assignments()->firstOrFail()->update(['assigned_at' => $assignmentDate]);
        $from = now()->subDays(4)->toDateString();
        $to = now()->subDays(2)->toDateString();
        $filters = [
            'search' => $selected->ticket_no,
            'category' => $selected->category,
            'vendor_id' => $selected->vendor_id,
            'status' => 'Diajukan untuk Review VM',
            'from' => $from,
            'to' => $to,
        ];

        $this->actingAs($vm)
            ->get(route('vm.monitoring', $filters))
            ->assertOk()
            ->assertSee($selected->ticket_no)
            ->assertDontSee($other->ticket_no)
            ->assertSee('name="search" value="'.$selected->ticket_no.'"', false)
            ->assertSee('value="'.$selected->vendor_id.'" selected', false)
            ->assertSee('value="Diajukan untuk Review VM" selected', false);

        $this->get(route('vm.monitoring.export', $filters))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $excelExport = $this->get(route('vm.monitoring.export', $filters + ['format' => 'xlsx']))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $excelExport->streamedContent());

        $revisionFilters = ['status' => 'Perlu Revisi', 'vendor_id' => $other->vendor_id];
        $this->get(route('vm.monitoring', $revisionFilters))
            ->assertOk()
            ->assertSee($other->ticket_no)
            ->assertDontSee($selected->ticket_no);

        $revisionExport = $this->get(route('vm.monitoring.export', $revisionFilters))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString($other->ticket_no, $revisionExport->streamedContent());
        $this->assertStringNotContainsString($selected->ticket_no, $revisionExport->streamedContent());
    }

    public function test_vm_monitoring_orders_by_latest_ticket_activity_and_uses_id_as_tie_breaker(): void
    {
        [$vm, $olderId] = $this->makeReviewTicket(false);
        [, $newerActivity] = $this->makeReviewTicket(false);
        DB::table('complaints')->where('id', $olderId->id)->update(['updated_at' => now()->subHour()]);
        DB::table('complaints')->where('id', $newerActivity->id)->update(['updated_at' => now()->subMinutes(10)]);

        $response = $this->actingAs($vm)->get(route('vm.monitoring'))->assertOk();
        $ticketOrder = $response->viewData('complaints')->getCollection()->pluck('ticket_no')->all();
        $this->assertSame([$newerActivity->ticket_no, $olderId->ticket_no], $ticketOrder);

        DB::table('complaints')->whereIn('id', [$olderId->id, $newerActivity->id])->update(['updated_at' => now()]);
        $response = $this->get(route('vm.monitoring'))->assertOk();
        $ticketOrder = $response->viewData('complaints')->getCollection()->pluck('ticket_no')->all();
        $this->assertSame([$newerActivity->ticket_no, $olderId->ticket_no], $ticketOrder);
    }

    public function test_vm_pushes_and_role_replies_are_saved_with_targeted_notifications(): void
    {
        [$vm, $complaint, , $threePl] = $this->makeReviewTicket();
        $cs = $complaint->creator()->firstOrFail();
        $otherVendor = Vendor::create(['name' => 'Vendor Lain', 'code' => 'VL-' . strtoupper(substr(uniqid(), -6)), 'active' => true]);
        $otherThreePl = User::factory()->create(['role' => '3pl', 'vendor_id' => $otherVendor->id]);
        $originalStatus = $complaint->status;
        $originalThreeplStatus = $complaint->threepl_status;

        $this->actingAs($vm)->post(route('complaints.message', $complaint), [
            'recipient_role' => '3pl',
            'body' => 'Mohon kirim bukti pengecekan ulang.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('complaint_messages', [
            'complaint_id' => $complaint->id,
            'user_id' => $vm->id,
            'recipient_role' => '3pl',
            'body' => 'Mohon kirim bukti pengecekan ulang.',
        ]);
        $this->assertSame(1, $threePl->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());
        $this->assertSame(0, $otherThreePl->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());
        $this->assertDatabaseHas('complaint_message_recipients', ['message_id' => $complaint->messages()->latest('id')->value('id'), 'user_id' => $threePl->id, 'read_at' => null]);
        $this->assertDatabaseMissing('complaint_message_recipients', ['message_id' => $complaint->messages()->latest('id')->value('id'), 'user_id' => $otherThreePl->id]);
        $this->assertSame(0, $cs->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());

        $this->post(route('complaints.message', $complaint), [
            'recipient_role' => 'cs',
            'body' => 'Mohon pastikan kembali informasi keluhan.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('complaint_messages', [
            'complaint_id' => $complaint->id,
            'user_id' => $vm->id,
            'recipient_role' => 'cs',
            'body' => 'Mohon pastikan kembali informasi keluhan.',
        ]);
        $this->assertSame(1, $cs->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());
        $this->assertSame($originalStatus, $complaint->fresh()->status);
        $this->assertSame($originalThreeplStatus, $complaint->fresh()->threepl_status);

        $this->actingAs($threePl)->post(route('complaints.message', $complaint), [
            'recipient_role' => 'cs',
            'body' => 'Bukti pengecekan ulang sudah tersedia.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('complaint_messages', ['complaint_id' => $complaint->id, 'user_id' => $threePl->id, 'body' => 'Bukti pengecekan ulang sudah tersedia.', 'recipient_role' => 'vm']);
        $this->assertSame(1, $vm->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());

        $this->actingAs($cs)->post(route('complaints.message', $complaint), [
            'recipient_role' => '3pl',
            'body' => 'Keluhan telah dikonfirmasi.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('complaint_messages', ['complaint_id' => $complaint->id, 'user_id' => $cs->id, 'body' => 'Keluhan telah dikonfirmasi.', 'recipient_role' => 'vm']);
        $this->assertSame(2, $vm->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());
        $this->assertSame(4, $complaint->messages()->count());
        $this->assertSame($originalStatus, $complaint->fresh()->status);
        $this->assertSame($originalThreeplStatus, $complaint->fresh()->threepl_status);

        $threePlReply = $complaint->messages()->where('body', 'Bukti pengecekan ulang sudah tersedia.')->firstOrFail();
        $csReply = $complaint->messages()->where('body', 'Keluhan telah dikonfirmasi.')->firstOrFail();
        $this->actingAs($threePl)->get(route('3pl.handling.show', $complaint))->assertOk()->assertSee('Mohon kirim bukti pengecekan ulang.');
        $this->assertDatabaseHas('complaint_message_recipients', ['message_id' => $threePlReply->id, 'user_id' => $vm->id]);
        $this->actingAs($cs)->get(route('complaints.show', $complaint))->assertOk()->assertSee('Mohon pastikan kembali informasi keluhan.')->assertSee('Keluhan telah dikonfirmasi.');
        $this->actingAs($vm)->get(route('vm.complaints.review', $complaint))->assertOk()->assertSee('Bukti pengecekan ulang sudah tersedia.')->assertSee('Keluhan telah dikonfirmasi.');
        $this->assertDatabaseHas('complaint_message_recipients', ['message_id' => $threePlReply->id, 'user_id' => $vm->id]);
        $this->assertNotNull($threePlReply->recipients()->whereKey($vm->id)->firstOrFail()->pivot->read_at);
        $this->assertNotNull($csReply->recipients()->whereKey($vm->id)->firstOrFail()->pivot->read_at);
    }

    public function test_general_monitoring_orders_new_tickets_and_handling_activity_by_latest_update(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $olderNew = Complaint::create([
            'ticket_no' => 'MON-NEW-OLD-' . strtoupper(uniqid()),
            'category' => 'Damage', 'description' => 'Tiket New lebih lama.',
            'source' => 'CS', 'created_by' => $cs->id, 'status' => 'New',
        ]);
        $recentNew = Complaint::create([
            'ticket_no' => 'MON-NEW-RECENT-' . strtoupper(uniqid()),
            'category' => 'Damage', 'description' => 'Tiket New terbaru.',
            'source' => 'CS', 'created_by' => $cs->id, 'status' => 'New',
        ]);
        $active = Complaint::create([
            'ticket_no' => 'MON-ACTIVE-' . strtoupper(uniqid()),
            'category' => 'Damage', 'description' => 'Aktivitas lebih baru.',
            'source' => 'CS', 'created_by' => $cs->id, 'status' => 'Dalam Penanganan',
        ]);
        DB::table('complaints')->where('id', $olderNew->id)->update(['created_at' => now()->subHours(2), 'updated_at' => now()]);
        DB::table('complaints')->where('id', $recentNew->id)->update(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);
        DB::table('complaints')->where('id', $active->id)->update(['created_at' => now(), 'updated_at' => now()->addMinute()]);

        $response = $this->actingAs($cs)->get(route('complaints.monitoring'))->assertOk();
        $ticketOrder = $response->viewData('complaints')->getCollection()->pluck('ticket_no')->all();
        $this->assertSame([$active->ticket_no, $olderNew->ticket_no, $recentNew->ticket_no], $ticketOrder);
    }

    public function test_vm_can_save_and_clear_internal_monitoring_note(): void
    {
        [$vm, $complaint] = $this->makeReviewTicket();
        $note = 'Bukti dan hasil sudah diperiksa.';

        $this->actingAs($vm)
            ->put(route('complaints.vm-note', $complaint), ['review_note' => $note])
            ->assertRedirect();

        $this->assertSame($note, $complaint->fresh()->review_note);
        $this->assertDatabaseHas('activity_logs', [
            'complaint_id' => $complaint->id,
            'user_id' => $vm->id,
            'action' => 'vm_note_saved',
            'details' => 'Catatan VM diperbarui.',
        ]);
        $this->get(route('vm.complaints.review', $complaint))
            ->assertOk()
            ->assertSee($note);

        $this->put(route('complaints.vm-note', $complaint), ['review_note' => ''])
            ->assertRedirect();

        $this->assertNull($complaint->fresh()->review_note);
    }

    public function test_vm_can_review_and_approve_submitted_handling_without_evidence(): void
    {
        [$vm, $complaint, $vendor, $threePl] = $this->makeReviewTicket(withHandling: false);

        Category::create([
            'name' => $complaint->category,
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);
        Handling::create([
            'complaint_id' => $complaint->id,
            'user_id' => $threePl->id,
            'version' => 1,
            'action_detail' => 'Pengecekan selesai.',
            'action' => 'Pengecekan POD',
            'investigation' => 'Hasil pemeriksaan sesuai.',
            'follow_up' => 'Tidak ada tindak lanjut tambahan.',
            'status' => 'Submitted',
            'submitted_at' => now(),
        ]);
        $this->assertSame(0, $complaint->evidences()->count());

        $this->actingAs($vm)->get(route('vm.complaints.review', $complaint))
            ->assertOk()
            ->assertSee('Tidak ada bukti terlampir.')
            ->assertSee('data-open-action="revise"', false)
            ->assertSee('data-open-action="accept"', false);

        $this->post(route('complaints.review', $complaint), ['decision' => 'close', 'note' => 'Hasil sudah cukup tanpa bukti tambahan.'])
            ->assertRedirect(route('vm.monitoring'));

        $this->assertSame('Closed', $complaint->fresh()->status);
        $this->assertDatabaseHas('status_histories', ['complaint_id' => $complaint->id, 'to_status' => 'Closed', 'note' => 'Hasil sudah cukup tanpa bukti tambahan.']);
        $this->assertDatabaseHas('complaint_closures', ['complaint_id' => $complaint->id, 'closed_by' => $vm->id]);
        $this->assertSame('Selesai', $complaint->fresh()->vm_status);
        $this->assertSame('Selesai', $complaint->fresh()->cs_status);
        $this->actingAs($vm)->get(route('vm.monitoring'))->assertDontSee($complaint->ticket_no);
    }

    public function test_revision_requires_a_reason_and_returns_ticket_to_vendor_with_history(): void
    {
        [$vm, $complaint, $vendor] = $this->makeReviewTicket();
        $slaDeadline = now()->addHours(36)->startOfSecond();
        $complaint->update(['sla_deadline' => $slaDeadline, 'sla_status' => 'On Track']);

        $this->actingAs($vm)
            ->post(route('complaints.review', $complaint), ['decision' => 'revise', 'note' => '   '])
            ->assertSessionHasErrors('note');

        $this->actingAs($vm)
            ->post(route('complaints.review', $complaint), ['decision' => 'revise', 'note' => 'Tambahkan foto kondisi kemasan.'])
            ->assertRedirect(route('vm.monitoring'));

        $this->assertSame('Dalam Penanganan', $complaint->fresh()->status);
        $this->assertSame('Perlu Perbaikan', $complaint->fresh()->vm_status);
        $this->assertSame('Perlu Revisi', $complaint->fresh()->threepl_status);
        $this->assertTrue($complaint->fresh()->sla_deadline->equalTo($slaDeadline));
        $this->assertDatabaseHas('complaint_revisions', ['complaint_id' => $complaint->id, 'type' => 'handling', 'reason' => 'Tambahkan foto kondisi kemasan.', 'status' => 'Open']);
        $this->assertDatabaseHas('status_histories', ['complaint_id' => $complaint->id, 'to_status' => 'Dalam Penanganan']);
        $this->assertSame(1, User::where('role', '3pl')->where('vendor_id', $vendor->id)->firstOrFail()->notifications()->count());
        $this->actingAs(User::where('role', '3pl')->where('vendor_id', $vendor->id)->firstOrFail())
            ->get(route('3pl.monitoring'))
            ->assertOk()
            ->assertSee($complaint->ticket_no);
    }

    public function test_vm_can_request_cs_information_and_cs_response_returns_ticket_to_vm_review(): void
    {
        [$vm, $complaint] = $this->makeReviewTicket();

        $this->actingAs($vm)->post(route('complaints.review', $complaint), [
            'decision' => 'csinfo',
            'note' => 'Mohon konfirmasi alamat penerima.',
        ])->assertRedirect(route('vm.monitoring'));

        $this->assertSame('Menunggu Informasi CS', $complaint->fresh()->status);
        $this->assertSame('Menunggu Konfirmasi CS', $complaint->fresh()->vm_status);
        $this->assertSame('Menunggu Konfirmasi', $complaint->fresh()->cs_status);
        $this->assertSame(1, $complaint->creator->fresh()->notifications()->count());
        $this->assertSame('Konfirmasi diperlukan dari VM', $complaint->creator->fresh()->notifications()->firstOrFail()->data['title']);
        $this->actingAs($vm)->get(route('vm.monitoring'))->assertOk()->assertSee($complaint->ticket_no);
        $this->getJson(route('notifications.live'))->assertJsonPath('task_counts.monitoring', 1);

        $this->actingAs($complaint->creator)->post(route('complaints.cs-information', $complaint), [
            'response' => 'Alamat sudah dikonfirmasi kepada penerima.',
        ])->assertRedirect();
        $this->post(route('complaints.cs-information', $complaint), [
            'response' => 'Jawaban duplikat.',
        ])->assertStatus(409);

        $this->assertSame('Diajukan untuk Review VM', $complaint->fresh()->status);
        $this->assertSame('Menunggu Verifikasi Hasil', $complaint->fresh()->vm_status);
        $this->assertSame('Selesai', $complaint->fresh()->cs_status);
        $this->assertSame(1, $vm->fresh()->unreadNotifications()->count());
        $this->assertDatabaseHas('complaint_messages', ['complaint_id' => $complaint->id, 'body' => 'Konfirmasi CS: Alamat sudah dikonfirmasi kepada penerima.']);
        $this->assertDatabaseHas('activity_logs', ['complaint_id' => $complaint->id, 'action' => 'cs_confirmation_provided']);
        $this->actingAs($vm)->get(route('vm.monitoring'))->assertOk()->assertSee($complaint->ticket_no)->assertSee('Diajukan untuk Review VM');
        $this->getJson(route('notifications.live'))->assertJsonPath('task_counts.monitoring', 1);
        $this->get(route('vm.complaints.review', $complaint))->assertOk();
    }

    public function test_review_route_rejects_unknown_decisions_and_cs_cannot_review(): void
    {
        [$vm, $complaint] = $this->makeReviewTicket();

        $this->actingAs($vm)
            ->post(route('complaints.review', $complaint), ['decision' => 'legacy_action', 'note' => 'Unknown action.'])
            ->assertSessionHasErrors('decision');
        $this->assertSame('Diajukan untuk Review VM', $complaint->fresh()->status);

        $this->actingAs($complaint->creator)
            ->post(route('complaints.review', $complaint), ['decision' => 'csinfo', 'note' => 'Tidak berwenang.'])
            ->assertForbidden();
    }

    public function test_final_close_requires_review_acceptance_and_notifies_assignees(): void
    {
        [$vm, $complaint, $vendor, $threePl] = $this->makeReviewTicket();

        $this->actingAs($vm)
            ->post(route('complaints.review', $complaint), ['decision' => 'close', 'note' => 'Hasil dan bukti sesuai.'])
            ->assertRedirect(route('vm.monitoring'));

        $this->assertSame('Closed', $complaint->fresh()->status);
        $this->assertDatabaseHas('complaint_closures', ['complaint_id' => $complaint->id, 'evaluation' => 'Hasil dan bukti sesuai.']);
        $this->assertDatabaseHas('complaint_closures', ['complaint_id' => $complaint->id, 'closed_by' => $vm->id]);
        $this->assertDatabaseHas('status_histories', ['complaint_id' => $complaint->id, 'to_status' => 'Closed', 'note' => 'Hasil dan bukti sesuai.']);
        $this->assertDatabaseHas('activity_logs', ['complaint_id' => $complaint->id, 'action' => 'status_transition']);
        $this->assertSame(1, $threePl->notifications()->count());
        $this->assertSame(1, $complaint->creator->notifications()->count());

        $this->get(route('reports.index'))
            ->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => $complaints->contains('ticket_no', $complaint->ticket_no));

        $this->actingAs($threePl)
            ->get(route('3pl.complaints'))
            ->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => ! $complaints->contains('ticket_no', $complaint->ticket_no));
        $this->get(route('3pl.monitoring'))
            ->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => ! $complaints->contains('ticket_no', $complaint->ticket_no));
        $this->get(route('reports.index'))
            ->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => $complaints->contains('ticket_no', $complaint->ticket_no));
    }

    public function test_vm_can_reopen_a_closed_ticket_without_losing_closure_or_assignment_history(): void
    {
        [$vm, $complaint, $vendor, $threePl] = $this->makeReviewTicket();
        $complaint->update(['priority' => 'Medium']);
        \App\Models\SlaConfiguration::updateOrCreate(['priority' => 'Medium'], ['hours' => 48, 'warning_hours' => 4, 'active' => true]);
        $this->actingAs($vm)->post(route('complaints.review', $complaint), ['decision' => 'close', 'note' => 'Penanganan diterima.']);

        $this->actingAs($threePl)->post(route('complaints.reopen', $complaint), ['reason' => 'Tidak berwenang.'])->assertForbidden();
        $this->actingAs($vm)->post(route('complaints.reopen', $complaint), ['reason' => 'Customer melaporkan masalah belum selesai.'])
            ->assertRedirect(route('complaints.list'));

        $this->assertSame('Reopen', $complaint->fresh()->status);
        $this->assertNull($complaint->fresh()->closed_at);
        $this->assertSame(1, $complaint->closures()->count());
        $this->assertSame(1, $complaint->assignments()->count());
        $this->assertDatabaseHas('status_histories', [
            'complaint_id' => $complaint->id,
            'from_status' => 'Closed',
            'to_status' => 'Reopen',
            'note' => 'Tiket dibuka kembali setelah Final Close: Customer melaporkan masalah belum selesai.',
        ]);
        $this->assertDatabaseHas('complaint_revisions', [
            'complaint_id' => $complaint->id,
            'type' => 'handling',
            'reason' => 'Customer melaporkan masalah belum selesai.',
            'status' => 'Open',
        ]);
        $this->assertSame(2, $threePl->fresh()->notifications()->count());
        $this->assertSame(2, $complaint->creator->fresh()->notifications()->count());

        $this->actingAs($threePl)->post(route('complaints.accept', $complaint))->assertRedirect();
        $this->post(route('complaints.handling', $complaint), [
            'action_detail' => 'Paket dijadwalkan untuk dikirim ulang.',
            'investigation' => 'Masalah masih terjadi dan sudah diverifikasi.',
            'action' => 'Pengantaran Ulang',
            'follow_up' => 'Memantau pengantaran ulang.',
            'obstacle' => 'Tidak ada.',
            'checklist' => ['tracking_review'=>'done','courier_coordination'=>'done','recipient_confirmation'=>'done','proof_review'=>'done'],
        ])->assertRedirect();
        $this->assertSame('Diajukan untuk Review VM', $complaint->fresh()->status);
        $this->assertSame(2, $complaint->handlings()->count());

        $this->actingAs($vm)->post(route('complaints.review', $complaint), [
            'decision' => 'close',
            'note' => 'Pemeriksaan ulang diterima.',
        ])->assertRedirect(route('vm.monitoring'));
        $this->assertSame(2, $complaint->closures()->count());
        $this->assertDatabaseHas('complaint_closures', ['complaint_id' => $complaint->id, 'evaluation' => 'Pemeriksaan ulang diterima.']);
    }

    public function test_live_notification_feed_returns_latest_items_for_the_signed_in_user(): void
    {
        [$vm, $complaint] = $this->makeReviewTicket();
        $otherUser = User::factory()->create(['role' => 'cs']);
        $vm->notify(new \App\Notifications\ComplaintNotification('Review baru', 'Ada hasil untuk direview.', $complaint->id));
        $otherUser->notify(new \App\Notifications\ComplaintNotification('Notifikasi privat', 'Tidak boleh ikut terkirim.', $complaint->id));

        $this->actingAs($vm)
            ->getJson(route('notifications.live'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.title', 'Review baru')
            ->assertJsonMissing(['title' => 'Notifikasi privat']);
    }

    public function test_vm_update_without_recipient_defaults_to_assigned_threepl_only(): void
    {
        [$vm, $complaint, , $threePl] = $this->makeReviewTicket(false);

        $this->actingAs($vm)->post(route('complaints.message', $complaint), ['body' => 'Mohon kirim bukti penerima.'])
            ->assertRedirect();

        $this->assertDatabaseHas('complaint_messages', [
            'complaint_id' => $complaint->id,
            'user_id' => $vm->id,
            'body' => 'Mohon kirim bukti penerima.',
            'internal' => false,
        ]);
        $this->assertSame(0, $complaint->creator->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());
        $this->assertSame(1, $threePl->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());
        $this->assertDatabaseHas('activity_logs', ['complaint_id' => $complaint->id, 'action' => 'message_added']);
    }

    public function test_timeline_update_can_store_a_valid_attachment_without_changing_ticket_status_or_sla(): void
    {
        [$vm, $complaint, , $threePl] = $this->makeReviewTicket(false);
        Storage::fake('public');
        $complaint->update(['sla_deadline' => now()->addDay()]);
        $status = $complaint->status;
        $deadline = $complaint->sla_deadline;

        $this->actingAs($vm)->post(route('complaints.message', $complaint), [
            'recipient_role' => '3pl',
            'body' => 'Mohon periksa bukti terlampir.',
            'attachment' => UploadedFile::fake()->create('bukti.pdf', 32, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $evidence = Evidence::query()->where('complaint_id', $complaint->id)->where('user_id', $vm->id)->firstOrFail();
        Storage::disk('public')->assertExists($evidence->path);
        $this->assertSame($status, $complaint->fresh()->status);
        $this->assertTrue($complaint->fresh()->sla_deadline->equalTo($deadline));
        $this->assertSame(1, $threePl->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());
    }

    public function test_followup_sends_ticket_to_cs_and_records_customer_confirmation_for_final_close(): void
    {
        [$vm, $complaint, , $threePl] = $this->makeReviewTicket();
        $deadline = now()->addHours(30)->startOfSecond();
        $complaint->update(['sla_deadline' => $deadline, 'sla_status' => 'On Track']);
        $cs = $complaint->creator;

        $this->actingAs($vm)
            ->post(route('complaints.followup.request', $complaint), ['note' => 'Konfirmasi penerimaan barang kepada customer.'])
            ->assertRedirect();
        $this->assertSame('Menunggu Follow-up Customer', $complaint->fresh()->status);
        $this->assertTrue($complaint->fresh()->sla_deadline->equalTo($deadline));
        $this->assertSame(1, $cs->notifications()->count());

        $this->actingAs($cs)
            ->get(route('complaints.followup.index'))
            ->assertOk()
            ->assertSee('Follow Up')
            ->assertSee(route('complaints.show', $complaint), false);

        $followUpResult = 'Customer mengonfirmasi barang sudah diterima.';
        $this->actingAs($cs)
            ->post(route('complaints.followup', $complaint), ['method' => 'Telepon', 'stage' => 'waiting', 'result' => 'Customer akan memeriksa paket dan mengabari kembali.'])
            ->assertRedirect();
        $this->assertSame('Menunggu Follow-up Customer', $complaint->fresh()->status);
        $this->assertTrue($complaint->fresh()->sla_deadline->equalTo($deadline));
        $this->assertSame('Menunggu Jawaban Pelanggan', $complaint->fresh()->cs_status);

        $this->actingAs($cs)
            ->post(route('complaints.followup', $complaint), ['method' => 'Telepon', 'stage' => 'completed', 'result' => $followUpResult])
            ->assertRedirect();
        $this->assertSame('Siap Ditutup', $complaint->fresh()->status);
        $this->assertTrue($complaint->fresh()->sla_deadline->equalTo($deadline));
        $this->assertSame('Selesai', $complaint->fresh()->cs_status);
        $this->assertSame('Siap Ditutup', $complaint->fresh()->vm_status);
        $this->assertDatabaseHas('customer_follow_ups', [
            'complaint_id' => $complaint->id,
            'created_by' => $cs->id,
            'method' => 'Telepon',
            'status' => 'Completed',
        ]);
        $this->assertStringContainsString($followUpResult, $complaint->fresh()->followUps()->where('status','Completed')->firstOrFail()->result);
        $this->assertSame(1, $vm->fresh()->notifications()->count());

        $this->actingAs($vm)
            ->get(route('complaints.show', $complaint))
            ->assertOk()
            ->assertSee($followUpResult);

        $this->actingAs($vm)
            ->post(route('complaints.close', $complaint), ['closing_note' => 'Customer mengonfirmasi selesai.'])
            ->assertRedirect();
        $this->assertSame('Closed', $complaint->fresh()->status);
        $this->assertSame('Selesai', $complaint->fresh()->vm_status);
        $this->assertSame('Selesai', $complaint->fresh()->threepl_status);
        $this->assertDatabaseHas('complaint_closures', [
            'complaint_id' => $complaint->id,
            'evaluation' => 'Customer mengonfirmasi selesai.',
            'closing_note' => 'Customer mengonfirmasi selesai.',
        ]);
    }

    public function test_threepl_status_uses_simple_active_states_and_revision_returns_to_same_ticket(): void
    {
        [$vm, $complaint, , $threePl] = $this->makeReviewTicket(withHandling: false);
        $cs = $complaint->creator()->firstOrFail();
        $deadline = $complaint->assignments()->firstOrFail()->deadline;
        $complaint->update(['sla_deadline' => $deadline, 'sla_status' => 'On Track']);
        $complaint->update(['status' => 'Dalam Penanganan', 'accepted_at' => now(), 'accepted_by' => $threePl->id, 'threepl_status' => 'Tugas Diterima']);

        $reply = ['action_detail' => 'Paket diperiksa dan penerima dihubungi.', 'action' => 'Pengecekan POD', 'investigation' => 'Penerima mengonfirmasi paket telah diterima.', 'follow_up' => 'Menunggu persetujuan VM.'];
        $this->actingAs($threePl)->post(route('3pl.handling.save', $complaint), $reply + ['intent' => 'progress', 'source' => 'manual'])->assertRedirect();
        $this->assertSame('Menunggu Penanganan', $complaint->fresh()->statusForRole('3pl'));
        $this->post(route('3pl.handling.save', $complaint), $reply + ['intent' => 'submit', 'source' => 'manual'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Dalam Penanganan', $complaint->fresh()->statusForRole('3pl'));
        $this->assertSame(1, $vm->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());

        $this->actingAs($vm)->post(route('complaints.review', $complaint), ['decision' => 'revise', 'note' => 'Mohon lampirkan konfirmasi penerima.'])->assertRedirect(route('vm.monitoring'));
        $this->assertSame('Perlu Revisi', $complaint->fresh()->statusForRole('3pl'));
        $this->assertSame('Dalam Penanganan', $complaint->fresh()->status);
        $this->assertSame(1, $complaint->handlings()->where('status', 'Submitted')->count());
        $this->actingAs($threePl)->get(route('3pl.monitoring'))->assertOk()->assertSee($complaint->ticket_no);
        $progress = ['action_detail' => 'Menghubungi penerima untuk konfirmasi.', 'action' => 'Konfirmasi Penerima', 'investigation' => 'Konfirmasi tambahan sudah diperoleh.', 'follow_up' => 'Kirim bukti konfirmasi kepada VM.'];
        $this->post(route('3pl.handling.save', $complaint), $progress + ['intent' => 'progress', 'source' => 'manual'])->assertRedirect();
        $this->assertSame('Dalam Penanganan', $complaint->fresh()->status);
        $this->post(route('3pl.handling.save', $complaint), $progress + ['intent' => 'submit', 'source' => 'manual'])->assertRedirect();
        $this->assertSame(2, $complaint->handlings()->where('status', 'Submitted')->count());
        $this->assertTrue($complaint->fresh()->sla_deadline->equalTo($complaint->assignments()->firstOrFail()->deadline));
        $this->assertDatabaseHas('complaint_revisions', ['complaint_id' => $complaint->id, 'type' => 'handling', 'status' => 'Closed']);
        $this->actingAs($cs)->get(route('complaints.show', $complaint))
            ->assertOk()
            ->assertSee('Riwayat Penanganan')
            ->assertSee('Paket diperiksa dan penerima dihubungi.')
            ->assertSee('Menghubungi penerima untuk konfirmasi.')
            ->assertSee('Catatan revisi VM:')
            ->assertSee('Mohon lampirkan konfirmasi penerima.');
        $this->actingAs($vm)->get(route('vm.complaints.review', $complaint))
            ->assertOk()
            ->assertSee('Riwayat Penanganan')
            ->assertSee('Paket diperiksa dan penerima dihubungi.')
            ->assertSee('Menghubungi penerima untuk konfirmasi.')
            ->assertSee('Mohon lampirkan konfirmasi penerima.');
        $this->assertSame(2, $vm->fresh()->notifications()->where('data->complaint_id', $complaint->id)->count());
    }

    private function makeReviewTicket(bool $withHandling = true): array
    {
        $unique = strtoupper(uniqid());
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $vendor = Vendor::create(['name' => 'Vendor Review', 'code' => 'VR-' . strtoupper(substr(uniqid(), -6)), 'active' => true]);
        $threePl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $complaint = Complaint::create([
            'ticket_no' => 'REVIEW-' . $unique,
            'waybill_no' => 'WH-REVIEW-' . $unique,
            'third_party_waybill' => '3PL-REVIEW-01',
            'category' => 'Damage',
            'description' => 'Paket rusak.',
            'source' => 'CS',
            'created_by' => $cs->id,
            'vendor_id' => $vendor->id,
            'status' => 'Diajukan untuk Review VM',
            'accepted_at' => now(),
        ]);
        Assignment::create([
            'complaint_id' => $complaint->id,
            'vendor_id' => $vendor->id,
            'assigned_by' => $vm->id,
            'instruction' => 'Periksa kondisi barang.',
            'assigned_at' => now()->subHour(),
            'deadline' => now()->addDay(),
        ]);
        if ($withHandling) $this->addHandlingAndEvidence($complaint, $threePl);

        return [$vm, $complaint, $vendor, $threePl];
    }

    private function addHandlingAndEvidence(Complaint $complaint, User $threePl): void
    {
        Handling::create([
            'complaint_id' => $complaint->id,
            'user_id' => $threePl->id,
            'version' => 1,
            'investigation' => 'Kemasan luar penyok.',
            'action' => 'Kemasan diganti dan barang diperiksa.',
            'obstacle' => 'Tidak ada.',
            'status' => 'Submitted',
            'submitted_at' => now(),
        ]);
        Evidence::create([
            'complaint_id' => $complaint->id,
            'user_id' => $threePl->id,
            'title' => 'Bukti kondisi',
            'description' => 'URL bukti foto',
            'url' => 'https://example.com/evidence.jpg',
        ]);
    }
}
