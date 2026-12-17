@extends('layout')

@section('content')
    <section class="wcms-notifications">
        <div class="wcms-notifications-heading">
            <div>
                <x-ui.page-heading eyebrow="PEMBARUAN AKUN" title="Notifikasi" description="Informasi terbaru terkait tiket dan tindak lanjut yang perlu Anda ketahui." />
            </div>
            @if(auth()->user()->notifications()->exists())
                <div class="wcms-notification-page-actions">
                @if(auth()->user()->unreadNotifications()->exists())
                <form method="post" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button class="wcms-mark-all-read" type="submit"><i class="bi bi-check2-all" aria-hidden="true"></i> Tandai semua dibaca</button>
                </form>
                @endif
                <form method="post" action="{{ route('notifications.destroy-all') }}" data-wcms-confirm="Semua notifikasi pada akun Anda akan dihapus dan tidak dapat dikembalikan." data-wcms-confirm-title="Hapus semua notifikasi" data-wcms-confirm-submit="Ya, Hapus Semua">
                    @csrf @method('DELETE')
                    <button class="wcms-delete-all" type="submit"><i class="bi bi-trash3" aria-hidden="true"></i> Hapus semua</button>
                </form>
                </div>
            @endif
        </div>

        <div class="wcms-notification-list">
            @forelse($notifications as $notification)
                @php $notificationIcon = match($notification->data['event'] ?? '') { 'customer_followup_requested', 'customer_followup_assigned_to_cs' => 'bi-person-lines-fill', 'threepl_handling_update', 'vm_push_3pl' => 'bi-truck', 'complaint_report_submitted' => 'bi-chat-left-text-fill', default => ($notification->read_at ? 'bi-bell' : 'bi-bell-fill') }; @endphp
                <article class="wcms-notification-item{{ $notification->read_at ? '' : ' is-unread' }}" data-notification-id="{{ $notification->id }}">
                    <a class="wcms-notification-item-link" href="{{ route('notifications.open', $notification->id) }}">
                    <span class="wcms-notification-item-icon" aria-hidden="true">
                        <i class="bi {{ $notificationIcon }}"></i>
                    </span>
                    <span class="wcms-notification-item-content">
                        <span class="wcms-notification-item-title">{{ $notification->data['title'] ?? 'Pembaruan tiket' }}</span>
                        <span class="wcms-notification-item-message">{{ $notification->data['message'] ?? 'Terdapat pembaruan pada sistem WCMS.' }}</span>
                        <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->translatedFormat('d M Y, H:i') }}</time>
                    </span>
                    @if(!$notification->read_at)<span class="wcms-notification-unread-dot" aria-label="Belum dibaca"></span>@endif
                    </a>
                    <form method="post" action="{{ route('notifications.destroy', $notification->id) }}" class="wcms-notification-item-delete" data-notification-delete>
                        @csrf @method('DELETE')
                        <button type="submit" title="Hapus notifikasi" aria-label="Hapus notifikasi"><i class="bi bi-trash3" aria-hidden="true"></i></button>
                    </form>
                </article>
            @empty
                <div class="wcms-notification-empty">
                    <span><i class="bi bi-bell-slash" aria-hidden="true"></i></span>
                    <h2>Tidak ada notifikasi</h2>
                    <p>Pembaruan tiket yang relevan dengan akun Anda akan muncul di sini.</p>
                </div>
            @endforelse
        </div>

        @if($notifications->hasPages())
            <div class="wcms-notification-pagination">{{ $notifications->links() }}</div>
        @endif
    </section>
@endsection
