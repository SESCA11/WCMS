@php
    $chartColors = ['#2458C6', '#F1C928', '#36A3A2', '#7C63C8', '#EF8A43', '#D85B78'];
    $maxTrend = max(array_column($trend, 'total') ?: [0]);
    $trendAxisMaximum = max(4, (int) (ceil($maxTrend / 4) * 4));
    $trendCoordinates = [];
    foreach ($trend as $index => $point) {
        $x = count($trend) > 1 ? 48 + $index * (700 / (count($trend) - 1)) : 398;
        $y = 184 - ($point['total'] / $trendAxisMaximum) * 150;
        $trendCoordinates[] = round($x, 2).','.round($y, 2);
    }
    $trendPath = count($trendCoordinates) > 1 ? 'M '.implode(' L ', $trendCoordinates) : '';
    $trendArea = $trendPath ? $trendPath.' L 748,184 L 48,184 Z' : '';
    $statusTotal = $statusDistribution->sum('total');
    $statusLabels = ['Menunggu Verifikasi'=>'Menunggu Verifikasi','Perlu Revisi Data'=>'Perlu Revisi','Siap Assignment'=>'Terverifikasi','Dalam Penanganan'=>'Dalam Penanganan','Diajukan untuk Review VM'=>'Menunggu Verifikasi Hasil','Perlu Revisi'=>'Dalam Penanganan','Revisi Penanganan'=>'Dalam Penanganan','Menunggu Follow-up Customer'=>'Perlu Tindak Lanjut Pelanggan','Siap Ditutup'=>'Selesai','Closed'=>'Selesai','Rejected'=>'Ditolak'];
    $donutOffset = 0;
    $donutCircumference = 314.16;
    $barMaximum = max(1, (int) $topCategories->max('total'));
@endphp

