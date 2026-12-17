<section class="vm-monitoring-list" aria-labelledby="vm-monitoring-list-title">
    <div class="vm-monitoring-table-heading">
        <div><span class="vm-monitoring-section-icon"><i class="bi bi-kanban" aria-hidden="true"></i></span><span><strong id="vm-monitoring-list-title">Daftar Monitoring Complaint</strong><small>{{ number_format($complaints->total()) }} tiket aktif · diurutkan dari update terbaru</small></span></div>
    </div>

    <div class="table-responsive vm-monitoring-table-wrap">
        <table class="table align-middle vm-monitoring-table vm-monitoring-table--compact">
        <colgroup>
            <col class="vm-monitoring-col-ticket"><col class="vm-monitoring-col-waybill"><col class="vm-monitoring-col-waybill-3pl"><col class="vm-monitoring-col-category"><col class="vm-monitoring-col-vendor"><col class="vm-monitoring-col-pic"><col class="vm-monitoring-col-input"><col class="vm-monitoring-col-priority"><col class="vm-monitoring-col-deadline"><col class="vm-monitoring-col-remaining"><col class="vm-monitoring-col-status"><col class="vm-monitoring-col-update"><col class="vm-monitoring-col-activity"><col class="vm-monitoring-col-created"><col class="vm-monitoring-col-action">
        </colgroup>
        <thead><tr><th>No. Tiket</th><th>No. Resi Wahana</th><th>No. Resi 3PL</th><th>Jenis Complaint</th><th>Vendor Penangan</th><th>PIC CS</th><th>Input Oleh</th><th>Prioritas</th><th>Deadline SLA</th><th>Sisa SLA</th><th>Status Terakhir</th><th>Diperbarui</th><th>Aktivitas Terakhir</th><th>Aksi</th></tr></thead>
            <tbody>
                @forelse($complaints as $complaint)
                    @php
                        $latestHandling = $complaint->handlings->where('status', 'Submitted')->sortByDesc('version')->first();
                        $latestVendorUpdate = $complaint->handlings->where('progress_status')->sortByDesc('id')->first();
                        $latestCustomerFollowup = $complaint->followUps->whereNotNull('parent_follow_up_id')->sortByDesc('sent_to_vendor_at')->first();
                        $isNewForVm = $complaint->source === '3PL' && $complaint->status === 'New';
                        $vmStatus = $complaint->threepl_status === 'Perlu Revisi' ? 'Perlu Perbaikan' : \App\Models\Complaint::workflowStatusLabel($complaint->status, 'vm');
                        $statusTone = \App\Models\Complaint::statusTone($vmStatus);
                        $remainingSeconds = $complaint->sla_deadline ? (int) now()->diffInSeconds($complaint->sla_deadline, false) : null;
                        $reviewQuery = request()->query();
                        $actionUrl = $isNewForVm && $complaint->source !== '3PL'
                            ? route('complaints.show', array_merge(['complaint'=>$complaint->id], $reviewQuery))
                            : route('vm.complaints.review', array_merge(['complaint'=>$complaint->id], $reviewQuery));
                    @endphp
                    <tr>
                        <td class="vm-monitoring-nowrap"><div class="vm-monitoring-ticket-cell"><a href="{{ $actionUrl }}" class="vm-monitoring-ticket">{{ $complaint->ticket_no }}</a><div class="vm-monitoring-ticket-indicators">@if($isNewForVm)<span class="badge rounded-pill text-bg-danger" aria-label="Tiket baru untuk ditinjau">NEW</span>@endif @if($complaint->unread_messages_count)<span class="badge rounded-pill text-bg-warning" aria-label="{{ $complaint->unread_messages_count }} pesan belum dibaca"><i class="bi bi-chat-dots" aria-hidden="true"></i> {{ $complaint->unread_messages_count }}</span>@endif @if($complaint->customer_followup_updates_count ?? 0)<span class="badge rounded-pill text-bg-info" aria-label="{{ $complaint->customer_followup_updates_count }} update follow-up dari CS"><i class="bi bi-person-lines-fill" aria-hidden="true"></i> Follow Up CS {{ $complaint->customer_followup_updates_count }}</span>@endif @if(($complaint->unread_threepl_updates_count ?? 0)>0)<span class="badge rounded-pill text-bg-danger" aria-label="{{ $complaint->unread_threepl_updates_count }} update 3PL belum dibaca"><i class="bi bi-truck" aria-hidden="true"></i> Update 3PL {{ $complaint->unread_threepl_updates_count }}</span>@endif</div></div></td>
                        <td class="vm-monitoring-nowrap">@if($complaint->waybill_no){{ $complaint->waybill_no }}@else&mdash;@endif</td>
                        <td class="vm-monitoring-nowrap">@if($complaint->third_party_waybill){{ $complaint->third_party_waybill }}@else&mdash;@endif</td>
                        <td class="vm-monitoring-category" title="{{ $complaint->source === '3PL' ? ($complaint->threeplDetails?->issue_type ?: $complaint->category) : ($complaint->category ?: 'Jenis complaint tidak tersedia') }}">{{ $complaint->source === '3PL' ? ($complaint->threeplDetails?->issue_type ?: $complaint->category ?: '—') : ($complaint->category ?: '—') }}</td>
                        <td><strong>{{ $complaint->source === '3PL' ? ($complaint->threeplDetails?->vendor?->name ?: $complaint->vendor?->name ?: 'Belum ditentukan') : ($complaint->resolvedVendor()?->name ?: 'Belum ditentukan') }}</strong></td>
                        <td><span @class(['vm-monitoring-pic','vm-monitoring-pic--unset' => !($complaint->picUser?->name ?: $complaint->pic), 'vm-monitoring-pic--assigned' => (bool) ($complaint->picUser?->name ?: $complaint)])>{{ $complaint->picUser?->name ?: ($complaint->pic ?: 'Belum ditetapkan') }}</span></td>
                        <td class="vm-monitoring-input">@if($complaint->creator?->name){{ $complaint->creator->name }}@else&mdash;@endif @if($complaint->creator?->role)<small>(Input {{ strtoupper($complaint->creator->role) }})</small>@endif</td>
                        <td class="vm-monitoring-priority">@if($complaint->priority){{ $complaint->priority }}@else&mdash;@endif</td>
                        <td class="vm-monitoring-deadline">@if($complaint->sla_deadline)<time data-sla-deadline="{{ $complaint->sla_deadline->toIso8601String() }}">{{ $complaint->sla_deadline->format('d M Y, H:i') }}</time>@else Belum ditetapkan @endif</td>
                        <td>
                            @if($remainingSeconds === null)
                                &mdash;
                            @elseif($remainingSeconds < 0)
                                <span class="text-danger fw-semibold">Overdue · {{ (int) ceil(abs($remainingSeconds) / 3600) }} jam</span>
                            @elseif($remainingSeconds <= (($monitoringWarningHours ?? 4) * 3600))
                                <span class="text-warning fw-semibold">Warning &middot; {{ max(1, (int) ceil($remainingSeconds / 3600)) }} jam</span>
                            @else
                                {{ (int) floor($remainingSeconds / 86400) }}h {{ (int) floor(($remainingSeconds % 86400) / 3600) }}j
                            @endif
                        </td>
                        <td><span @class(['vm-monitoring-status','wcms-status--'.$statusTone])>{{ $vmStatus }}</span></td>
                        <td class="vm-monitoring-updated"><time datetime="{{ $complaint->updated_at?->toIso8601String() }}">{{ $complaint->updated_at?->format('d M Y, H:i') ?: '—' }}</time><small>Update sistem terakhir</small></td>
                        <td class="vm-monitoring-latest-update">@if($latestCustomerFollowup)<div class="vm-monitoring-update-card"><strong>Follow Up CS · {{ $latestCustomerFollowup->follow_up_status }}</strong><small>{{ $latestCustomerFollowup->result ?: 'Customer belum memberikan informasi.' }}@if($latestCustomerFollowup->customer_address) · Alamat: {{ $latestCustomerFollowup->customer_address }}@endif @if($latestCustomerFollowup->customer_phone) · Telepon: {{ $latestCustomerFollowup->customer_phone }}@endif @if($latestCustomerFollowup->additional_note) · {{ $latestCustomerFollowup->additional_note }}@endif</small><span>{{ ($latestCustomerFollowup->sent_to_vendor_at ?: $latestCustomerFollowup->created_at)?->format('d M Y, H:i') }} · {{ $latestCustomerFollowup->creator?->name ?: 'CS' }}</span></div>@elseif($latestVendorUpdate)<div class="vm-monitoring-update-card"><strong>{{ $latestVendorUpdate->progress_status }}</strong><small>{{ $latestVendorUpdate->progress_note }}</small><span>{{ $latestVendorUpdate->created_at?->format('d M Y, H:i') }} · {{ $latestVendorUpdate->user?->name ?: '3PL' }}</span></div>@elseif($latestHandling)<div class="vm-monitoring-update-card"><strong>{{ $latestHandling->action_detail ?: $latestHandling->action }}</strong><small>{{ $latestHandling->investigation }}</small><span>{{ ($latestHandling->submitted_at ?: $latestHandling->created_at)?->format('d M Y, H:i') }} · {{ $latestHandling->user?->name ?: '3PL' }}</span></div>@else<span class="text-secondary">Belum ada update</span>@endif</td>
                        <td>@if($complaint->created_at){{ $complaint->created_at->format('d M Y, H:i') }}@else&mdash;@endif</td>
                        <td><a class="vm-monitoring-row-action" href="{{ $actionUrl }}">{{ $complaint->status === 'Diajukan untuk Review VM' ? 'Review' : 'Lihat' }}<i class="bi bi-chevron-right" aria-hidden="true"></i></a></td>
                    </tr>
                @empty
                    <tr><td colspan="15"><div class="vm-monitoring-empty"><span><i class="bi bi-inbox" aria-hidden="true"></i></span><strong>Tidak ada tiket aktif untuk dimonitor</strong><small>Tiket baru dari 3PL akan muncul di sini tanpa assignment ulang.</small></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="vm-monitoring-table-footer"><span>Menampilkan {{ $complaints->firstItem() ?? 0 }}&ndash;{{ $complaints->lastItem() ?? 0 }} dari {{ number_format($complaints->total()) }} tiket</span>{{ $complaints->links() }}</div>
</section>
