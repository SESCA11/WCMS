@extends('layout')

@section('content')
    @php
        $profileNameParts = array_values(array_filter(preg_split('/\s+/', trim($user->name)) ?: []));
        $profileInitials = collect(array_slice($profileNameParts, 0, 2))
            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    @endphp

    <section class="wcms-profile-page">
        <header class="wcms-profile-page-heading">
            <div>
                <x-ui.page-heading eyebrow="PENGATURAN AKUN" title="Profil Saya" description="Perbarui nama dan foto profil yang tampil di akun Anda." />
            </div>
        </header>

        <div class="wcms-profile-page-grid">
            <aside class="wcms-profile-preview-card">
                <span class="wcms-profile-preview-label">Pratinjau profil</span>
                <div class="wcms-profile-preview-avatar">
                    @if($user->avatar_path)
                        <img src="{{ asset('storage/'.$user->avatar_path) }}" alt="Foto profil {{ $user->name }}">
                    @else
                        <span aria-hidden="true">{{ $profileInitials ?: 'U' }}</span>
                    @endif
                </div>
                <strong>{{ $user->name }}</strong>
                <span class="wcms-profile-preview-email">{{ $user->email }}</span>
                <span class="wcms-profile-preview-role"><i class="bi bi-shield-check" aria-hidden="true"></i>{{ strtoupper($user->role) }}</span>
                @if($user->role === '3pl')
                    <div class="wcms-profile-preview-vendor">
                        <small>Mitra aktif</small>
                        <strong>{{ $user->vendor?->name ?: 'Vendor tidak tersedia' }}</strong>
                        @if($user->vendor?->code)<span>ID 3PL · {{ $user->vendor->code }}</span>@endif
                        <span>Status akun · {{ $user->active ? 'Aktif' : 'Nonaktif' }}</span>
                    </div>
                @endif
            </aside>

            <form class="wcms-profile-form" method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data" data-wcms-confirm="Simpan perubahan profil?" data-wcms-confirm-title="Simpan perubahan" data-wcms-confirm-submit="Ya, Simpan">
                @csrf
                @method('PATCH')
                <div class="wcms-profile-form-heading">
                    <span class="wcms-profile-form-icon"><i class="bi bi-person-gear" aria-hidden="true"></i></span>
                    <div>
                        <h2>Informasi profil</h2>
                        <p>Foto profil hanya terlihat di dalam sistem.</p>
                    </div>
                </div>

                <div class="wcms-profile-field">
                    <label for="profile-name">Nama tampilan</label>
                    <input class="form-control @error('name') is-invalid @enderror" id="profile-name" type="text" name="name" value="{{ old('name', $user->name) }}" maxlength="150" autocomplete="name" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="wcms-profile-field">
                    <label for="profile-avatar">Foto profil</label>
                    <input class="form-control @error('avatar') is-invalid @enderror" id="profile-avatar" type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                    <small>Format JPG, PNG, atau WebP. Ukuran maksimal 2 MB.</small>
                    @error('avatar')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                @if($user->avatar_path)
                    <label class="wcms-profile-remove">
                        <input type="checkbox" name="remove_avatar" value="1" @checked(old('remove_avatar'))>
                        <span>Hapus foto profil dan gunakan inisial nama</span>
                    </label>
                @endif

                <div class="wcms-profile-form-footer">
                    <a class="wcms-profile-cancel" href="{{ route('dashboard') }}">Batal</a>
                    <button class="wcms-profile-save" type="submit"><i class="bi bi-check2" aria-hidden="true"></i>Simpan perubahan</button>
                </div>
            </form>
        </div>
        @if($user->role === '3pl')
            <form class="wcms-profile-form mt-4" method="post" action="{{ route('profile.password.update') }}">
                @csrf
                <div class="wcms-profile-form-heading"><span class="wcms-profile-form-icon"><i class="bi bi-shield-lock" aria-hidden="true"></i></span><div><h2>Ubah kata sandi</h2><p>Gunakan kata sandi baru minimal 8 karakter.</p></div></div>
                <div class="wcms-profile-field"><label for="current-password">Kata sandi saat ini</label><input class="form-control @error('current_password') is-invalid @enderror" id="current-password" type="password" name="current_password" autocomplete="current-password" required>@error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="wcms-profile-field"><label for="new-password">Kata sandi baru</label><input class="form-control @error('password') is-invalid @enderror" id="new-password" type="password" name="password" minlength="8" autocomplete="new-password" required>@error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="wcms-profile-field"><label for="new-password-confirmation">Ulangi kata sandi baru</label><input class="form-control" id="new-password-confirmation" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required></div>
                <div class="wcms-profile-form-footer"><button class="wcms-profile-save" type="submit"><i class="bi bi-key" aria-hidden="true"></i>Perbarui kata sandi</button></div>
            </form>
        @endif
    </section>
@endsection