<div class="cs-dashboard vm-dashboard">
    <header class="wcms-welcome">
        <x-ui.page-heading title="Dashboard" eyebrow="OVERVIEW / CUSTOMER SERVICE" description="Pantau tiket complaint, status verifikasi, dan tindak lanjut customer dari satu tempat.">
            <x-slot:meta><div class="wcms-welcome-meta"><span>Selamat datang, <strong>{{ auth()->user()->name }}</strong></span><time datetime="{{ now()->toDateString() }}"><i class="bi bi-calendar3" aria-hidden="true"></i>{{ now()->locale('id')->translatedFormat('l, d F Y') }}</time></div></x-slot:meta>
            <a class="btn btn-outline-primary" href="{{ route('complaints.followup.index') }}"><i class="bi bi-telephone-forward" aria-hidden="true"></i>Follow-up customer <span>{{ number_format($stats['followup']) }}</span></a><a class="btn btn-primary" href="{{ route('complaints.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Buat tiket</a>
        </x-ui.page-heading>
    </header>
    <x-ui.period-filter :period-key="$periodKey" :from-date="$fromDate" :to-date="$toDate" :period-label="$periodLabel"  />    <div class="wcms-stat-grid">
        <x-ui.stat-card label="Total Tiket" :value="$stats['total']" href="{{ route('complaints.monitoring') }}" icon="ticket-perforated" tone="primary" hint="{{ $periodLabel }}" />
        <x-ui.stat-card label="Menunggu Verifikasi" :value="$stats['verification']" href="{{ route('complaints.monitoring', ['status' => 'Menunggu Verifikasi']) }}" icon="hourglass-split" tone="warning" hint="Perlu dipantau" />
        <x-ui.stat-card label="Dalam Penanganan" :value="$stats['inProgress']" href="{{ route('complaints.monitoring', ['status' => 'Dalam Penanganan']) }}" icon="arrow-repeat" tone="primary" hint="Sedang diproses" />
        <x-ui.stat-card label="Menunggu Review" :value="$stats['review']" href="{{ route('complaints.monitoring', ['status' => 'Diajukan untuk Review VM']) }}" icon="eye" tone="review" hint="Menunggu pemeriksaan" />
        <x-ui.stat-card label="Follow-up Customer" :value="$stats['followup']" href="{{ route('complaints.followup.index') }}" icon="telephone-forward" tone="info" hint="Belum selesai" />
        <x-ui.stat-card label="Ditutup" :value="$stats['closed']" href="{{ route('complaints.monitoring', ['status' => 'Closed']) }}" icon="check2-circle" tone="success" hint="Ticket selesai" />
        <x-ui.stat-card label="Perlu Revisi" :value="$stats['revision']" href="{{ route('complaints.monitoring', ['status' => 'Perlu Revisi']) }}" icon="arrow-counterclockwise" tone="warning" hint="Tindakan CS diperlukan" />
        <x-ui.stat-card label="Ditolak" :value="$stats['rejected']" href="{{ route('complaints.monitoring', ['status' => 'Rejected']) }}" icon="x-circle" tone="danger" hint="Periksa alasan penolakan" />
    </div>

    <div class="cs-analytics-grid">
        <section class="cs-panel cs-trend-panel">
            <div class="cs-panel-heading">
                <div>
                    <h2>Tren Complaint</h2>
                    <p>Jumlah tiket dibuat per tanggal · {{ $periodLabel }}</p>
                </div>
                <span class="cs-chart-legend"><i></i> Tiket</span>
            </div>
            @if($stats['total'] > 0)
                <div class="cs-chart-scroll">
                    <svg class="cs-line-chart" viewBox="0 0 760 230" role="img" aria-label="Grafik tren complaint selama {{ $period }} hari">
                        <defs>
                            <linearGradient id="csTrendFill" x1="0" x2="0" y1="0" y2="1">
                                <stop offset="0%" stop-color="#2458C6" stop-opacity=".18"/>
                                <stop offset="100%" stop-color="#2458C6" stop-opacity="0"/>
                            </linearGradient>
                        </defs>
                        @foreach([34, 84, 134, 184] as $tickIndex => $gridY)
                            <line x1="48" y1="{{ $gridY }}" x2="748" y2="{{ $gridY }}" class="cs-chart-gridline"/>
                            <text x="38" y="{{ $gridY + 3 }}" text-anchor="end" class="cs-chart-y-label">{{ (int) round($trendAxisMaximum * (3 - $tickIndex) / 3) }}</text>
                        @endforeach
                        <path d="{{ $trendArea }}" fill="url(#csTrendFill)"/>
                        <path d="{{ $trendPath }}" class="cs-trend-line"/>
                        @foreach($trend as $index => $point)
                            @php
                                $cx = count($trend) > 1 ? 48 + $index * (700 / (count($trend) - 1)) : 398;
                                $cy = 184 - ($point['total'] / $trendAxisMaximum) * 150;
                            @endphp
                            <circle cx="{{ $cx }}" cy="{{ $cy }}" r="4" class="cs-trend-point">
                                <title>{{ $point['label'] }}: {{ $point['total'] }} tiket</title>
                            </circle>
                        @endforeach
                        @foreach($trend as $index => $point)
                            @if($period === 7 || in_array($index, [0, 7, 14, 21, 29], true))
                                @php $labelX = count($trend) > 1 ? 48 + $index * (700 / (count($trend) - 1)) : 398; @endphp
                                <text x="{{ $labelX }}" y="222" text-anchor="middle" class="cs-chart-axis-label">{{ $point['label'] }}</text>
                            @endif
                        @endforeach
                    </svg>
                </div>
            @else
                <div class="cs-chart-empty"><i class="bi bi-graph-up" aria-hidden="true"></i><span>Belum ada tiket pada periode ini.</span></div>
            @endif
        </section>

        <section class="cs-panel cs-status-panel">
            <div class="cs-panel-heading">
                <div>
                    <h2>Status Tiket</h2>
                    <p>Distribusi status aktual · {{ $periodLabel }}</p>
                </div>
            </div>
            @if($statusTotal > 0)
                <div class="cs-donut-layout">
                    <svg class="cs-donut-chart" viewBox="0 0 120 120" role="img" aria-label="Distribusi {{ $statusTotal }} tiket berdasarkan status">
                        <circle cx="60" cy="60" r="50" class="cs-donut-track"/>
                        @foreach($statusDistribution as $index => $status)
                            @php $segment=($status->total / $statusTotal) * $donutCircumference; @endphp
                            <circle cx="60" cy="60" r="50" class="cs-donut-segment"
                                stroke="{{ $chartColors[$index % count($chartColors)] }}"
                                stroke-dasharray="{{ $segment }} {{ $donutCircumference - $segment }}"
                                stroke-dashoffset="{{ -$donutOffset }}">
                                <title>{{ $statusLabels[$status->status] ?? $status->status }}: {{ $status->total }} tiket</title>
                            </circle>
                            @php $donutOffset += $segment; @endphp
                        @endforeach
                        <text x="60" y="57" text-anchor="middle" class="cs-donut-total">{{ number_format($statusTotal) }}</text>
                        <text x="60" y="72" text-anchor="middle" class="cs-donut-caption">tiket</text>
                    </svg>
                    <ul class="cs-status-legend">
                        @foreach($statusDistribution as $index => $status)
                            <li title="{{ $statusLabels[$status->status] ?? $status->status }}: {{ $status->total }}">
                                <i style="--legend-color: {{ $chartColors[$index % count($chartColors)] }}"></i>
                                <span>{{ $statusLabels[$status->status] ?? $status->status }}</span>
                                <strong>{{ $status->total }}</strong>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @else
                <div class="cs-chart-empty"><i class="bi bi-pie-chart" aria-hidden="true"></i><span>Belum ada data status.</span></div>
            @endif
        </section>

        <section class="cs-panel cs-category-panel">
            <div class="cs-panel-heading">
                <div>
                    <h2>Jenis Complaint Terbanyak</h2>
                    <p>Lima kategori dengan tiket terbanyak · {{ $periodLabel }}</p>
                </div>
            </div>
            @if($topCategories->isNotEmpty())
                <div class="cs-category-list">
                    @foreach($topCategories as $category)
                        <div class="cs-category-row" title="{{ $category->category }}: {{ $category->total }} tiket">
                            <div class="cs-category-label"><span>{{ $category->category }}</span><strong>{{ $category->total }}</strong></div>
                            <div class="cs-bar-track"><span style="width: {{ max(4, ($category->total / $barMaximum) * 100) }}%"></span></div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="cs-chart-empty"><i class="bi bi-bar-chart" aria-hidden="true"></i><span>Belum ada kategori tiket.</span></div>
            @endif
        </section>
    </div>

    <section class="cs-panel cs-followup-panel">
        <div class="cs-panel-heading cs-followup-heading">
            <div>
                <h2>Perlu Ditindaklanjuti</h2>
                <p>Follow-up customer yang masih menunggu penyelesaian.</p>
            </div>
            <a class="cs-view-all" href="{{ route('complaints.followup.index') }}">Lihat Semua <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </div>
        <div class="table-responsive">
            <table class="table align-middle cs-followup-table">
                <thead><tr><th>No. Resi Wahana</th><th>No. Resi 3PL</th><th>Jenis Complaint</th><th>SLA</th><th>Update Terakhir</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse($followUpComplaints as $complaint)
                        <tr>
                            <td class="cs-waybill">{{ $complaint->waybill_no ?: 'Belum tersedia' }}</td>
                            <td>{{ $complaint->third_party_waybill ?: 'Belum tersedia' }}</td>
                            <td>{{ $complaint->category }}</td>
                            <td>@if($complaint->sla_deadline)<time data-sla-deadline="{{ $complaint->sla_deadline->toIso8601String() }}">{{ $complaint->sla_deadline->format('d M Y, H:i') }}</time>@else - @endif</td><td>{{ $complaint->updated_at?->format('d M Y, H:i') ?? '-' }}</td>
                            <td><span class="badge-status wcms-status--{{ \App\Models\Complaint::statusTone($complaint->simpleStatusForRole('cs')) }}">{{ $complaint->simpleStatusForRole('cs') }}</span></td>
                            <td><a class="cs-detail-link" href="{{ route('complaints.show', $complaint) }}">Buka tiket <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="cs-table-empty"><i class="bi bi-check2-circle" aria-hidden="true"></i><span>Tidak ada follow-up yang menunggu saat ini.</span></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
