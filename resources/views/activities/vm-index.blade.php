@extends('layout')

@section('content')
<div class="vm-activity-history">
    <header class="vm-activity-history-hero">
        <div class="vm-activity-history-heading">
            <span class="vm-activity-history-heading-icon" aria-hidden="true"><i class="bi bi-clock-history"></i></span>
            <x-ui.page-heading eyebrow="CATATAN SISTEM" title="Riwayat Penanganan" description="Seluruh aktivitas penanganan keluhan yang tercatat di WCMS." />
        </div>
        <a class="vm-text-link" href="{{ route('dashboard') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali ke dashboard</a>
    </header>

    <section class="vm-dashboard-panel vm-activity-history-panel" aria-label="Riwayat aktivitas tiket">
        @if($activities->isNotEmpty())
            <ol class="vm-activity-list">
                @foreach($activities as $activity)
                    @php
                        $activityDetails = mb_strtolower((string) $activity->details);
                        [$label, $icon, $tone] = match($activity->action) {
                            'complaint_created' => ['Tiket dibuat', 'bi-plus-lg', 'created'],
                            'sent_to_verification' => ['Tiket dikirim ke verifikasi', 'bi-patch-check', 'status'],
                            'accepted' => ['Assignment diterima 3PL', 'bi-truck', 'handling'],
                            'handling_progress_saved' => ['Progres penanganan diperbarui', 'bi-truck', 'handling'],
                            'threepl_status_changed' => ['Status 3PL diperbarui', 'bi-arrow-left-right', 'status'],
                            'customer_follow_up_completed' => ['Follow-up customer selesai', 'bi-chat-check', 'followup'],
                            'complaint_reopened' => ['Tiket dibuka kembali', 'bi-arrow-counterclockwise', 'revision'],
                            'complaint_resubmitted' => ['Data tiket diajukan ulang', 'bi-arrow-clockwise', 'status'],
                            'vm_note_saved' => ['Catatan VM diperbarui', 'bi-sticky', 'note'],
                            'status_transition' => [
                                str_contains($activityDetails, 'assignment ke ') ? 'Assignment diberikan ke 3PL' : (str_contains($activityDetails, 'siap assignment') ? 'Data tiket diverifikasi VM' : (str_contains($activityDetails, '-> closed') ? 'Complaint ditutup VM' : (str_contains($activityDetails, 'perlu revisi') ? 'Revisi penanganan diminta' : (str_contains($activityDetails, 'menunggu follow-up customer') ? 'Follow-up customer diminta' : 'Status tiket diperbarui')))),
                                'bi-arrow-left-right',
                                'status',
                            ],
                            default => ['Aktivitas tiket', 'bi-clock-history', 'note'],
                        };
                    @endphp
                    <li>
                        <span class="vm-activity-icon vm-activity-icon--{{ $tone }}"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                        <div class="vm-activity-copy">
                            <div class="vm-activity-title"><strong>{{ $label }}</strong>@if($activity->complaint)<a href="{{ route('complaints.show', $activity->complaint) }}">{{ $activity->complaint->ticket_no }}</a>@endif</div>
                            @if($activity->details)<p>{{ $activity->details }}</p>@endif
                            <small>{{ $activity->user?->name ?: 'Pengguna tidak tersedia' }}{{ $activity->user?->role ? ' · '.strtoupper($activity->user->role) : '' }}</small>
                        </div>
                        <time datetime="{{ $activity->created_at?->toIso8601String() }}">{{ $activity->created_at?->locale('id')->translatedFormat('d M Y, H:i') }}</time>
                    </li>
                @endforeach
            </ol>
            <div class="vm-activity-history-pagination">{{ $activities->links() }}</div>
        @else
            <div class="vm-empty-state"><i class="bi bi-clock-history" aria-hidden="true"></i><div><strong>Belum ada aktivitas tercatat</strong><p>Perubahan tiket akan muncul di halaman ini.</p></div></div>
        @endif
    </section>
</div>
@endsection
