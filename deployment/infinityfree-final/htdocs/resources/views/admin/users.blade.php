@extends('layout')

@section('content')
    <div class="user-admin">
        <header class="user-admin-hero">
            <div>
                <x-ui.page-heading eyebrow="ADMINISTRASI AKUN" title="Manajemen User" description="Kelola akun CS, VM, dan 3PL serta akses pengguna WCMS." />
            </div>
            <span class="user-admin-hero-icon" aria-hidden="true"><i class="bi bi-person-gear"></i></span>
        </header>

        @if($errors->any())
            <div class="alert alert-danger user-admin-alert"><i class="bi bi-exclamation-circle-fill me-2" aria-hidden="true"></i>{{ $errors->first() }}</div>
        @endif

        <section class="user-admin-stats" aria-label="Ringkasan akun pengguna">
            <article><span class="user-stat-icon user-stat-icon--blue"><i class="bi bi-people" aria-hidden="true"></i></span><div><small>Total pengguna</small><strong>{{ number_format($users->total()) }}</strong></div></article>
            <article><span class="user-stat-icon user-stat-icon--green"><i class="bi bi-person-check" aria-hidden="true"></i></span><div><small>Ditampilkan</small><strong>{{ number_format($users->count()) }}</strong></div></article>
            <article><span class="user-stat-icon user-stat-icon--purple"><i class="bi bi-truck" aria-hidden="true"></i></span><div><small>Vendor aktif</small><strong>{{ number_format($vendors->count()) }}</strong></div></article>
        </section>

        <div class="user-admin-grid">
            <section class="user-admin-card user-create-card">
                <div class="user-card-heading"><span class="user-heading-icon"><i class="bi bi-person-plus" aria-hidden="true"></i></span><div><h2>Tambah pengguna</h2><p>Buat akses baru untuk anggota tim atau mitra.</p></div></div>
                <form method="post" action="{{ route('users.store') }}" class="user-create-form" data-wcms-confirm="Simpan akun pengguna baru?" data-wcms-confirm-title="Konfirmasi penyimpanan" data-wcms-confirm-submit="Ya, Simpan">
                    @csrf
                    <label for="new-user-name">Nama lengkap</label><input id="new-user-name" class="form-control" name="name" value="{{ old('name') }}" placeholder="Contoh: Nama Pengguna" maxlength="150" required>
                    <label for="new-user-email">Alamat email</label><input id="new-user-email" class="form-control" type="email" name="email" value="{{ old('email') }}" placeholder="nama@perusahaan.co.id" required>
                    <label for="new-user-password">Password</label><input id="new-user-password" class="form-control" type="password" name="password" placeholder="Minimal 8 karakter" minlength="8" required>
                    <label for="new-user-role">Role pengguna</label>
                    <select id="new-user-role" class="form-select" name="role" required><option value="cs" @selected(old('role', 'cs') === 'cs')>Customer Service (CS)</option><option value="vm" @selected(old('role') === 'vm')>Verifikasi &amp; Assignment (VM)</option><option value="3pl" @selected(old('role') === '3pl')>Mitra 3PL / Vendor</option></select>
                    <label for="new-user-vendor">Vendor <span>opsional, wajib untuk role 3PL</span></label>
                    <select id="new-user-vendor" class="form-select" name="vendor_id"><option value="">Pilih vendor</option>@foreach($vendors as $vendor)<option value="{{ $vendor->id }}" @selected((string) old('vendor_id') === (string) $vendor->id)>{{ $vendor->name }}</option>@endforeach</select>
                    <small class="user-form-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Akun 3PL harus terhubung ke vendor aktif.</small>
                    <button class="btn btn-wahana"><i class="bi bi-plus-circle me-2" aria-hidden="true"></i>Buat akun</button>
                </form>
            </section>

            <section class="user-admin-card user-list-card">
                <div class="user-list-heading"><div class="user-card-heading"><span class="user-heading-icon user-heading-icon--list"><i class="bi bi-card-list" aria-hidden="true"></i></span><div><h2>Daftar pengguna</h2><p>Kelola profil, hak akses, dan status akun.</p></div></div><span class="user-count-pill">{{ $users->total() }} akun</span></div>
                @if($users->isEmpty())
                    <div class="user-empty"><span><i class="bi bi-inbox" aria-hidden="true"></i></span><strong>Belum ada pengguna</strong><small>Akun yang dibuat akan muncul di bagian ini.</small></div>
                @else
                    <div class="user-table-wrap"><table class="user-table">
                        <thead><tr><th>Pengguna</th><th>Akses &amp; vendor</th><th>Status akun</th><th class="user-actions-heading">Kelola</th></tr></thead>
                        <tbody>
                            @foreach($users as $user)
                                <tr>
                                    <td><div class="user-identity"><span class="user-avatar">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span><div><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></div></div></td>
                                    <td><div class="user-access"><span class="user-role-badge user-role-badge--{{ $user->role }}"><i class="bi {{ $user->role === '3pl' ? 'bi-truck' : ($user->role === 'vm' ? 'bi-shield-check' : 'bi-headset') }}" aria-hidden="true"></i>{{ strtoupper($user->role) }}</span><small>{{ $user->vendor?->name ?: 'Tanpa vendor' }}</small></div></td>
                                    <td><span class="user-status {{ $user->active ? 'is-active' : 'is-inactive' }}"><i class="bi bi-circle-fill" aria-hidden="true"></i>{{ $user->active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                    <td class="user-row-actions">
                                        <button class="user-icon-action user-icon-action--edit" type="button" title="Edit {{ $user->name }}" aria-label="Edit {{ $user->name }}" data-bs-toggle="modal" data-bs-target="#userEditModal" data-update-url="{{ route('users.update', $user) }}" data-name="{{ $user->name }}" data-email="{{ $user->email }}" data-role="{{ $user->role }}" data-vendor="{{ $user->vendor_id }}" data-vendor-name="{{ $user->vendor?->name }}"><i class="bi bi-pencil-square" aria-hidden="true"></i></button>
                                        <form method="post" action="{{ route('users.toggle', $user) }}" data-wcms-confirm="Ubah status akun pengguna ini?" data-wcms-confirm-title="Ubah status akun" data-wcms-confirm-submit="Ya, Ubah">@csrf @method('PATCH')<button class="user-icon-action {{ $user->active ? 'user-icon-action--pause' : 'user-icon-action--activate' }}" title="{{ $user->active ? 'Nonaktifkan akun' : 'Aktifkan akun' }}" aria-label="{{ $user->active ? 'Nonaktifkan akun' : 'Aktifkan akun' }}"><i class="bi {{ $user->active ? 'bi-person-dash' : 'bi-person-check' }}" aria-hidden="true"></i></button></form>
                                        @if($user->id !== auth()->id())<form method="post" action="{{ route('users.destroy', $user) }}" data-wcms-confirm="Akun pengguna ini akan dihapus. Lanjutkan?" data-wcms-confirm-title="Hapus akun" data-wcms-confirm-submit="Ya, Hapus">@csrf @method('DELETE')<button class="user-icon-action user-icon-action--delete" title="Hapus akun" aria-label="Hapus akun"><i class="bi bi-trash3" aria-hidden="true"></i></button></form>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                    <div class="user-pagination">{{ $users->links() }}</div>
                @endif
            </section>
        </div>

        <div class="modal fade user-edit-modal" id="userEditModal" tabindex="-1" aria-labelledby="userEditModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-md"><div class="modal-content">
                <div class="modal-header"><div><span class="user-admin-kicker"><i class="bi bi-person-gear" aria-hidden="true"></i> PENGATURAN AKUN</span><h2 class="modal-title" id="userEditModalLabel">Edit pengguna</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
                <form id="userEditForm" method="post" data-wcms-confirm="Simpan perubahan akun pengguna ini?" data-wcms-confirm-title="Simpan perubahan" data-wcms-confirm-submit="Ya, Simpan">
                    @csrf @method('PATCH')
                    <div class="modal-body user-edit-form">
                        <label for="edit-user-name">Nama lengkap</label><input id="edit-user-name" class="form-control" name="name" maxlength="150" required>
                        <label for="edit-user-email">Alamat email</label><input id="edit-user-email" class="form-control" type="email" name="email" required>
                        <label for="edit-user-role">Role pengguna</label><select id="edit-user-role" class="form-select" name="role" required><option value="cs">CS</option><option value="vm">VM</option><option value="3pl">3PL</option></select>
                        <label for="edit-user-vendor">Vendor</label><select id="edit-user-vendor" class="form-select" name="vendor_id"><option value="">Tanpa vendor</option>@foreach($vendors as $vendor)<option value="{{ $vendor->id }}">{{ $vendor->name }}</option>@endforeach</select>
                        <label for="edit-user-password">Password baru <span>kosongkan jika tidak diubah</span></label><input id="edit-user-password" class="form-control" type="password" name="password" minlength="8" autocomplete="new-password">
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Simpan perubahan</button></div>
                </form>
            </div></div>
        </div>
    </div>
    <script>
        document.getElementById('userEditModal')?.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const form = document.getElementById('userEditForm');
            form.action = button.dataset.updateUrl;
            form.querySelector('[name="name"]').value = button.dataset.name || '';
            form.querySelector('[name="email"]').value = button.dataset.email || '';
            form.querySelector('[name="role"]').value = button.dataset.role || 'cs';
            const vendorSelect = form.querySelector('[name="vendor_id"]');
            const vendorId = button.dataset.vendor || '';
            if (vendorId && !Array.from(vendorSelect.options).some((option) => option.value === vendorId)) {
                vendorSelect.add(new Option((button.dataset.vendorName || 'Vendor') + ' (nonaktif)', vendorId));
            }
            vendorSelect.value = vendorId;
            form.querySelector('[name="password"]').value = '';
        });
    </script>
@endsection
