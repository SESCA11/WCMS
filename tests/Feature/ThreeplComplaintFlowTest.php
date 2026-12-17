<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Category;
use App\Models\Complaint;
use App\Models\Handling;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ThreeplComplaintFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_threepl_complaint_list_is_scoped_to_assigned_vendor_and_excludes_closed_tickets(): void
    {
        [$user, $vendor, $vm, $ticket] = $this->assignedTicket('Dalam Penanganan', 'Baru');
        [, , , $otherTicket] = $this->assignedTicket('Dalam Penanganan', 'Baru');
        [, , , $closed] = $this->assignedTicket('Closed', 'Selesai');
        $closed->update(['vendor_id' => $vendor->id]);
        $this->assign($closed, $vendor, $vm, 'Closed', 'Selesai');

        $response = $this->actingAs($user)->get(route('3pl.complaints'))->assertOk()
            ->assertSee($ticket->ticket_no)
            ->assertDontSee($otherTicket->ticket_no)
            ->assertDontSee($closed->ticket_no);

        $this->assertSame(1, $response->viewData('complaints')->total());
        $this->assertSame('New', $ticket->fresh()->statusForRole('3pl'));
        $this->actingAs($user)->get(route('3pl.monitoring'))->assertOk()->assertDontSee($ticket->ticket_no)->assertDontSee($otherTicket->ticket_no);
        $this->actingAs($user)->get(route('3pl.handling.show', [$ticket, 'method' => 'manual']))->assertOk()
            ->assertSee('Jenis Complaint')->assertSee('Pengecekan dan Penelusuran')->assertSee('Pengecekan Paket Salah Sortir')->assertSee('Lainnya');
        $this->actingAs($user)->get(route('3pl.handling.show', $otherTicket))->assertForbidden();
    }

    public function test_monitoring_shows_update_modal_and_exports_only_filtered_vendor_tickets(): void
    {
        [$user, , , $ticket] = $this->assignedTicket('Dalam Penanganan', 'Sedang Ditangani');
        [, , , $otherTicket] = $this->assignedTicket('Dalam Penanganan', 'Sedang Ditangani');

        $this->actingAs($user)->get(route('3pl.monitoring'))
            ->assertOk()->assertSee('On Process')->assertSee('Update Baru')->assertSee('SLA Warning')
            ->assertSee('Kirim Update Penanganan')->assertSee('plMonitoringUpdateModal');

        $response = $this->get(route('3pl.monitoring.export', ['search' => $ticket->ticket_no]))
            ->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        ob_start();
        $response->sendContent();
        $xlsxContent = ob_get_clean();
        $temporaryBase = tempnam(sys_get_temp_dir(), 'wcms-monitoring-');
        $path = $temporaryBase.'.xlsx';
        @unlink($temporaryBase);
        file_put_contents($path, $xlsxContent);
        try {
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
            $exportedTickets = $sheet->rangeToArray('A2:A'.$sheet->getHighestRow(), null, true, false);
            $this->assertSame([[$ticket->ticket_no]], $exportedTickets);
            $this->assertNotContains([$otherTicket->ticket_no], $exportedTickets);
        } finally {
            @unlink($path);
        }
    }

    public function test_monitoring_update_can_be_pushed_repeatedly_on_the_same_active_ticket(): void
    {
        [$user, , , $ticket] = $this->assignedTicket('Dalam Penanganan', 'Sedang Ditangani');
        $ticket->update(['accepted_at' => now(), 'accepted_by' => $user->id]);
        $payload = [
            'intent' => 'submit',
            'source' => 'monitoring',
            'action' => 'Paket Sedang Diproses',
        ];

        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), $payload)
            ->assertRedirect(route('3pl.monitoring'))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), $payload)
            ->assertRedirect(route('3pl.monitoring'))->assertSessionHasNoErrors();

        $this->assertSame(2, $ticket->fresh()->handlings()->where('status', 'Progress')->count());
        $this->assertSame('Dalam Penanganan', $ticket->fresh()->status);
        $this->assertSame('Sedang Ditangani', $ticket->fresh()->threepl_status);
    }

    public function test_legacy_on_process_status_can_be_updated_and_is_canonicalized(): void
    {
        [$user, , , $ticket] = $this->assignedTicket('On Process', 'On Process');
        $ticket->update(['accepted_at' => now(), 'accepted_by' => $user->id]);

        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), [
            'intent' => 'submit',
            'source' => 'monitoring',
            'action' => 'Paket Sedang Diproses',
        ])->assertRedirect(route('3pl.monitoring'))->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame('Dalam Penanganan', $ticket->status);
        $this->assertSame('Sedang Ditangani', $ticket->threepl_status);
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'status' => 'Progress']);
    }

    public function test_update_policy_allows_owned_active_states_but_blocks_other_role_and_closed_states(): void
    {
        foreach ([
            ['Dalam Penanganan', 'Sedang Ditangani'],
            ['Perlu Revisi', 'Perlu Revisi'],
            ['Revisi Penanganan', 'Perlu Perbaikan'],
            ['Reopen', 'Reopen'],
        ] as [$status, $threeplStatus]) {
            [$user, , , $ticket] = $this->assignedTicket($status, $threeplStatus);
            $this->actingAs($user)->post(route('3pl.handling.save', $ticket), [
                'intent' => 'submit', 'source' => 'monitoring', 'action' => 'Paket Sedang Diproses',
            ])->assertRedirect(route('3pl.monitoring'))->assertSessionHasNoErrors();
        }

        foreach ([
            ['Diajukan untuk Review VM', 'Menunggu Review'],
            ['Menunggu Follow-up Customer', 'Sedang Ditangani'],
            ['Menunggu Informasi CS', 'Sedang Ditangani'],
            ['Siap Ditutup', 'Selesai'],
            ['Closed', 'Selesai'],
        ] as [$status, $threeplStatus]) {
            [$user, , , $ticket] = $this->assignedTicket($status, $threeplStatus);
            if ($status === 'Closed') $ticket->update(['closed_at' => now()]);
            $this->actingAs($user)->post(route('3pl.handling.save', $ticket), [
                'intent' => 'submit', 'source' => 'monitoring', 'action' => 'Paket Sedang Diproses',
            ])->assertSessionHasErrors('status');
            $this->assertSame(0, $ticket->fresh()->handlings()->count());
        }
    }

    public function test_ticket_detail_highlights_append_only_push_history_with_its_evidence(): void
    {
        Storage::fake('public');
        [$user, , , $ticket] = $this->assignedTicket('Dalam Penanganan', 'Sedang Ditangani');
        $ticket->update(['accepted_at' => now(), 'accepted_by' => $user->id]);
        $firstPush = ['intent' => 'submit', 'source' => 'manual', 'action' => 'Pengecekan Gudang', 'investigation' => 'Paket sedang diperiksa di gudang sortir.'];
        $secondPush = ['intent' => 'submit', 'source' => 'manual', 'action' => 'Penelusuran Paket', 'investigation' => 'Paket ditemukan di area sortir.', 'handling_note' => 'Kurir sudah menerima instruksi.', 'evidence_method' => 'file', 'evidence_files' => [\Illuminate\Http\UploadedFile::fake()->create('bukti-push-02.jpg', 100, 'image/jpeg')]];

        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), $firstPush)->assertRedirect(route('3pl.monitoring'));
        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), $secondPush)->assertRedirect(route('3pl.monitoring'));

        $detail = $this->actingAs($user)->get(route('3pl.handling.show', $ticket))->assertOk()
            ->assertSee('Catatan, instruksi, hasil, dan aktivitas terkait tiket ini dalam satu rangkaian.')
            ->assertSee('Push #1')->assertSee('Push #2')
            ->assertSee('Paket ditemukan di area sortir.')->assertSee('Kurir sudah menerima instruksi.')
            ->assertSee('bukti-push-02.jpg')->assertSee('Lihat')->assertSee('Unduh');
        $this->assertSame(2, $ticket->handlings()->where('status', 'Submitted')->count());
        $this->assertLessThan(strpos($detail->getContent(), 'Push #1'), strpos($detail->getContent(), 'Push #2'));
    }

    public function test_submitted_reply_uses_same_ticket_and_moves_it_to_review_queue(): void
    {
        [$user, $vendor, $vm, $ticket] = $this->assignedTicket('Dalam Penanganan', 'Sedang Ditangani');
        $ticket->update(['accepted_at' => now(), 'accepted_by' => $user->id]);
        Category::create(['name' => 'Damage', 'default_sla_hours' => 24, 'evidence_required' => false, 'active' => true]);

        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), [
            'intent' => 'submit',
            'source' => 'manual',
            'action_detail' => 'Paket diteruskan kepada penerima.',
            'action' => 'Lainnya',
            'action_other' => 'Paket diserahkan ke penerima',
            'investigation' => 'Penerima telah mengonfirmasi paket diterima.',
            'follow_up' => 'Tidak ada tindak lanjut tambahan.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame('Dalam Penanganan', $ticket->status);
        $this->assertSame('Sedang Ditangani', $ticket->fresh()->threepl_status);
        $this->assertSame('Dalam Penanganan', $ticket->statusForRole('3pl'));
        $this->assertSame(1, $ticket->handlings()->count());
        $this->assertDatabaseHas('complaint_handlings', [
            'complaint_id' => $ticket->id,
            'action' => 'Lainnya',
            'action_other' => 'Paket diserahkan ke penerima',
            'status' => 'Submitted',
        ]);
        $this->actingAs($user)->get(route('3pl.complaints'))
            ->assertOk()->assertDontSee($ticket->ticket_no);
        $this->actingAs($user)->get(route('3pl.monitoring'))
            ->assertOk()->assertSee($ticket->ticket_no);
        $this->actingAs($vm)->get(route('vm.monitoring'))->assertOk()->assertSee($ticket->ticket_no);
        $this->assertSame(1, Complaint::whereKey($ticket->id)->count());
    }

    public function test_sidebar_counts_split_new_assignments_from_active_monitoring_and_keep_notifications_separate(): void
    {
        [$user, , , $ticket] = $this->assignedTicket('Dalam Penanganan', 'Baru');

        $this->actingAs($user)->get(route('notifications.live'))->assertOk()->assertJsonPath('task_counts.complaints', 1)
            ->assertJsonPath('task_counts.monitoring', 0)->assertJsonPath('unread_count', 0);

        $this->post(route('3pl.handling.save', $ticket), [
            'intent' => 'progress', 'source' => 'manual', 'action' => 'Pengecekan POD',
            'investigation' => 'POD diperiksa.', 'follow_up' => 'Menunggu informasi kurir.',
        ])->assertRedirect();

        $this->get(route('notifications.live'))->assertOk()->assertJsonPath('task_counts.complaints', 1)
            ->assertJsonPath('task_counts.monitoring', 0)->assertJsonPath('unread_count', 0);
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'status' => 'Draft']);
        $this->assertNull($ticket->fresh()->accepted_at);
    }

    public function test_repeated_threepl_progress_pushes_are_append_only_on_the_same_ticket(): void
    {
        [$user, , $vm, $ticket] = $this->assignedTicket('Dalam Penanganan', 'Sedang Ditangani');
        $ticket->update(['accepted_at' => now(), 'accepted_by' => $user->id]);
        $deadline = $ticket->sla_deadline;
        $assignmentIds = $ticket->assignments()->orderBy('id')->pluck('id')->all();
        $payload = [
            'intent' => 'submit', 'source' => 'manual', 'action' => 'Penelusuran Paket',
            'investigation' => 'Paket sedang ditelusuri di gudang.', 'handling_note' => 'Update berulang yang sama.',
        ];

        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), $payload)->assertRedirect(route('3pl.monitoring'))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), $payload)->assertRedirect(route('3pl.monitoring'))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), $payload)->assertRedirect(route('3pl.monitoring'))->assertSessionHasNoErrors();

        $this->assertSame(1, Complaint::whereKey($ticket->id)->count());
        $this->assertSame(3, $ticket->handlings()->count());
        $this->assertSame([1, 2, 3], $ticket->handlings()->orderBy('version')->pluck('version')->all());
        $this->assertSame($deadline?->toDateTimeString(), $ticket->fresh()->sla_deadline?->toDateTimeString());
        $this->assertSame($assignmentIds, $ticket->fresh()->assignments()->orderBy('id')->pluck('id')->all());
        $this->assertSame('Sedang Ditangani', $ticket->fresh()->threepl_status);
        $this->assertSame(3, $ticket->activities()->where('action', 'handling_progress_saved')->count());
        $this->assertSame(3, $vm->fresh()->notifications()->where('data->complaint_id', $ticket->id)->count());
        $this->actingAs(User::query()->where('role', 'vm')->first())->get(route('complaints.show', $ticket))
            ->assertOk()->assertSee('Riwayat Penanganan')->assertSee('Push #1')->assertSee('Push #3')->assertSee('Paket sedang ditelusuri di gudang.');
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'vendor_id' => $user->vendor_id, 'user_id' => $user->id, 'version' => 1]);
    }

    public function test_vm_revision_keeps_ticket_in_monitoring_and_close_removes_it(): void
    {
        [$user, , $vm, $ticket] = $this->assignedTicket('Dalam Penanganan', 'Sedang Ditangani');
        $deadline = now()->addHours(18)->startOfSecond();
        $ticket->update(['accepted_at' => now(), 'accepted_by' => $user->id, 'sla_deadline' => $deadline]);
        $report = [
            'intent' => 'submit', 'source' => 'manual', 'action' => 'Pengecekan Gudang',
            'investigation' => 'Hasil pengecekan awal.',
        ];

        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), $report)->assertRedirect();
        $this->actingAs($vm)->post(route('complaints.review', $ticket), ['decision' => 'revise', 'note' => 'Mohon cek area sortir.'])->assertRedirect();
        $ticket->refresh();
        $this->assertSame('Dalam Penanganan', $ticket->status);
        $this->assertSame('Perlu Revisi', $ticket->threepl_status);
        $this->assertSame($deadline->toDateTimeString(), $ticket->sla_deadline?->toDateTimeString());
        $this->actingAs($user)->get(route('3pl.monitoring'))->assertOk()->assertSee($ticket->ticket_no);
        $this->actingAs($user)->get(route('3pl.complaints'))->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => ! $complaints->contains('ticket_no', $ticket->ticket_no));

        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), array_merge($report, ['investigation' => 'Hasil revisi sudah diperiksa.']))->assertRedirect();
        $this->assertSame(2, $ticket->handlings()->where('status', 'Submitted')->count());
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'version' => 1, 'revision_reason' => 'Mohon cek area sortir.']);
        $this->assertDatabaseHas('complaint_handlings', ['complaint_id' => $ticket->id, 'version' => 2, 'investigation' => 'Hasil revisi sudah diperiksa.']);

        $this->actingAs($vm)->post(route('complaints.review', $ticket), ['decision' => 'close', 'note' => 'Penanganan diterima.'])->assertRedirect();
        $this->assertSame('Closed', $ticket->fresh()->status);
        $this->actingAs($user)->get(route('3pl.monitoring'))->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => ! $complaints->contains('ticket_no', $ticket->ticket_no));
        $this->actingAs($vm)->get(route('reports.index'))->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => $complaints->contains('ticket_no', $ticket->ticket_no));
    }

    public function test_manual_push_links_optional_evidence_to_its_new_history_record(): void
    {
        Storage::fake('public');
        [$user, , $vm, $ticket] = $this->assignedTicket('Dalam Penanganan', 'Baru');
        $this->actingAs($user)->post(route('3pl.handling.save', $ticket), [
            'intent' => 'submit', 'source' => 'manual', 'action' => 'Upload POD',
            'investigation' => 'POD sudah diunggah.', 'handling_note' => 'Bukti pengiriman terlampir.',
            'evidence_method' => 'file', 'evidence_title' => 'POD tiket',
            'evidence_files' => [\Illuminate\Http\UploadedFile::fake()->create('pod.jpg', 100, 'image/jpeg')],
        ])->assertRedirect(route('3pl.monitoring'))->assertSessionHasNoErrors();

        $handling = $ticket->handlings()->where('status', 'Submitted')->firstOrFail();
        $evidence = $handling->evidences()->firstOrFail();
        $this->assertSame($ticket->id, $evidence->complaint_id);
        $this->assertSame($handling->id, $evidence->handling_id);
        $this->actingAs($vm)->get(route('evidence.download', $evidence))->assertOk();
        $this->actingAs($vm)->get(route('complaints.show', $ticket))->assertOk()->assertSee('POD tiket')->assertSee('Bukti pengiriman terlampir.');
    }

    private function assignedTicket(string $status, string $threeplStatus): array
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $vendor = Vendor::create(['name' => 'Vendor ' . uniqid(), 'code' => 'V' . strtoupper(substr(uniqid(), -6)), 'active' => true]);
        $user = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $ticket = Complaint::create([
            'ticket_no' => '3PL-' . strtoupper(uniqid()),
            'waybill_no' => 'WB-' . strtoupper(uniqid()),
            'category' => 'Damage',
            'description' => 'Paket perlu diperiksa.',
            'source' => 'CS',
            'created_by' => $cs->id,
            'vendor_id' => $vendor->id,
            'status' => $status,
            'threepl_status' => $threeplStatus,
        ]);

        return [$user, $vendor, $vm, $this->assign($ticket, $vendor, $vm, $status, $threeplStatus)];
    }

    private function assign(Complaint $ticket, Vendor $vendor, User $vm, string $status, string $threeplStatus): Complaint
    {
        $ticket->update(['vendor_id' => $vendor->id, 'status' => $status, 'threepl_status' => $threeplStatus]);
        Assignment::create([
            'complaint_id' => $ticket->id,
            'vendor_id' => $vendor->id,
            'assigned_by' => $vm->id,
            'instruction' => 'Mohon ditindaklanjuti.',
            'assigned_at' => now(),
            'deadline' => now()->addDay(),
        ]);

        return $ticket;
    }
}

