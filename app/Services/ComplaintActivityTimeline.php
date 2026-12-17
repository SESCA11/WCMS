<?php

namespace App\Services;

use App\Models\Complaint;
use Illuminate\Support\Collection;

class ComplaintActivityTimeline
{
    /** Build a read-only, deduplicated timeline from the complaint's existing event records. */
    public function for(Complaint $complaint): Collection
    {
        $events = collect();
        $activities = $complaint->activities;
        $seenActivityEvents = [];

        foreach ($activities as $activity) {
            $activityKey = implode('|', [(int) $activity->user_id, (string) $activity->action, (string) $activity->details]);
            $activityTimestamp = $activity->created_at?->getTimestamp();
            if (isset($seenActivityEvents[$activityKey]) && $activityTimestamp !== null && abs($activityTimestamp - $seenActivityEvents[$activityKey]) <= 5) {
                continue;
            }
            if ($activityTimestamp !== null) $seenActivityEvents[$activityKey] = $activityTimestamp;
            // Formal 3PL reports and evidence have their own records below; their
            // activity log rows are implementation details, not separate events.
            if (in_array($activity->action, ['message_added', 'handling_progress_saved', 'handling_draft_saved', 'evidence_uploaded', 'threepl_handling_update'], true)) {
                continue;
            }

            if ($activity->action === 'status_transition' && $activities->contains(fn ($other): bool =>
                $other->action === 'cs_confirmation_provided'
                && (int) $other->user_id === (int) $activity->user_id
                && $this->near($other->created_at, $activity->created_at)
            )) {
                continue;
            }

            if ($activity->action === 'handling_revision_requested' && $activities->contains(fn ($other): bool =>
                $other->action === 'status_transition'
                && (int) $other->user_id === (int) $activity->user_id
                && str_contains((string) $other->details, '-> Perlu Revisi')
                && $this->near($other->created_at, $activity->created_at)
            )) {
                continue;
            }

            if ($activity->action === 'status_transition' && $complaint->handlings->contains(fn ($handling): bool =>
                $handling->status === 'Submitted'
                && (int) $handling->user_id === (int) $activity->user_id
                && str_contains((string) $activity->details, '-> Diajukan untuk Review VM')
                && $this->near($activity->created_at, $handling->submitted_at ?: $handling->created_at)
            )) {
                continue;
            }

            if ($activity->action === 'status_transition' && str_contains(mb_strtolower((string) $activity->details), 'dibuka kembali') && $activities->contains(fn ($other): bool =>
                $other->action === 'complaint_reopened'
                && (int) $other->user_id === (int) $activity->user_id
                && $this->near($other->created_at, $activity->created_at)
            )) {
                continue;
            }

            if ($activity->action === 'status_transition' && str_contains(mb_strtolower((string) $activity->details), 'melanjutkan perbaikan balasan vm')) {
                continue;
            }

            if (in_array($activity->action, ['sent_to_verification', 'cs_confirmation_provided'], true) && $activities->contains(fn ($other): bool =>
                $other->action === 'status_transition'
                && (int) $other->user_id === (int) $activity->user_id
                && $this->near($other->created_at, $activity->created_at)
                && ($activity->action !== 'sent_to_verification' || str_contains((string) $other->details, '-> Menunggu Verifikasi'))
            )) {
                continue;
            }

            $event = $this->event(
                $activity->created_at,
                $activity->user,
                $this->activityLabel($activity->action, $activity->details),
                $activity->details,
                'activity-'.$activity->id,
            );
            if ($activity->action === 'status_transition' && str_contains(mb_strtolower((string) $activity->details), 'assignment ke ')) {
                $assignment = $complaint->assignments->first(fn ($item) =>
                    (int) $item->assigned_by === (int) $activity->user_id && $this->near($item->assigned_at, $activity->created_at)
                );
                if ($assignment) {
                    $event['recipient'] = $assignment->vendor?->name ?: '3PL';
                    if (filled($assignment->instruction)) $event['description'] = trim(($event['description'] ?: '').' · Instruksi: '.$assignment->instruction);
                }
            }
            $events->push($event);
        }

        foreach ($complaint->histories as $history) {
            $hasActivityTwin = $activities->contains(function ($activity) use ($history): bool {
                if ($activity->action !== 'status_transition' || (int) $activity->user_id !== (int) $history->user_id) {
                    return false;
                }

                $statusPair = trim((string) $history->from_status).' -> '.trim((string) $history->to_status);
                return str_starts_with((string) $activity->details, $statusPair)
                    && $this->near($activity->created_at, $history->created_at);
            });

            if (! $hasActivityTwin) {
                $events->push($this->event(
                    $history->created_at,
                    $history->user,
                    'Status diperbarui'.($history->to_status ? ': '.$history->to_status : ''),
                    $history->note,
                    'history-'.$history->id,
                ));
            }
        }

        foreach ($complaint->assignments as $assignment) {
            $assignmentLogExists = $activities->contains(fn ($activity): bool =>
                $activity->action === 'status_transition'
                && str_contains(mb_strtolower((string) $activity->details), 'assignment ke ')
                && (int) $activity->user_id === (int) $assignment->assigned_by
                && $this->near($activity->created_at, $assignment->assigned_at)
            );

            if (! $assignmentLogExists) {
                $events->push($this->event(
                    $assignment->assigned_at,
                    $assignment->assigner,
                    'Tiket di-assign ke '.($assignment->vendor?->name ?: '3PL'),
                    $assignment->instruction,
                    'assignment-'.$assignment->id,
                ));
            }
        }

        foreach ($complaint->handlings as $handling) {
            if ($handling->status === 'Draft') {
                continue;
            }

            $description = collect([
                $handling->action_detail ?: $handling->action,
                $handling->investigation ? 'Hasil pengecekan: '.$handling->investigation : null,
                $handling->handling_note ? 'Catatan penanganan: '.$handling->handling_note : null,
                $handling->follow_up ? 'Tindak lanjut: '.$handling->follow_up : null,
                $handling->obstacle ? 'Kendala: '.$handling->obstacle : null,
            ])->filter()->implode(' · ');

            $event = $this->event(
                $handling->submitted_at ?: $handling->created_at,
                $handling->user,
                ($handling->status === 'Update' ? 'Update penanganan 3PL · #'.$handling->version : ($handling->status === 'Submitted' ? 'Push #'.$handling->version.' · Hasil penanganan diajukan ke VM' : 'Progres penanganan diperbarui · #'.$handling->version)).' · '.($handling->progress_status ?: $handling->action_detail ?: $handling->action),
                $description,
                'handling-'.$handling->id,
            );
            $event['type'] = 'handling';
            $event['recipient'] = 'VM';
            $event['attachments'] = ($handling->relationLoaded('evidences') ? $handling->evidences : collect())->map(fn ($evidence) => [
                'label' => collect([$evidence->title ?: basename($evidence->path ?: (string) $evidence->url), $evidence->description])->filter()->implode(' · '),
                'url' => route('evidence.preview', $evidence),
            ])->values()->all();
            $events->push($event);
        }

        foreach ($complaint->roleStatusHistories->where('role', '3pl') as $statusHistory) {
            if ($statusHistory->to_status !== 'Sedang Ditangani') {
                continue;
            }
            if ($complaint->handlings->contains(fn ($handling): bool =>
                (int) $handling->user_id === (int) $statusHistory->user_id
                && $this->near($handling->created_at, $statusHistory->created_at)
            )) {
                continue;
            }
            $hasStatusLog = $activities->contains(fn ($activity): bool =>
                in_array($activity->action, ['threepl_status_changed', 'accepted'], true)
                && (int) $activity->user_id === (int) $statusHistory->user_id
                && ($activity->action === 'accepted' || str_contains((string) $activity->details, 'Sedang Ditangani'))
                && $this->near($activity->created_at, $statusHistory->created_at)
            );
            if (! $hasStatusLog) {
                $events->push($this->event(
                    $statusHistory->created_at,
                    $statusHistory->user,
                    'Penanganan dimulai',
                    $statusHistory->reason,
                    'role-status-'.$statusHistory->id,
                ));
            }
        }

        foreach ($complaint->revisions as $revision) {
            $hasStatusTwin = $activities->contains(fn ($activity): bool =>
                $activity->action === 'status_transition'
                && (int) $activity->user_id === (int) $revision->user_id
                && str_contains((string) $activity->details, '-> Perlu Revisi')
                && $this->near($activity->created_at, $revision->created_at)
            );
            if ($hasStatusTwin) {
                continue;
            }

            $events->push($this->event(
                $revision->created_at,
                $revision->user,
                $revision->type === 'handling' ? 'Revisi penanganan diminta' : 'Data tiket perlu dilengkapi',
                ($revision->type === 'handling' ? 'Catatan revisi VM: ' : '').$revision->reason,
                'revision-'.$revision->id,
            ));
        }

        $viewer = auth()->user();
        foreach ($complaint->messages->where('internal', false)->filter(function ($message) use ($viewer): bool {
            if (! $viewer || $viewer->role === 'vm' || (int) $message->user_id === (int) $viewer->id) return true;
            if ($message->recipients->contains('id', $viewer->id)) return true;
            return $message->recipient_role === $viewer->role || $message->recipient_role === null;
        }) as $message) {
            $senderRole = $message->user?->role;
            $recipientRole = $message->recipient_role;
            $recipientLabel = match ($recipientRole) {
                'cs' => 'CS', '3pl' => '3PL', 'vm' => 'VM', default => null,
            };
            $title = match ([$senderRole, $recipientRole]) {
                ['vm', 'cs'] => 'Follow-up VM kepada CS',
                ['vm', '3pl'] => 'Instruksi VM kepada 3PL',
                ['cs', 'vm'] => 'Informasi tambahan CS',
                ['3pl', 'vm'] => 'Update penanganan 3PL',
                default => 'Pembaruan tiket',
            };
            $event = $this->event($message->created_at, $message->user, $title, $message->body, 'message-'.$message->id);
            $event['type'] = 'update';
            $recipientNames = $message->recipients->pluck('name')->filter()->unique()->join(', ');
            $event['recipient'] = $recipientLabel ? $recipientLabel.($recipientNames !== '' ? ' · '.$recipientNames : '') : null;
            $event['read_state'] = $message->recipients->isEmpty()
                ? ($message->reads->isNotEmpty() ? 'Dibaca' : 'Terkirim')
                : 'Dibaca '.$message->recipients->filter(fn ($recipient) => filled($recipient->pivot->read_at))->count().'/'.$message->recipients->count();
            $viewerRecipient = $viewer ? $message->recipients->firstWhere('id', $viewer->id) : null;
            $event['read_by_viewer'] = (int) ($message->user_id ?? 0) === (int) ($viewer?->id ?? -1)
                || filled($viewerRecipient?->pivot?->read_at);
            if ($viewerRecipient && filled($viewerRecipient->pivot->read_at)) $event['viewer_read_label'] = 'Dibaca';
            $events->push($event);
        }

        foreach ($complaint->evidences->whereNull('handling_id') as $evidence) {
            $event = $this->event(
                $evidence->created_at,
                $evidence->user,
                'Bukti penanganan diunggah',
                collect([$evidence->title ?: basename($evidence->path ?: (string) $evidence->url), $evidence->description])->filter()->implode(' · '),
                'evidence-'.$evidence->id,
            );
            $event['type'] = 'system';
            $event['recipient'] = null;
            $event['attachments'] = [];
            $events->push($event);
        }

        return $events->filter(fn (array $event): bool => $event['at'] !== null)
            ->sort(function (array $left, array $right): int {
                $timeOrder = $right['at']->getTimestamp() <=> $left['at']->getTimestamp();
                if ($timeOrder !== 0) return $timeOrder;
                preg_match('/-(\d+)$/', $left['key'], $leftId);
                preg_match('/-(\d+)$/', $right['key'], $rightId);
                return ((int) ($rightId[1] ?? 0)) <=> ((int) ($leftId[1] ?? 0));
            })->values();
    }

