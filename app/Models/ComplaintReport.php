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
        'Lost',
        'Gagal Xray (VM)',
        'Lainnya',
    ];

    /** Official routing contract for 3PL complaints. */
    public const ROUTING_MAP = [
        'Alamat Tidak Ditemukan/Alamat Tidak Jelas' => ['role' => 'cs', 'follow_up' => 'Minta Alamat / Nomor Alternatif', 'sla_hours' => 24],
        'Paket Rusak/Kemasan Paket Rusak' => ['role' => 'vm', 'follow_up' => null, 'sla_hours' => 48],
        'Penerima Menolak' => ['role' => 'cs', 'follow_up' => 'Konfirmasi Customer', 'sla_hours' => 24],
        'Penerima Tidak Ada di Lokasi' => ['role' => 'cs', 'follow_up' => 'Konfirmasi Customer', 'sla_hours' => 24],
        'Penerima Tidak Merespons' => ['role' => 'cs', 'follow_up' => 'Konfirmasi Customer', 'sla_hours' => 24],
        'Salah Rute' => ['role' => 'vm', 'follow_up' => null, 'sla_hours' => 48],
        'Paket Crosslabel' => ['role' => 'vm', 'follow_up' => null, 'sla_hours' => 48],
        'Gagal Xray (VM)' => ['role' => 'vm', 'follow_up' => null, 'sla_hours' => 48],
        'Lainnya' => ['role' => 'vm', 'follow_up' => null, 'sla_hours' => 48],
        // Preserve historical records that used this legacy label.
        'Lost' => ['role' => 'vm', 'follow_up' => null, 'sla_hours' => 48],
    ];

    public const CS_ISSUES = [
        'Alamat Tidak Ditemukan/Alamat Tidak Jelas',
        'Penerima Menolak',
        'Penerima Tidak Ada di Lokasi',
        'Penerima Tidak Merespons',
    ];

    public const VM_ISSUES = [
        'Paket Rusak/Kemasan Paket Rusak', 'Salah Rute', 'Lost', 'Paket Crosslabel', 'Gagal Xray (VM)', 'Lainnya',
    ];

    public static function routingFor(?string $issueType): array
    {
        return self::ROUTING_MAP[$issueType] ?? self::ROUTING_MAP['Lainnya'];
    }

    public static function isCsIssue(?string $issueType): bool
    {
        return self::routingFor($issueType)['role'] === 'cs';
    }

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
