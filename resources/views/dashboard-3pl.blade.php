<div class="pl-dashboard">
    <header class="wcms-welcome">
        <x-ui.page-heading title="Dashboard" eyebrow="OVERVIEW / PORTAL MITRA 3PL" description="Pantau complaint yang ditugaskan, hasil penanganan, dan batas SLA vendor Anda.">
            <x-slot:meta><div class="wcms-welcome-meta"><span>Selamat datang, <strong>{{ auth()->user()->name }}</strong></span><time datetime="{{ now()->toDateString() }}"><i class="bi bi-calendar3" aria-hidden="true"></i>{{ now()->locale('id')->translatedFormat('l, d F Y') }}</time></div></x-slot:meta>
            <a class="btn btn-primary" href="{{ route('3pl.complaints') }}"><i class="bi bi-arrow-up-right" aria-hidden="true"></i>Buka Complaint Saya</a>
        </x-ui.page-heading>
    </header>
    <x-ui.period-filter :period-key="$periodKey" :from-date="$fromDate" :to-date="$toDate" :period-label="$periodLabel"  />

    <section class="pl-dashboard-section" aria-labelledby="pl-queue-title">
        <div class="pl-section-heading">
            <div><span class="pl-section-kicker">RINGKASAN OPERASIONAL</span><h2 id="pl-queue-title">Kondisi pekerjaan</h2><p>Jumlah dihitung langsung dari complaint yang ditugaskan kepada vendor Anda.</p></div>
            <span class="pl-updated"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Data terbaru</span>
        </div>
        <div class="wcms-stat-grid">
            <x-ui.stat-card label="Total ditugaskan" :value="$stats['total']" href="{{ route('3pl.complaints') }}" icon="ticket-perforated" tone="primary" hint="Complaint dalam periode ini" />
            <x-ui.stat-card label="New" :value="$stats['verification']" href="{{ route('3pl.complaints', ['status' => 'New']) }}" icon="inbox" tone="primary" hint="Tiket yang baru di-assign" />
            <x-ui.stat-card label="Sedang ditangani" :value="$stats['handling']" href="{{ route('3pl.monitoring') }}" icon="tools" tone="info" hint="Dalam proses di vendor" />
            <x-ui.stat-card label="Menunggu Review" :value="$stats['review']" href="{{ route('3pl.monitoring') }}" icon="hourglass-split" tone="review" hint="Balasan sudah dikirim ke VM" />
            <x-ui.stat-card label="Perlu revisi" :value="$stats['revision']" href="{{ route('3pl.monitoring') }}" icon="arrow-repeat" tone="warning" hint="Periksa catatan dari VM" />
            <x-ui.stat-card label="Final Close" :value="$stats['closed']" href="{{ route('reports.index') }}" icon="check2-circle" tone="success" hint="Selesai pada periode ini" />
            <x-ui.stat-card label="SLA perlu perhatian" :value="($stats['slaSoon'] ?? 0) + ($stats['slaOverdue'] ?? 0)" href="#pl-sla-title" icon="alarm" tone="danger" hint="{{ number_format($stats['slaSoon'] ?? 0) }} mendekati · {{ number_format($stats['slaOverdue'] ?? 0) }} terlewati" />
        </div>
    </section>

    <section class="pl-dashboard-panel" aria-labelledby="pl-activity-title">
        <div class="pl-panel-heading"><div><span class="pl-section-kicker">AKTIVITAS TERBARU</span><h2 id="pl-activity-title">Aktivitas penanganan</h2><p>Perubahan status dan penanganan tiket vendor Anda.</p></div></div>
        <div class="pl-dashboard-notifications">
            @forelse($recentActivities as $activity)
                <article class="pl-dashboard-notification"><span><i class="bi bi-clock-history" aria-hidden="true"></i></span><div><strong>{{ $activity->complaint?->ticket_no ?: 'Complaint' }} · {{ $activity->user?->name ?: 'Pengguna' }}</strong><small>{{ $activity->details ?: $activity->action }}</small><time>{{ $activity->created_at?->diffForHumans() }}</time></div></article>
            @empty
                <div class="pl-evidence-empty"><span><i class="bi bi-clock-history" aria-hidden="true"></i></span><strong>Belum ada aktivitas terbaru</strong><small>Aktivitas penanganan yang tercatat akan tampil di sini.</small></div>
            @endforelse
        </div>
    </section>

    <section class="pl-dashboard-panel pl-dashboard-analytics" aria-label="Analitik complaint periode {{ $periodLabel }}">
        <div class="pl-panel-heading"><div><span class="pl-section-kicker">ANALITIK PERIODE {{ mb_strtoupper($periodLabel) }}</span><h2>Distribusi complaint</h2><p>Status dan kategori tiket berdasarkan data yang ditugaskan kepada vendor Anda.</p></div></div>
        <div class="pl-analytics-grid">
            <div><h3>Status complaint</h3>@forelse($statusDistribution3pl as $row)<div class="pl-analytics-row"><span>{{ $row->status }}</span><strong>{{ number_format($row->total) }}</strong></div>@empty<p class="pl-analytics-empty">Belum ada tiket pada periode ini.</p>@endforelse</div>
            <div><h3>Jenis complaint</h3>@forelse($categoryDistribution as $row)<div class="pl-analytics-row"><span>{{ $row->category }}</span><strong>{{ number_format($row->total) }}</strong></div>@empty<p class="pl-analytics-empty">Belum ada kategori pada periode ini.</p>@endforelse</div>
        </div>
    </section>

    <section class="pl-dashboard-panel" aria-labelledby="pl-sla-title">
        <div class="pl-panel-heading"><div><span class="pl-section-kicker">PERHATIAN SLA</span><h2 id="pl-sla-title">Tiket mendekati atau melewati SLA</h2><p>Daftar diprioritaskan berdasarkan deadline dari tiket vendor Anda.</p></div><a href="{{ route('3pl.monitoring') }}" class="pl-link-button">Monitoring &amp; Bukti <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
        @if($slaComplaints->isNotEmpty())
            <div class="table-responsive pl-table-wrap"><table class="table align-middle pl-table"><thead><tr><th>No. Tiket</th><th>Resi Wahana</th><th>Status</th><th>Deadline SLA</th></tr></thead><tbody>
            @foreach($slaComplaints as $slaComplaint)
                <tr><td><a class="pl-ticket-link" href="{{ route('3pl.handling.show',$slaComplaint) }}">{{ $slaComplaint->ticket_no }}</a></td><td>{{ $slaComplaint->waybill_no ?: '—' }}</td><td><span class="badge-status wcms-status--{{ \App\Models\Complaint::statusTone($slaComplaint->simpleStatusForRole('3pl')) }}">{{ $slaComplaint->simpleStatusForRole('3pl') }}</span></td><td><span class="{{ $slaComplaint->sla_deadline?->isPast() ? 'pl-sla pl-sla--late' : 'pl-sla pl-sla--soon' }}">{{ $slaComplaint->sla_deadline?->isPast() ? 'Melewati' : 'Deadline' }} · {{ $slaComplaint->sla_deadline?->format('d M Y H:i') }}</span></td></tr>
            @endforeach
            </tbody></table></div>
        @else
            <div class="pl-evidence-empty"><span><i class="bi bi-check2-circle" aria-hidden="true"></i></span><strong>Tidak ada SLA yang mendekati batas</strong><small>Tiket yang perlu perhatian akan tampil di sini.</small></div>
        @endif
    </section>

    <section class="pl-dashboard-panel" aria-labelledby="pl-alert-title">
        <div class="pl-panel-heading"><div><span class="pl-section-kicker">PEMBERITAHUAN</span><h2 id="pl-alert-title">Assignment dan revisi terbaru</h2><p>Notifikasi yang diterima akun 3PL ini.</p></div><a href="{{ route('notifications.index') }}" class="pl-link-button">Semua notifikasi <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
        <div class="pl-dashboard-notifications">
            @forelse($recentNotifications as $notification)
                @php $notificationData=$notification->data ?? []; @endphp
                <a class="pl-dashboard-notification{{ $notification->read_at ? '' : ' is-unread' }}" href="{{ route('notifications.open',$notification->id) }}"><span><i class="bi {{ str_contains(strtolower($notificationData['title'] ?? ''),'revisi') ? 'bi-arrow-repeat' : 'bi-bell' }}" aria-hidden="true"></i></span><div><strong>{{ $notificationData['title'] ?? 'Pembaruan complaint' }}</strong><small>{{ $notificationData['message'] ?? '' }}</small><time>{{ $notification->created_at?->diffForHumans() }}</time></div></a>
            @empty
                <div class="pl-evidence-empty"><span><i class="bi bi-bell-slash" aria-hidden="true"></i></span><strong>Belum ada notifikasi terbaru</strong><small>Assignment dan revisi baru akan muncul di sini.</small></div>
            @endforelse
        </div>
    </section>

    <section class="pl-dashboard-panel" aria-labelledby="pl-recent-title">
        <div class="pl-panel-heading"><div><span class="pl-section-kicker">ANTREAN VENDOR</span><h2 id="pl-recent-title">Complaint terbaru</h2><p>Prioritaskan tiket yang perlu ditangani atau dikembalikan untuk revisi.</p></div><a href="{{ route('3pl.complaints') }}" class="pl-link-button">Semua complaint <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
        <div class="table-responsive pl-table-wrap"><table class="table align-middle pl-table"><thead><tr><th>No. Tiket</th><th>Resi Wahana</th><th>Jenis complaint</th><th>Status</th><th>SLA</th><th>Terakhir diperbarui</th><th></th></tr></thead><tbody>
        @forelse($complaints as $complaint)
            @php
                $plStatusClass = match($complaint->status) { 'Closed' => 'closed', 'Diajukan untuk Review VM' => 'review', 'Perlu Revisi', 'Revisi Penanganan' => 'revision', 'Dalam Penanganan' => 'active', default => 'pending' };
                $plRemaining = $complaint->sla_deadline ? (int) now()->diffInSeconds($complaint->sla_deadline, false) : null;
            @endphp
            <tr><td><a class="pl-ticket-link" href="{{ route('3pl.handling.show',$complaint) }}">{{ $complaint->ticket_no }}</a></td><td>{{ $complaint->waybill_no ?: '—' }}</td><td>{{ $complaint->category ?: 'Belum diisi' }}</td><td><span class="badge-status wcms-status--{{ \App\Models\Complaint::statusTone($complaint->simpleStatusForRole('3pl')) }}">{{ $complaint->simpleStatusForRole('3pl') }}</span></td><td>@if($plRemaining === null)<span class="pl-muted">Belum dimulai</span>@elseif($plRemaining < 0)<span class="pl-sla pl-sla--late"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> Terlewati {{ abs((int) ceil($plRemaining / 3600)) }} jam</span>@elseif($plRemaining <= 86400)<span class="pl-sla pl-sla--soon"><i class="bi bi-clock" aria-hidden="true"></i> {{ max(1,(int) ceil($plRemaining / 3600)) }} jam tersisa</span>@else<span class="pl-muted">{{ $complaint->sla_deadline->format('d M Y, H:i') }}</span>@endif</td><td>{{ $complaint->updated_at?->diffForHumans() ?: '—' }}</td><td><a class="pl-row-action" href="{{ route('3pl.handling.show',$complaint) }}" aria-label="Buka complaint {{ $complaint->ticket_no }}" title="Buka detail"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></td></tr>
        @empty<tr><td colspan="7"><div class="pl-empty"><span><i class="bi bi-inbox" aria-hidden="true"></i></span><strong>Belum ada complaint ditugaskan</strong><small>Complaint baru akan muncul di sini setelah VM memberikan assignment.</small></div></td></tr>@endforelse
        </tbody></table></div>
        @if($complaints->hasPages())<div class="pl-pagination">{{ $complaints->links() }}</div>@endif
    </section>
</div>
