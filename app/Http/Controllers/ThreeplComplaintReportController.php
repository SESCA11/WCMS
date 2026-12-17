<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Complaint;
use App\Models\ComplaintReport;
use App\Models\Evidence;
use App\Models\FollowUp;
use App\Models\ThreeplComplaint;
use App\Models\User;
use App\Notifications\ComplaintNotification;
use App\Services\TicketNumberGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\ExcelFixture;
use Throwable;
use Whoops\Handler\PlainTextHandler;

use function PHPUnit\Framework\returnCallback;

class ThreeplComplaintReportController extends Controller
{
    public function create()
    {
        abort_unless(auth()->user()?->role === '3pl' && auth()->user()->vendor_id !== null, 403);

        return view('complaints.3pl-input-placeholder', [
            'issueTypes' => ComplaintReport::ISSUE_TYPES,
            'csIssues' => ComplaintReport::CS_ISSUES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user?->role === '3pl' && $user->vendor_id !== null, 403);

        $data = $request->validate([
            'waybill_no' => ['nullable', 'string', 'max:100'],
            'vendor_waybill' => ['nullable', 'string', 'max:100'],
            'issue_type' => ['required', 'string', 'in:'.implode(',', ComplaintReport::ISSUE_TYPES)],
            'other_issue' => ['required_if:issue_type,Lainnya', 'nullable', 'string', 'min:3', 'max:500'],
            'details' => ['required', 'string', 'min:10', 'max:5000'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx', 'max:10240'],
        ], [
            'issue_type.required' => 'Pilih Jenis Kendala.',
            'details.required' => 'Detail Kendala wajib diisi.',
            'details.min' => 'Detail Kendala minimal 10 karakter.',
            'other_issue.required_if' => 'Jelaskan jenis kendala lainnya.',
            'other_issue.min' => 'Jenis kendala lainnya minimal 3 karakter.',
            'evidence.mimes' => 'Bukti harus berupa JPG, PNG, WEBP, PDF, DOC, atau DOCX.',
            'evidence.max' => 'Ukuran bukti maksimal 10 MB.',
        ]);

        $waybill = filled($data['waybill_no'] ?? null) ? trim((string) $data['waybill_no']) : null;
        $vendorWaybill = filled($data['vendor_waybill'] ?? null) ? trim((string) $data['vendor_waybill']) : null;
        $otherIssue = filled($data['other_issue'] ?? null) ? trim($data['other_issue']) : null;
        $recipientRole = in_array($data['issue_type'], ComplaintReport::CS_ISSUES, true) ? 'cs' : 'vm';
        $storedPath = null;
        try {
            $ticket = DB::transaction(function () use ($request, $user, $data, $waybill, $vendorWaybill, $otherIssue, $recipientRole, &$storedPath): Complaint {
                $file = $request->file('evidence');
                if ($file) {
                    $storedPath = $file->store('complaint-reports/'.$user->vendor_id, 'public');
                    if (!$storedPath) {
                        throw ValidationException::withMessages(['evidence' => 'Bukti gagal disimpan. Silakan coba lagi.']);
                    }
                }

                $category = $data['issue_type'] === 'Lainnya'
                    ? ($otherIssue ?: Complaint::UNCLASSIFIED_CATEGORY)
                    : $data['issue_type'];
                $duplicateTicket = Complaint::query()
                    ->where('source', '3PL')
                    ->where('vendor_id', $user->vendor_id)
                    ->where('created_by', $user->id)
                    ->where('waybill_no', $waybill)
                    ->where('third_party_waybill', $vendorWaybill)
                    ->where('category', $category)
                    ->whereNotIn('status', ['Closed', 'Rejected'])
                    ->lockForUpdate()
                    ->first();
                if ($duplicateTicket) {
                    throw ValidationException::withMessages(['waybill_no' => 'Tiket aktif dengan kombinasi resi dan jenis kendala yang sama sudah ada ('.$duplicateTicket->ticket_no.').']);
                }
                $ticketNo = app(TicketNumberGenerator::class)->next('3PL');
                $ticket = Complaint::create([
                    'ticket_no' => $ticketNo,
                    'waybill_no' => $waybill,
                    'third_party_waybill' => $vendorWaybill,
                    'category' => $category,
                    'description' => trim($data['details']),
                    'source' => '3PL',
                    'status' => 'New',
                    'vm_status' => 'New',
                    'threepl_status' => 'New',
                    'vendor_id' => $user->vendor_id,
                    'reporting_vendor_id' => $user->vendor_id,
                    'created_by' => $user->id,
                    'submitted_by' => $user->id,
                    'submitted_at' => now(),
                ]);
                // Direct 3PL tickets always use the fixed 24-hour SLA. The
                // start is the persisted creation timestamp, so later status
                // changes cannot restart the clock.
                $ticket->update([
                    'sla_started_at' => $ticket->created_at,
                    'sla_deadline' => $ticket->created_at->copy()->addHours(24),
                    'sla_status' => 'On Track',
                    'sla_history' => [[
                        'type' => 'initial', 'hours' => 24, 'started_at' => $ticket->created_at->toIso8601String(),
                        'deadline' => $ticket->created_at->copy()->addHours(24)->toIso8601String(), 'set_by' => $user->id,
                    ]],
                ]);
                ThreeplComplaint::create([
                    'complaint_id' => $ticket->id,
                    'vendor_id' => $user->vendor_id,
                    'created_by' => $user->id,
                    'issue_type' => $data['issue_type'],
                    'vendor_waybill' => $vendorWaybill,
                    'details' => trim($data['details']),
                ]);

                $ticket->histories()->create([
                    'user_id' => $user->id,
                    'to_status' => 'New',
                    'note' => 'Tiket baru dibuat oleh 3PL dan dikirim langsung ke monitoring VM.',
                ]);
                ActivityLog::create([
                    'complaint_id' => $ticket->id,
                    'user_id' => $user->id,
                    'action' => 'complaint_created',
                    'details' => 'Tiket '.$ticket->ticket_no.' dibuat oleh 3PL '.$user->name.' dan langsung terhubung ke vendor '.$user->vendor_id.'.',
                ]);
                ActivityLog::create([
                    'complaint_id' => $ticket->id,
                    'user_id' => $user->id,
                    'action' => 'vendor_identified',
                    'details' => 'Vendor '.$user->vendor_id.' diidentifikasi dari relasi akun 3PL terautentikasi.',
                ]);
                ActivityLog::create([
                    'complaint_id' => $ticket->id,
                    'user_id' => $user->id,
                    'action' => 'sla_initialized',
                    'details' => 'SLA tiket input mandiri 3PL dimulai saat dibuat dengan durasi 24 jam.',
                ]);
                if ($storedPath) {
                    Evidence::create([
                        'complaint_id' => $ticket->id,
                        'user_id' => $user->id,
                        'title' => $file?->getClientOriginalName() ?: 'Bukti input 3PL',
                        'path' => $storedPath,
                    ]);
                }
                // Every 3PL ticket is actionable by CS while remaining one
                // complaint record shared by CS, VM, and the reporting 3PL.
                $cs = User::query()->where('role', 'cs')->where('active', true)->orderBy('id')->first();
                if ($cs) {
                        FollowUp::create([
                            'complaint_id' => $ticket->id,
                            'created_by' => $user->id,
                            'assigned_cs_id' => $cs->id,
                            'cs_assigned_at' => now(),
                            'request_submission_token' => (string) \Illuminate\Support\Str::uuid(),
                            'method' => 'Permintaan 3PL',
                            'result' => trim($data['details']),
                            'status' => 'Waiting',
                            'issue_type' => $data['issue_type'],
                            'issue_details' => trim($data['details']),
                            'follow_up_source' => '3PL',
                            'follow_up_status' => 'Menunggu Konfirmasi CS',
                        ]);
                    }
                $recipients = User::query()->where('role', $recipientRole)->where('active', true)->get();
                $recipients->each(fn (User $recipient) => $recipient->notify(new ComplaintNotification(
                    'Tiket keluhan baru · '.$ticket->ticket_no,
                    'Tiket '.$ticket->ticket_no.' dari vendor '.$user->vendor_id.' perlu ditindaklanjuti.',
                    $ticket->id,
                    'complaint_created',
                )));

                User::query()->where('role', 'vm')->where('active', true)->get()->each(
                    fn (User $recipient) => $recipient->notify(new ComplaintNotification(
                        'Tiket baru dari 3PL',
                        $ticket->ticket_no.' masuk ke Monitoring Keluhan VM dengan status New.',
                        $ticket->id,
                        'complaint_created',
                    ))
                );

                return $ticket;
            });
        } catch (Throwable $exception) {
            if ($storedPath) {
                Storage::disk('public')->delete($storedPath);
            }
            throw $exception;
        }

        return redirect()->route('3pl.input')->with('ok', 'Tiket '.$ticket->ticket_no.' berhasil dikirim dan masuk ke alur penanganan.');
    }
} 

