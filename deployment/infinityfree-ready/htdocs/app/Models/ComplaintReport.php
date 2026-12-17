<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ComplaintReport extends Model
{
    protected $guarded = [];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];

    public const ISSUE_TYPES = [
        'Alamat Tidak Ditemukan/Alamat Tidak Jelas',
        'Paket Rusak/Kemasan Paket Rusak',
        'Penerima Menolak',
        'Penerima Tidak Ada di Lokasi',
        'Penerima Tidak Merespons',
        'Salah Rute',
        'Paket Crosslabel',
        'Gagal Xray (VM)',
        'Lainnya',
    ];

    public const CS_ISSUES = [
        'Alamat Tidak Ditemukan/Alamat Tidak Jelas',
        'Penerima Menolak',
        'Penerima Tidak Ada di Lokasi',
        'Penerima Tidak Merespons',
    ];

    public const VM_ISSUES = [
        'Salah Rute',
        'Paket Crosslabel',
        'Gagal Xray (VM)',
        'Lainnya',
    ];

    public function displayIssueType(): string
    {
        return $this->issue_type === 'Lainnya' && filled($this->other_issue)
            ? 'Lainnya: '.$this->other_issue
            : $this->issue_type;
    }

    public function vendor(): BelongsTo { return $this->belongsTo(Vendor::class); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }

    public function recipientLabel(): string
    {
        return $this->recipient_role === 'cs' ? 'CS · Follow Up Customer' : 'VM · Monitoring Keluhan';
    }
}
