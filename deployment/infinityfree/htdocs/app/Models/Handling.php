<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Handling extends Model
{
    protected $table = 'complaint_handlings';

    protected $touches = ['complaint'];

    protected $guarded = [];

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    protected $casts = [
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'checklist' => 'array',
    ];

    /** Canonical choices for the lightweight 3PL handling/update forms. */
    public const THREEPL_HANDLING_TYPES = [
        'Paket Sedang Diproses', 'Paket Dalam Pengiriman', 'Paket Telah Dikirim',
        'Koordinasi dengan Kurir', 'Koordinasi dengan Agen', 'Kendala Alamat',
        'Menunggu Konfirmasi Penerima', 'Paket Dikembalikan (Return)', 'Lainnya',
    ];

    public const ACTION_GROUPS = [
        'POD / Fake POD' => ['Upload POD','Pemeriksaan POD','Verifikasi POD','Koreksi POD','Perbaikan Foto POD','Konfirmasi Penerimaan','Pengecekan Nama Penerima','Pengecekan Tanda Tangan','Pengecekan Lokasi POD','Investigasi Fake POD','Klarifikasi Bukti Pengiriman'],
        'Lost' => ['Investigasi Paket Hilang','Pencarian di Gudang Asal','Pencarian di Gudang Transit','Pencarian di Gudang Tujuan','Pengecekan Manifest','Pengecekan Scan Terakhir','Konfirmasi Kurir','Koordinasi Cabang','Konfirmasi Kehilangan','Pengajuan Klaim Lost','Penyelesaian Lost'],
        'Partial Lost' => ['Pemeriksaan Isi Paket','Pengecekan Jumlah Barang','Pemeriksaan Kemasan','Investigasi Kekurangan Barang','Pengecekan Proses Sortir','Koordinasi Gudang','Konfirmasi Kurir','Pengajuan Klaim Partial Lost','Penyelesaian Partial Lost'],
        'Damage' => ['Pemeriksaan Kerusakan','Dokumentasi Kerusakan','Pengecekan Kemasan','Investigasi Penyebab Kerusakan','Koordinasi Gudang','Konfirmasi Kurir','Pengajuan Klaim Damage','Proses Penggantian','Penyelesaian Damage'],
        'Stuck' => ['Pengecekan Posisi Paket','Pengecekan Scan Terakhir','Investigasi Paket Stuck','Pengecekan Gudang Transit','Pengecekan Manifest','Koordinasi Hub','Koordinasi Cabang','Follow-up Operasional','Push Pergerakan Paket','Pengiriman ke Hub Berikutnya','Penyelesaian Stuck'],
        'Push Delivery' => ['Push Delivery ke Kurir','Push Delivery ke Cabang','Push Delivery ke Hub','Prioritas Pengiriman','Penjadwalan Pengiriman','Penjadwalan Ulang','Koordinasi Last Mile','Konfirmasi Pengantaran','Pengantaran Ulang','Konfirmasi Paket Terkirim'],
        'Kurir Bermasalah' => ['Konfirmasi Kurir','Investigasi Kurir','Klarifikasi Permasalahan','Koordinasi Supervisor','Pemeriksaan Riwayat Pengantaran','Tindak Lanjut Internal','Penggantian Kurir','Penyelesaian Keluhan'],
        'Revisi Alamat' => ['Konfirmasi Alamat','Pemeriksaan Alamat','Koreksi Alamat','Perubahan Alamat Tujuan','Konfirmasi Patokan Lokasi','Konfirmasi Nomor Telepon','Update Data Pengiriman','Penjadwalan Ulang','Pengantaran ke Alamat Baru'],
        'Gagal Antar' => ['Konfirmasi Penyebab Gagal Antar','Penerima Tidak di Tempat','Penerima Tidak Dapat Dihubungi','Pemeriksaan Alamat','Pemeriksaan Kendala Operasional','Penjadwalan Ulang','Koordinasi Kurir','Pengantaran Ulang','Penyelesaian Gagal Antar'],
        'Klaim' => ['Pengajuan Klaim','Pemeriksaan Dokumen','Verifikasi Data','Investigasi Klaim','Persetujuan Klaim','Penolakan Klaim','Proses Kompensasi','Penyelesaian Klaim'],
        'Lainnya' => ['Lainnya'],
    ];

    public const RESULT_OPTIONS = ['Sedang Dilakukan','Dalam Investigasi','Menunggu Konfirmasi Internal','Menunggu Konfirmasi Kurir','Menunggu Konfirmasi Gudang','Menunggu Konfirmasi Cabang','Menunggu Konfirmasi Penerima','Menunggu Jadwal Pengiriman','Dalam Proses Pengiriman','Dalam Proses Pengantaran','Berhasil Dikirim','Berhasil Diantar','Paket Sudah Diterima','POD Berhasil Diperbarui','Data Berhasil Dikoreksi','Paket Berhasil Ditemukan','Paket Tidak Ditemukan','Klaim Sedang Diproses','Klaim Selesai','Penanganan Belum Berhasil','Membutuhkan Tindak Lanjut','Lainnya'];

    // Retain previously accepted values for existing integrations and records.
    public static function actionOptions(): array
    {
        return array_values(array_unique(array_merge([
        'Pengecekan Gudang', 'Penelusuran Paket', 'Pengecekan dan Penelusuran', 'Pengecekan Area Sortir', 'Pengecekan Status Pengiriman',
        'Pengecekan Resi dan Manifest', 'Pengecekan Paket Salah Sortir', 'Push Delivery', 'Reattempt Delivery',
        'Koordinasi Kurir', 'Koordinasi Agen', 'Terkirim', 'Pengecekan Last Mile', 'Konfirmasi Penerimaan Paket',
        'Upload POD', 'Validasi POD', 'Konfirmasi Penerima', 'Pengecekan Fake POD', 'Klarifikasi Bukti Pengiriman',
        'Penanganan Paket Stuck', 'Penanganan Paket Hilang', 'Penanganan Paket Rusak',
        'Penanganan Paket Kurang / Partial Lost', 'Penanganan Salah Kirim', 'Penanganan Paket Retur',
        'Revisi Alamat', 'Proses Klaim Kehilangan', 'Proses Klaim Kerusakan', 'Verifikasi Klaim',
        'Koordinasi dengan Customer', 'Lainnya', 'POD', 'Klaim', 'Pengecekan POD', 'Koordinasi dengan Kurir',
        'Pengantaran Ulang', 'Koreksi Data Pengiriman', 'Investigasi Kehilangan', 'Investigasi Kerusakan',
        'Pengecekan POD (Proof of Delivery)', 'Pengecekan Hub / Transit',
        'Konfirmasi Kurir', 'Konfirmasi Agen', 'Verifikasi Alamat Penerima', 'Pengecekan Kerusakan Paket', 'Investigasi Kehilangan Paket',
        'Proses Klaim', 'Pengiriman Ulang',
        ...self::THREEPL_HANDLING_TYPES,
        ], ...array_values(self::ACTION_GROUPS))));
    }

    public const USER_ACTION_OPTIONS = [
        'Pengecekan POD (Proof of Delivery)', 'Penelusuran Paket', 'Pengecekan Gudang', 'Konfirmasi Kurir',
        'Konfirmasi Agen', 'Pengecekan Hub / Transit', 'Verifikasi Status Pengiriman', 'Verifikasi Alamat Penerima',
        'Pengecekan Kerusakan Paket', 'Investigasi Kehilangan Paket', 'Proses Klaim', 'Pengiriman Ulang',
        'Konfirmasi Penerima', 'Lainnya',
    ];

    public const CHECKLIST_ITEMS = [
        'tracking_review' => 'Tinjau riwayat dan status pelacakan',
        'courier_coordination' => 'Koordinasi dengan kurir atau agen',
        'recipient_confirmation' => 'Konfirmasi kepada penerima',
        'proof_review' => 'Periksa POD atau bukti pendukung',
    ];

    public function user() { return $this->belongsTo(User::class); }

    public function vendor() { return $this->belongsTo(Vendor::class); }

    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }

    public function evidences() { return $this->hasMany(Evidence::class, 'handling_id'); }
}
