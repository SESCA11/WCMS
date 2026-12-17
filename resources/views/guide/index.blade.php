@extends('layout')

@section('content')
<div aria-labelledby="guide-title">
    <x-ui.page-heading title="Panduan Operasional" title-id="guide-title" eyebrow="Pusat Bantuan WCMS" description="Alur kerja complaint untuk Customer Service, Vendor Management, dan mitra pengiriman." />

    <section class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h5">Alur penanganan tiket</h2>
            <ol class="mb-0">
                <li>CS atau VM membuat tiket dan melengkapi data complaint.</li>
                <li>VM memeriksa data, meminta revisi bila diperlukan, lalu memverifikasi dan menugaskan vendor.</li>
                <li>3PL menangani tiket, mengirim hasil investigasi, dan melampirkan bukti pendukung.</li>
                <li>VM memeriksa hasil, meminta perbaikan bila perlu, lalu melakukan penutupan resmi.</li>
            </ol>
        </div>
    </section>

    <section class="card border-0 shadow-sm">
        <div class="card-body">
            <h2 class="h5">Template Respons</h2>
            <p class="text-muted">Pilih teks untuk menyalinnya ke clipboard.</p>
            <div class="d-flex flex-column gap-2">
                <button type="button" class="btn btn-outline-primary text-start" data-copy-template="Kami sedang memeriksa complaint Anda. Kami akan memberikan pembaruan setelah proses verifikasi selesai.">
                    Konfirmasi pemeriksaan complaint
                </button>
                <button type="button" class="btn btn-outline-primary text-start" data-copy-template="Mohon lengkapi informasi atau bukti yang diperlukan agar complaint dapat kami proses lebih lanjut.">
                    Permintaan informasi tambahan
                </button>
                <button type="button" class="btn btn-outline-primary text-start" data-copy-template="Hasil penanganan sedang diperiksa oleh Vendor Management. Pembaruan akan disampaikan setelah pemeriksaan selesai.">
                    Informasi pemeriksaan hasil
                </button>
            </div>
            <h3 class="h6 mt-4">Kapan Final Close dapat dilakukan?</h3>
            <p class="mb-0">Final Close dilakukan oleh VM setelah hasil penanganan diperiksa dan dinyatakan sesuai. Status selesai dari 3PL saja belum menutup tiket.</p>
            <p class="small text-success mt-3 mb-0" data-copy-feedback role="status" aria-live="polite"></p>
        </div>
    </section>
</div>
<script>
document.querySelectorAll('[data-copy-template]').forEach((button) => {
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copyTemplate);
            document.querySelector('[data-copy-feedback]').textContent = 'Template berhasil disalin.';
        } catch {
            document.querySelector('[data-copy-feedback]').textContent = 'Clipboard tidak tersedia pada browser ini.';
        }
    });
});
</script>
@endsection