    private function event($at, $user, string $title, ?string $description, string $key): array
    {
        return [
            'key' => $key,
            'at' => $at,
            'role' => $user?->role,
            'actor' => $user?->name,
            'title' => $title,
            'description' => filled($description) ? trim($description) : null,
            'type' => 'system',
            'recipient' => null,
            'attachments' => [],
        ];
    }

    private function near($left, $right): bool
    {
        return $left && $right && abs($left->getTimestamp() - $right->getTimestamp()) <= 5;
    }

    private function activityLabel(string $action, ?string $details): string
    {
        if ($action === 'status_transition' && preg_match('/->\s*([^:]+)/', (string) $details, $match)) {
            $target = trim($match[1]);
            if (str_starts_with((string) $details, 'Menunggu Informasi CS -> Diajukan untuk Review VM')) {
                return 'Informasi tambahan CS diterima VM';
            }
            return match ($target) {
                'Siap Assignment' => 'Tiket diverifikasi VM',
                'Dalam Penanganan' => str_contains(mb_strtolower((string) $details), 'assignment ke ')
                    ? 'Tiket di-assign kepada 3PL'
                    : 'Penanganan dilanjutkan',
                'Diajukan untuk Review VM' => 'Hasil penanganan diajukan kepada VM',
                'Perlu Revisi', 'Revisi Penanganan' => 'VM meminta revisi penanganan',
                'Menunggu Follow-up Customer' => 'VM meminta follow-up customer',
                'Menunggu Informasi CS' => 'VM meminta informasi tambahan dari CS',
                'Menunggu Verifikasi' => 'Tiket dikirim untuk verifikasi',
                'Closed' => 'Tiket ditutup VM',
                'Rejected' => 'Tiket dikembalikan kepada CS',
                default => 'Status tiket diperbarui',
            };
        }

        return [
            'complaint_created' => 'Tiket dibuat',
            'sent_to_verification' => 'Tiket dikirim ke antrean verifikasi',
            'status_transition' => 'Status tiket diperbarui',
            'accepted' => 'Assignment diterima 3PL',
            'handling_progress_saved' => 'Progres penanganan diperbarui',
            'threepl_status_changed' => 'Status penanganan 3PL diperbarui',
            'customer_follow_up_completed' => 'Follow-up customer selesai',
            'customer_follow_up_waiting' => 'Customer dihubungi, menunggu jawaban',
            'vendor_customer_followup_requested' => '3PL meminta follow-up customer',
            'customer_followup_saved' => 'CS menyimpan hasil follow-up',
            'customer_followup_sent_to_vendor' => 'Hasil follow-up dikirim ke 3PL',
            'customer_followup_cs_pushed' => 'CS mengirim update follow-up ke 3PL',
            'customer_followup_forwarded_to_cs' => 'VM meneruskan permintaan 3PL ke CS',
            'customer_followup_cs_completed' => 'CS menyelesaikan follow-up customer',
            'customer_followup_result_forwarded_to_vendor' => 'VM meneruskan hasil CS ke 3PL',
            'customer_followup_cs_result_sent_to_vendor' => 'CS mengirim hasil konfirmasi customer ke 3PL',
            'customer_followup_received_by_vendor' => '3PL membaca hasil follow-up customer',
            'customer_followup_vendor_followed_up' => '3PL menindaklanjuti informasi customer',
            'threepl_handling_update' => 'Update penanganan 3PL',
            'complaint_reopened' => 'Tiket dibuka kembali',
            'complaint_resubmitted' => 'Data tiket diajukan ulang',
            'complaint_data_updated' => 'Data tiket diperbarui',
            'vendor_identified' => 'Vendor 3PL diidentifikasi',
            'sla_initialized' => 'SLA tiket dimulai',
            'evidence_uploaded' => 'Bukti penanganan diunggah',
            'cs_confirmation_provided' => 'Informasi tambahan dikirim CS',
            'vm_note_saved' => 'Catatan VM diperbarui',
            'recommended_vendor_changed' => 'Pilihan 3PL diperbarui',
            'recommended_vendor_overridden' => 'VM mengubah pilihan 3PL',
            'customer_satisfaction_recorded' => 'Penilaian customer dicatat',
        ][$action] ?? str($action)->replace('_', ' ')->ucfirst()->toString();
    }
}
