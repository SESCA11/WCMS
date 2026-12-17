<?php

namespace Tests\Feature;

use App\Models\Closure;
use App\Models\Complaint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class FinalComplaintReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_vm_report_and_excel_export_include_only_closed_complaints_in_selected_period(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $period = now()->subMonths(2);
        $included = $this->makeComplaint($cs, 'REPORT-FINAL-INCLUDED', 'Closed', $period);
        $this->makeComplaint($cs, 'REPORT-FINAL-OTHER-PERIOD', 'Closed', now()->subMonth());
        $this->makeComplaint($cs, 'REPORT-ACTIVE-SAME-PERIOD', 'Dalam Penanganan', $period);
        $filters = ['month' => $period->month, 'year' => $period->year];

        $page = $this->actingAs($vm)->get(route('reports.index', $filters))
            ->assertOk()
            ->assertViewIs('reports.index')
            ->assertSee($included->ticket_no)
            ->assertDontSee('REPORT-FINAL-OTHER-PERIOD')
            ->assertDontSee('REPORT-ACTIVE-SAME-PERIOD')
            ->assertSee('reports/complaints.xlsx', false);
        $this->assertSame([$included->id], $page->viewData('complaints')->getCollection()->modelKeys());

        $download = $this->get(route('reports.xlsx', $filters))->assertOk();
        $this->assertStringContainsString('.xlsx', $download->headers->get('content-disposition'));
        $path = $download->baseResponse->getFile()->getPathname();
        $xlsxContent = file_get_contents($path);
        $this->assertStringStartsWith("PK\x03\x04", $xlsxContent);
        if (class_exists(\ZipArchive::class)) {
            $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, true, true, false);
            $this->assertSame('No. Tiket', $rows[0][0]);
            $this->assertSame('Prioritas', $rows[0][11]);
            $this->assertSame('Batas SLA', $rows[0][12]);
            $this->assertSame($included->ticket_no, $rows[1][0]);
            $this->assertSame('Closed', $rows[1][count($rows[0]) - 1]);
            $this->assertCount(2, $rows);
        }
    }

    public function test_vm_report_shows_no_final_data_and_download_redirects_when_period_is_empty(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $filters = ['month' => 1, 'year' => 2000];

        $this->actingAs($vm)->get(route('reports.index', $filters))
            ->assertOk()
            ->assertSee('Tidak ada complaint Final/Closed')
            ->assertSee('Tidak ada data untuk diunduh.')
            ->assertDontSee(route('reports.xlsx', $filters), false);

        $this->get(route('reports.xlsx', $filters))
            ->assertRedirect(route('reports.index', $filters))
            ->assertSessionHas('info', 'Tidak ada complaint Final/Closed pada filter tersebut. Tidak ada data untuk diunduh.');
    }

    public function test_cs_can_open_own_closed_complaint_history_without_export_access(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $otherCs = User::factory()->create(['role' => 'cs']);
        $owned = $this->makeComplaint($cs, 'REPORT-CS-OWN', 'Closed', now());
        $this->makeComplaint($otherCs, 'REPORT-CS-OTHER', 'Closed', now());

        $this->actingAs($cs)->get(route('reports.index'))
            ->assertOk()
            ->assertViewIs('reports.index')
            ->assertSee($owned->ticket_no)
            ->assertDontSee('REPORT-CS-OTHER')
            ->assertDontSee(route('reports.xlsx'), false);

        $this->get(route('reports.xlsx'))->assertForbidden();
    }

    public function test_vm_can_reopen_from_history_and_the_same_ticket_returns_to_active_list(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $ticket = $this->makeComplaint($cs, 'REPORT-REOPEN-001', 'Closed', now());
        Closure::create([
            'complaint_id' => $ticket->id,
            'closed_by' => $vm->id,
            'evaluation' => 'Selesai',
            'closing_note' => 'Selesai',
            'closed_at' => $ticket->closed_at,
        ]);

        $this->actingAs($vm)->get(route('reports.index'))
            ->assertOk()
            ->assertSee($ticket->ticket_no)
            ->assertSee('Reopen');

        $this->actingAs($vm)->post(route('complaints.reopen', $ticket), [
            'reason' => 'Masalah belum selesai dan perlu ditangani kembali.',
        ])->assertRedirect(route('complaints.list'));

        $ticket->refresh();
        $this->assertSame('Reopen', $ticket->status);
        $this->assertNull($ticket->closed_at);
        $this->assertSame('REPORT-REOPEN-001', $ticket->ticket_no);
        $this->assertNotNull($ticket->reopened_at);
        $this->assertSame($vm->id, $ticket->reopened_by);
        $this->assertSame(1, $ticket->closures()->count());
        $this->assertDatabaseHas('status_histories', ['complaint_id' => $ticket->id, 'from_status' => 'Closed', 'to_status' => 'Reopen']);
        $this->assertDatabaseHas('activity_logs', ['complaint_id' => $ticket->id, 'action' => 'complaint_reopened']);

        $this->actingAs($vm)->get(route('reports.index'))
            ->assertOk()
            ->assertDontSee($ticket->ticket_no);
        $this->actingAs($vm)->get(route('complaints.list'))
            ->assertOk()
            ->assertSee($ticket->ticket_no);
    }

    private function makeComplaint(User $cs, string $ticketNo, string $status, $closedAt): Complaint
    {
        return Complaint::create([
            'ticket_no' => $ticketNo,
            'waybill_no' => 'WH-' . $ticketNo,
            'third_party_waybill' => '3PL-' . $ticketNo,
            'category' => 'Damage',
            'description' => 'Laporan complaint test.',
            'source' => 'CS',
            'created_by' => $cs->id,
            'priority' => 'High',
            'status' => $status,
            'closed_at' => $status === 'Closed' ? $closedAt : null,
            'updated_at' => $closedAt,
        ]);
    }
}
