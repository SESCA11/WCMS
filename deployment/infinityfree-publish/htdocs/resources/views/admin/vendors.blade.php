@extends('layout')

@section('content')
    <div class="vendor-admin">
        <header class="vendor-admin-hero">
            <div>
                <x-ui.page-heading eyebrow="PENGELOLAAN VENDOR" title="Master Data 3PL" description="Kelola mitra pengiriman, identitas vendor, dan status operasionalnya." />
            </div>
            <div class="vendor-admin-hero-actions">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#vendorCreateModal"><i class="bi bi-plus-lg me-2" aria-hidden="true"></i>Tambah 3PL</button>
                <span class="vendor-admin-hero-icon" aria-hidden="true"><i class="bi bi-truck"></i></span>
            </div>
        </header>

        @if($errors->any())
            <div class="alert alert-danger vendor-admin-alert"><i class="bi bi-exclamation-circle-fill me-2" aria-hidden="true"></i>{{ $errors->first() }}</div>
        @endif

        <section class="vendor-admin-stats" aria-label="Ringkasan master vendor">
            <article><span class="vendor-stat-icon vendor-stat-icon--blue"><i class="bi bi-truck" aria-hidden="true"></i></span><div><small>Total vendor</small><strong>{{ number_format($totalVendors) }}</strong></div></article>
            <article><span class="vendor-stat-icon vendor-stat-icon--green"><i class="bi bi-check2-circle" aria-hidden="true"></i></span><div><small>Vendor aktif</small><strong>{{ number_format($activeVendors) }}</strong></div></article>
            <article><span class="vendor-stat-icon vendor-stat-icon--purple"><i class="bi bi-people" aria-hidden="true"></i></span><div><small>Akun 3PL terhubung</small><strong>{{ number_format($linkedAccounts) }}</strong></div></article>
        </section>

        <div class="vendor-admin-grid">
            <section class="vendor-admin-card vendor-list-card">
                <div class="vendor-list-heading">
                    <div class="vendor-card-heading"><span class="vendor-heading-icon vendor-heading-icon--list"><i class="bi bi-buildings" aria-hidden="true"></i></span><div><h2>Daftar vendor</h2><p>Perubahan nama dan kode disimpan per vendor.</p></div></div>
                    <span class="vendor-count-pill">{{ number_format($vendors->total()) }} hasil</span>
                </div>

                <form method="get" action="{{ route('vendors.index') }}" class="vendor-table-toolbar">
                    <label class="vendor-search-control"><span class="visually-hidden">Cari nama atau kode vendor</span><i class="bi bi-search" aria-hidden="true"></i><input class="form-control" type="search" name="search" value="{{ request('search') }}" placeholder="Cari nama atau kode vendor" aria-label="Cari nama atau kode vendor"></label>
                    <label class="vendor-page-size"><span>Tampilkan</span><select class="form-select" name="per_page" aria-label="Jumlah vendor per halaman"><option value="10" @selected((string)request('per_page', '10')==='10')>10</option><option value="25" @selected((string)request('per_page')==='25')>25</option><option value="50" @selected((string)request('per_page')==='50')>50</option><option value="100" @selected((string)request('per_page')==='100')>100</option></select><span>per halaman</span></label>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Terapkan</button>
                    @if(request()->filled('search') || request()->filled('per_page'))<a class="btn btn-light" href="{{ route('vendors.index') }}">Reset</a>@endif
                </form>

                @if($vendors->isEmpty())
                    <div class="vendor-empty"><span><i class="bi bi-inbox" aria-hidden="true"></i></span><strong>{{ request()->filled('search') ? 'Vendor tidak ditemukan' : 'Belum ada vendor' }}</strong><small>{{ request()->filled('search') ? 'Coba nama atau kode vendor yang berbeda.' : 'Tambahkan vendor pertama menggunakan tombol Tambah 3PL.' }}</small></div>
                @else
                    <div class="vendor-table-wrap">
                        <table class="table table-hover align-middle vendor-table mb-0">
                            <thead><tr><th>Vendor</th><th>Kode</th><th>Akun</th><th>Status</th><th class="vendor-actions-heading">Aksi</th></tr></thead>
                            <tbody>
                                @foreach($vendors as $vendor)
                                    <tr>
                                        <td>
                                            <div class="vendor-identity">
                                                <span class="vendor-logo">@if($vendor->logoUrl())<img src="{{ $vendor->logoUrl() }}" alt="Logo {{ $vendor->name }}" onerror="this.hidden=true;this.nextElementSibling.hidden=false"><span class="vendor-logo-placeholder" hidden>{{ $vendor->name }}</span>@else<span class="vendor-logo-placeholder">{{ $vendor->name }}</span>@endif</span>
                                                <div><strong>{{ $vendor->name }}</strong><small>Kode vendor {{ $vendor->code }}</small></div>
                                            </div>
                                        </td>
                                        <td><span class="vendor-code">{{ $vendor->code }}</span></td>
                                        <td><span class="vendor-account-count"><i class="bi bi-person-badge" aria-hidden="true"></i>{{ $vendor->users->where('role', '3pl')->count() }} akun</span></td>
                                        <td><span class="vendor-status {{ $vendor->active ? 'is-active' : 'is-inactive' }}"><i class="bi bi-circle-fill" aria-hidden="true"></i>{{ $vendor->active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                        <td class="vendor-row-actions">
                                            <div class="vendor-row-action-list">
                                                <button type="button" class="vendor-action-btn" title="Edit {{ $vendor->name }}" data-bs-toggle="modal" data-bs-target="#vendorEditModal" data-vendor-edit data-vendor-id="{{ $vendor->id }}" data-update-url="{{ route('vendors.update', $vendor) }}" data-vendor-name="{{ $vendor->name }}" data-vendor-code="{{ $vendor->code }}" data-vendor-logo="{{ $vendor->logoUrl() }}"><i class="bi bi-pencil-square" aria-hidden="true"></i><span>Edit</span></button>
                                                <form method="post" action="{{ route('vendors.toggle', $vendor) }}" data-wcms-confirm="Ubah status aktif vendor {{ $vendor->name }}?" data-wcms-confirm-title="Ubah status vendor" data-wcms-confirm-submit="Ya, Ubah">
                                                    @csrf @method('PATCH')
                                                    <button class="vendor-action-btn {{ $vendor->active ? 'vendor-action-btn--warning' : 'vendor-action-btn--success' }}" title="{{ $vendor->active ? 'Nonaktifkan vendor' : 'Aktifkan vendor' }}"><i class="bi {{ $vendor->active ? 'bi-pause-circle' : 'bi-play-circle' }}" aria-hidden="true"></i><span>{{ $vendor->active ? 'Nonaktifkan' : 'Aktifkan' }}</span></button>
                                                </form>
                                                @if(!$vendor->users->isNotEmpty() && !$vendor->complaints()->exists())
                                                    <form method="post" action="{{ route('vendors.destroy', $vendor) }}" data-wcms-confirm="Hapus vendor {{ $vendor->name }}?" data-wcms-confirm-title="Hapus vendor" data-wcms-confirm-submit="Ya, Hapus">
                                                        @csrf @method('DELETE')
                                                        <button class="vendor-action-btn vendor-action-btn--danger" title="Hapus vendor"><i class="bi bi-trash3" aria-hidden="true"></i><span>Hapus</span></button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if($vendors->total() > 0)
                    <footer class="vendor-table-footer"><span>Menampilkan {{ $vendors->firstItem() }}–{{ $vendors->lastItem() }} dari {{ number_format($vendors->total()) }} vendor</span>{{ $vendors->links() }}</footer>
                @endif
            </section>
        </div>

        <div class="modal fade vendor-edit-modal" id="vendorCreateModal" tabindex="-1" aria-labelledby="vendorCreateModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-md">
                <form method="post" action="{{ route('vendors.store') }}" enctype="multipart/form-data" class="modal-content" data-wcms-confirm="Simpan vendor baru?" data-wcms-confirm-title="Konfirmasi penyimpanan" data-wcms-confirm-submit="Ya, Simpan">
                    @csrf
                    <div class="modal-header"><div><span class="vendor-admin-kicker mb-1">MASTER DATA 3PL</span><h2 class="modal-title" id="vendorCreateModalTitle">Tambah vendor</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
                    <div class="modal-body">
                        <div class="row g-3"><div class="col-md-8"><label class="form-label" for="vendor-name">Nama vendor</label><input id="vendor-name" class="form-control" name="name" value="{{ old('name') }}" placeholder="Contoh: J&T Express" maxlength="150" required></div><div class="col-md-4"><label class="form-label" for="vendor-code">Kode vendor</label><input id="vendor-code" class="form-control" name="code" value="{{ old('code') }}" placeholder="Contoh: JNT" maxlength="50" required></div></div>
                        <div class="mb-3"><label class="form-label" for="vendor-logo">Logo <span class="text-secondary fw-normal">(opsional)</span></label><input id="vendor-logo" class="form-control vendor-file-input" type="file" name="logo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG, atau WebP maksimal 2 MB.</div></div>
                        <p class="vendor-form-note mb-0"><i class="bi bi-info-circle" aria-hidden="true"></i> Akun petugas 3PL dibuat melalui menu Kelola Pengguna.</p>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Simpan vendor</button></div>
                </form>
            </div>
        </div>

        <div class="modal fade vendor-edit-modal" id="vendorEditModal" tabindex="-1" aria-labelledby="vendorEditModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-md">
                <form id="vendorEditForm" method="post" action="#" enctype="multipart/form-data" class="modal-content" data-wcms-confirm="Simpan perubahan vendor ini?" data-wcms-confirm-title="Simpan perubahan" data-wcms-confirm-submit="Ya, Simpan">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="vendor_id" id="vendorEditId">
                    <div class="modal-header">
                        <div><span class="vendor-admin-kicker mb-1">MASTER DATA 3PL</span><h2 class="modal-title" id="vendorEditModalTitle">Edit vendor</h2></div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div class="vendor-edit-preview-wrap mb-3">
                            <img id="vendorEditLogoPreview" class="vendor-edit-preview" src="" alt="Preview logo vendor" hidden>
                            <div id="vendorEditLogoPlaceholder" class="vendor-edit-preview-placeholder"><i class="bi bi-image" aria-hidden="true"></i><span>Belum ada logo vendor</span></div>
                        </div>
                        <div class="row g-3"><div class="col-md-8"><label class="form-label" for="vendorEditName">Nama vendor</label><input class="form-control" id="vendorEditName" name="name" maxlength="150" required></div><div class="col-md-4"><label class="form-label" for="vendorEditCode">Kode vendor</label><input class="form-control" id="vendorEditCode" name="code" maxlength="50" required></div></div>
                        <div class="mb-3"><label class="form-label" for="vendorEditLogo">Ganti logo <span class="text-secondary fw-normal">(opsional)</span></label><input class="form-control" id="vendorEditLogo" type="file" name="logo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG, atau WebP maksimal 2 MB. Kosongkan jika logo tidak diganti.</div></div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Simpan perubahan</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('vendorEditForm');
    const name = document.getElementById('vendorEditName');
    const code = document.getElementById('vendorEditCode');
    const vendorId = document.getElementById('vendorEditId');
    const file = document.getElementById('vendorEditLogo');
    const preview = document.getElementById('vendorEditLogoPreview');
    const placeholder = document.getElementById('vendorEditLogoPlaceholder');
    if (!form || !name || !code || !file || !preview || !placeholder) return;

    let savedLogoUrl = '';
    let temporaryPreviewUrl = null;
    const showPreview = (url, vendorName = '') => {
        preview.dataset.previewUrl = url || '';
        const placeholderText = placeholder.querySelector('span');
        if (placeholderText) placeholderText.textContent = vendorName || 'Belum ada logo vendor';
        preview.hidden = !url;
        preview.src = url || '';
        placeholder.hidden = Boolean(url);
    };
    preview.addEventListener('load', () => {
        if (!preview.dataset.previewUrl || preview.src !== new URL(preview.dataset.previewUrl, document.baseURI).href) return;
        preview.hidden = false;
        placeholder.hidden = true;
    });
    preview.addEventListener('error', () => {
        if (preview.dataset.previewUrl && preview.src !== new URL(preview.dataset.previewUrl, document.baseURI).href) return;
        preview.hidden = true;
        placeholder.hidden = false;
    });

    document.querySelectorAll('[data-vendor-edit]').forEach((button) => {
        button.addEventListener('click', () => {
            form.action = button.dataset.updateUrl;
            vendorId.value = button.dataset.vendorId || '';
            name.value = button.dataset.vendorName || '';
            code.value = button.dataset.vendorCode || '';
            savedLogoUrl = button.dataset.vendorLogo || '';
            file.value = '';
            if (temporaryPreviewUrl) URL.revokeObjectURL(temporaryPreviewUrl);
            temporaryPreviewUrl = null;
            showPreview(savedLogoUrl, name.value);
        });
    });

    file.addEventListener('change', () => {
        if (temporaryPreviewUrl) URL.revokeObjectURL(temporaryPreviewUrl);
        temporaryPreviewUrl = file.files && file.files[0] ? URL.createObjectURL(file.files[0]) : null;
        showPreview(temporaryPreviewUrl || savedLogoUrl, name.value);
    });

    document.getElementById('vendorEditModal')?.addEventListener('hidden.bs.modal', () => {
        form.reset();
        form.action = '#';
        vendorId.value = '';
        savedLogoUrl = '';
        if (temporaryPreviewUrl) URL.revokeObjectURL(temporaryPreviewUrl);
        temporaryPreviewUrl = null;
        showPreview('');
    });

    @if(request()->boolean('create'))
        bootstrap.Modal.getOrCreateInstance(document.getElementById('vendorCreateModal')).show();
    @elseif($errors->any() && old('_method') === 'PATCH' && old('vendor_id'))
        const failedEdit = document.querySelector('[data-vendor-edit][data-vendor-id="{{ old('vendor_id') }}"]');
        failedEdit?.click();
        if (failedEdit) {
            name.value = @json(old('name', ''));
            code.value = @json(old('code', ''));
        }
    @elseif($errors->any())
        bootstrap.Modal.getOrCreateInstance(document.getElementById('vendorCreateModal')).show();
    @endif
});
</script>
@endpush
