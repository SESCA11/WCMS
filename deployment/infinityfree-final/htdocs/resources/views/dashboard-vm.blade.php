<div class="vm-dashboard-page">
    <header class="wcms-welcome">
        <x-ui.page-heading title="Dashboard VM" eyebrow="OVERVIEW / VENDOR MANAGEMENT" description="Pantau verifikasi, penanganan mitra 3PL, dan SLA complaint dari satu tempat.">
            <x-slot:meta><div class="wcms-welcome-meta"><span>Selamat datang, <strong>{{ auth()->user()->name }}</strong></span><time datetime="{{ now()->toDateString() }}"><i class="bi bi-calendar3" aria-hidden="true"></i>{{ now()->locale('id')->translatedFormat('l, d F Y') }}</time></div></x-slot:meta>
            <a class="btn btn-primary" href="{{ route('vm.verification') }}"><i class="bi bi-inbox" aria-hidden="true"></i>Daftar Tiket Verifikasi <span>{{ number_format($stats['verification']) }}</span></a>
        </x-ui.page-heading>
    </header>
    <x-ui.period-filter :period-key="$periodKey" :from-date="$fromDate" :to-date="$toDate" :period-label="$periodLabel" :extended="true" />

    <section class="wcms-stat-grid" aria-label="Ringkasan complaint {{ $periodLabel }}">
        <x-ui.stat-card label="Total Complaint" :value="$stats['total']" href="{{ route('vm.monitoring') }}" icon="ticket-perforated" tone="primary" hint="{{ $periodLabel }}" />
        <x-ui.stat-card label="Menunggu Verifikasi" :value="$stats['verification']" href="{{ route('vm.verification') }}" icon="hourglass-split" tone="warning" hint="Perlu pemeriksaan" />
        <x-ui.stat-card label="On Process" :value="$stats['inProgress']" href="{{ route('vm.monitoring', ['status' => 'Dalam Penanganan']) }}" icon="arrow-repeat" tone="primary" hint="Dalam alur kerja" />
        <x-ui.stat-card label="Menunggu Review" :value="$stats['review']" href="{{ route('vm.monitoring', ['status' => 'Diajukan untuk Review VM']) }}" icon="eye" tone="review" hint="Perlu keputusan VM" />
        <x-ui.stat-card label="Memerlukan Revisi" :value="$stats['revision']" href="{{ route('vm.monitoring', ['status' => 'Perlu Revisi']) }}" icon="arrow-repeat" tone="warning" hint="Perlu dipantau" />
        <x-ui.stat-card label="Ditutup" :value="$stats['closed']" href="{{ route('reports.index') }}" icon="check2-circle" tone="success" hint="Selesai pada periode ini" />
    </section>

    @php
        $trendMax = max(1, collect($trend)->max('total') ?? 0);
        $statusTotal = (int) $statusDistribution->sum('total');
        $statusTones = ['new' => '#d4a914', 'handling' => '#3973c6', 'review' => '#8061c2', 'revision' => '#d77a38', 'closed' => '#3a8a61', 'neutral' => '#8795a8'];
        $statusStops = [];
        $statusOffset = 0;
        foreach ($statusDistribution as $status) {
            $share = $statusTotal > 0 ? ($status->total / $statusTotal) * 100 : 0;
            $tone = \App\Models\Complaint::statusTone($status->status);
            $color = $statusTones[$tone] ?? '#7890ad';
            $statusStops[] = $color.' '.$statusOffset.'% '.($statusOffset + $share).'%';
            $statusOffset += $share;
        }
    @endphp
    <section class="vm-dashboard-chart-grid" aria-label="Grafik complaint {{ $period }} hari terakhir">
        <article class="vm-dashboard-panel vm-chart-panel" aria-labelledby="vm-trend-title">
            <div class="vm-panel-heading"><div><span class="vm-section-kicker">TREN COMPLAINT</span><h2 id="vm-trend-title">Tiket Masuk</h2><p>{{ $periodLabel }} · {{ number_format($stats['total']) }} tiket</p></div>
                <div class="vm-dashboard-period" role="group" aria-label="Pilih periode tren">
                    @foreach([7 => '7 hari', 30 => '30 hari', 90 => '90 hari'] as $days => $label)
                        <a href="{{ route('dashboard', ['period' => $days]) }}" @class(['active' => (int) $period === $days]) @if((int) $period === $days) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div @class(['vm-trend-chart', 'vm-trend-chart--medium' => $period > 7 && $period <= 30, 'vm-trend-chart--long' => $period > 30]) style="grid-template-columns: repeat({{ $period }}, minmax(0, 1fr))" role="img" aria-label="Grafik jumlah tiket masuk setiap hari selama {{ $period }} hari terakhir">
                @foreach($trend as $point)
                    <div class="vm-trend-column" title="{{ $point['label'] }}: {{ $point['total'] }} tiket">
                        <span class="vm-trend-value">{{ $point['total'] ?: '' }}</span>
                        <span class="vm-trend-bar" style="--bar-height: {{ $point['total'] ? max(5, (int) round(($point['total'] / $trendMax) * 100)) : 0 }}%"></span>
                        <span class="vm-trend-label">{{ $point['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </article>

        <article class="vm-dashboard-panel vm-chart-panel" aria-labelledby="vm-status-chart-title">
            <div class="vm-panel-heading"><div><span class="vm-section-kicker">KOMPOSISI TIKET</span><h2 id="vm-status-chart-title">Berdasarkan Status</h2><p>Status tiket pada periode terpilih</p></div></div>
            @if($statusDistribution->isNotEmpty())
                @if($statusDistribution->count() === 1)
                    @php $singleStatus = $statusDistribution->first(); @endphp
                    <div class="vm-status-single">
                        <span class="vm-status-single-icon"><i class="bi bi-bar-chart-line" aria-hidden="true"></i></span>
                        <strong>{{ number_format($singleStatus->total) }}</strong>
                        <span>{{ $singleStatus->status }}</span>
                        <div role="img" aria-label="Semua tiket berstatus {{ $singleStatus->status }}"><i></i></div>
                    </div>
                @else
                    <div class="vm-status-chart" aria-label="Komposisi status complaint pada periode terpilih">
                        <div class="vm-status-donut-wrap">
                            <div class="vm-status-donut" style="--status-donut: conic-gradient({{ implode(', ', $statusStops) }})" role="img" aria-label="{{ number_format($statusTotal) }} tiket dalam {{ $statusDistribution->count() }} status"><span><strong>{{ number_format($statusTotal) }}</strong><small>Total tiket</small></span></div>
                        </div>
                        <ul class="vm-status-legend">
                            @foreach($statusDistribution as $status)
                                @php $tone = \App\Models\Complaint::statusTone($status->status); @endphp
                                <li><span class="vm-status-legend-dot" style="--legend-color: {{ $statusTones[$tone] ?? '#7890ad' }}"></span><span>{{ $status->status }}</span><strong>{{ number_format($status->total) }}</strong></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @else
                <div class="vm-empty-state vm-empty-state--compact"><i class="bi bi-bar-chart" aria-hidden="true"></i><div><strong>Belum ada data</strong><p>Grafik akan terisi saat tiket masuk.</p></div></div>
            @endif
        </article>
    </section>

    <section class="vm-dashboard-panel" aria-labelledby="vm-attention-title">
        <div class="vm-panel-heading">
            <div><span class="vm-section-kicker">ANTREAN OPERASIONAL</span><h2 id="vm-attention-title">Perlu Tindak Lanjut</h2><p>Tiket aktif yang menunggu keputusan VM atau membutuhkan perhatian SLA.</p></div>
            <a class="vm-text-link" href="{{ route('vm.monitoring') }}">Buka monitoring <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </div>
        @if($attentionComplaints->isNotEmpty())
            <div class="table-responsive">
                <table class="table align-middle vm-attention-table">
                    <thead><tr><th>No. Ticket</th><th>No. Resi Wahana</th><th>No. Resi 3PL</th><th>Jenis Complaint</th><th>3PL</th><th>Status</th><th>Informasi SLA</th><th><span class="visually-hidden">Aksi</span></th></tr></thead>
                    <tbody>
                    @foreach($attentionComplaints as $complaint)
                        @php
                            $slaMinutes = $complaint->sla_deadline ? (int) now()->diffInMinutes($complaint->sla_deadline, false) : null;
                            $statusLabel = $complaint->simpleStatusForRole('vm');
                            $statusTone = \App\Models\Complaint::statusTone($statusLabel);
                        @endphp
                        <tr>
                            <td><strong class="vm-ticket-number">{{ $complaint->ticket_no }}</strong></td>
                            <td>{{ $complaint->waybill_no ?: 'Belum tersedia' }}</td>
                            <td>{{ $complaint->third_party_waybill ?: 'Belum tersedia' }}</td>
                            <td>{{ $complaint->category ?: 'Belum dikategorikan' }}</td>
                            <td>{{ $complaint->vendor?->name ?: 'Belum ditugaskan' }}</td>
                            <td><span class="vm-status-badge wcms-status--{{ $statusTone }}">{{ $statusLabel }}</span></td>
                            <td>
                                @if($slaMinutes === null)
                                    <span class="vm-sla-info">Belum ditetapkan</span>
                                @elseif($slaMinutes < 0)
                                    <span class="vm-sla-info vm-sla-info--late"><strong>Melewati SLA</strong><small>{{ (int) ceil(abs($slaMinutes) / 60) }} jam · {{ $complaint->sla_deadline->format('d M Y, H:i') }}</small></span>
                                @else
                                    <span class="vm-sla-info {{ $slaMinutes <= 240 ? 'vm-sla-info--soon' : '' }}"><strong>{{ $slaMinutes <= 240 ? 'Mendekati SLA' : 'Sisa waktu' }}</strong><small>{{ max(1, (int) ceil($slaMinutes / 60)) }} jam · {{ $complaint->sla_deadline->format('d M Y, H:i') }}</small></span>
                                @endif
                            </td>
                            <td><a class="vm-detail-link" href="{{ route('complaints.show', $complaint) }}">Lihat Detail <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="vm-empty-state"><i class="bi bi-check2-circle" aria-hidden="true"></i><div><strong>Tidak ada tiket yang perlu ditindaklanjuti</strong><p>Tiket aktif yang memerlukan perhatian akan muncul di sini.</p></div></div>
        @endif
    </section>

    <div class="vm-dashboard-lower-grid">
        <section class="vm-dashboard-panel vm-activity-panel" aria-labelledby="vm-activity-title">
            <div class="vm-panel-heading"><div><span class="vm-section-kicker">CATATAN SISTEM</span><h2 id="vm-activity-title">Aktivitas Terbaru</h2><p>Perubahan yang tercatat pada tiket WCMS.</p></div><a class="vm-text-link" href="{{ route('vm.activities.index') }}">Lihat semua <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
            @if($recentActivities->isNotEmpty())
                <ol class="vm-activity-list">
                    @foreach($recentActivities as $activity)
                        @php
                            $activityDetails = mb_strtolower((string) $activity->details);
                            $activityLabel = match($activity->action) {
                                'complaint_created' => 'Tiket dibuat',
                                'sent_to_verification' => 'Tiket dikirim ke verifikasi',
                                'accepted' => 'Assignment diterima 3PL',
                                'handling_progress_saved' => 'Progres penanganan diperbarui',
                                'threepl_status_changed' => 'Status 3PL diperbarui',
                                'customer_follow_up_completed' => 'Follow-up customer selesai',
                                'complaint_reopened' => 'Tiket dibuka kembali',
                                'complaint_resubmitted' => 'Data tiket diajukan ulang',
                                'vm_note_saved' => 'Catatan VM diperbarui',
                                'status_transition' => match(true) {
                                    str_contains($activityDetails, 'assignment ke ') => 'Assignment diberikan ke 3PL',
                                    str_contains($activityDetails, 'siap assignment') => 'Data tiket diverifikasi VM',
                                    str_contains($activityDetails, '-> closed') => 'Complaint ditutup VM',
                                    str_contains($activityDetails, 'perlu revisi') => 'Revisi penanganan diminta',
                                    str_contains($activityDetails, 'menunggu follow-up customer') => 'Follow-up customer diminta',
                                    default => 'Status tiket diperbarui',
                                },
                                default => 'Aktivitas tiket',
                            };
                        @endphp
                        <li>
                            @php
                                [$activityIcon, $activityTone] = match($activity->action) {
                                    'complaint_created' => ['bi-plus-lg', 'created'],
                                    'sent_to_verification', 'status_transition' => ['bi-arrow-left-right', 'status'],
                                    'accepted', 'handling_progress_saved', 'threepl_status_changed' => ['bi-truck', 'handling'],
                                    'complaint_reopened' => ['bi-arrow-counterclockwise', 'revision'],
                                    'customer_follow_up_completed' => ['bi-chat-check', 'followup'],
                                    default => ['bi-sticky', 'note'],
                                };
                            @endphp
                            <span class="vm-activity-icon vm-activity-icon--{{ $activityTone }}"><i class="bi {{ $activityIcon }}" aria-hidden="true"></i></span>
                            <div class="vm-activity-copy"><div><strong>{{ $activityLabel }}</strong>@if($activity->complaint)<a href="{{ route('complaints.show', $activity->complaint) }}">{{ $activity->complaint->ticket_no }}</a>@endif</div>
                                @if($activity->details)<p>{{ $activity->details }}</p>@endif
                                <small>{{ $activity->user?->name ?: 'Pengguna tidak tersedia' }}{{ $activity->user?->role ? ' · '.strtoupper($activity->user->role) : '' }}</small>
                            </div>
                            <time datetime="{{ $activity->created_at?->toIso8601String() }}">{{ $activity->created_at?->locale('id')->diffForHumans() ?: 'Waktu tidak tersedia' }}</time>
                        </li>
                    @endforeach
                </ol>
            @else
                <div class="vm-empty-state vm-empty-state--compact"><i class="bi bi-clock-history" aria-hidden="true"></i><div><strong>Belum ada aktivitas tercatat</strong><p>Aktivitas tiket akan muncul setelah ada perubahan.</p></div></div>
            @endif
        </section>

    </div>
</div>

@push('scripts')
<script>
(() => {
    const page = document.querySelector('.vm-dashboard-page');
    if (!page) return;
    const startLoading = (control) => {
        page.classList.add('is-loading');
        page.setAttribute('aria-busy', 'true');
        if (control instanceof HTMLButtonElement) control.disabled = true;
    };
    page.querySelector('.wcms-dashboard-filters')?.addEventListener('submit', (event) => {
        startLoading(event.submitter);
    });
    page.querySelectorAll('.vm-dashboard-period a').forEach((link) => {
        link.addEventListener('click', () => startLoading(link));
    });
})();
</script>
@endpush
