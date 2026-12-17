<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Complaint extends Model
{
    public const UNCLASSIFIED_CATEGORY = 'Belum Ditentukan';

    public const COMPLAINT_TYPES = [
        'Push Delivery', 'Push Return', 'Damage', 'Loss / Hilang',
        'Partial Loss / Hilang Sebagian', 'Cross Label / Salah Tempel',
        'Request Return', 'Fake POD', 'Fake POD Return',
        'Kurir Bermasalah (Fraud)', 'Stuck', 'Gagal Xray', 'Update Alamat',
    ];

    public static function csComplaintCategories(): array
    {
        $categories = Category::query()->where('active', true)->orderBy('name')->pluck('name')
            ->map(fn ($name) => \App\Services\ComplaintIdentityService::canonicalCategory((string) $name))
            ->filter(fn ($name) => $name !== 'Update Alamat (VM)')->unique()->values()->all();

        return collect($categories ?: self::COMPLAINT_TYPES)
            ->push('Gagal Xray')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** Categories available to VM input and verification forms. */
    public static function vmComplaintCategories(): array
    {
        return collect(self::COMPLAINT_TYPES)
            ->push('Update Alamat (VM)')
            ->unique()
            ->values()
            ->all();
    }

    public static function complaintCategoriesForRole(?string $role): array
    {
        return $role === 'cs' ? self::csComplaintCategories() : self::vmComplaintCategories();
    }

    public function inputSource(): string
    {
        $source = strtoupper(trim((string) $this->source));
        if (in_array($source, ['CS', 'VM', '3PL'], true)) {
            return $source;
        }

        return strtolower((string) $this->creator?->role) === 'vm' ? 'VM' : 'CS';
    }

    protected $guarded = [];

    protected $casts = [
        'waybill_date' => 'date',
        'sla_deadline' => 'datetime',
        'sla_started_at' => 'datetime',
        'sla_history' => 'array',
        'closed_at' => 'datetime',
        'reopened_at' => 'datetime',
        'accepted_at' => 'datetime',
        'submitted_at' => 'datetime',
        'recommended_vendor_selected_at' => 'datetime',
        'follow_up_required' => 'boolean',
    ];

    public function getCategoryAttribute($value): ?string
    {
        return $value === 'Gagal Xray (VM)' ? 'Gagal Xray' : $value;
    }

    protected static function booted(): void
    {
        static::saving(function (Complaint $complaint): void {
            if (trim((string) $complaint->category) === 'Gagal Xray (VM)') {
                $complaint->category = 'Gagal Xray';
            }
            if ($complaint->source === '3PL' && blank($complaint->vendor_id) && filled($complaint->created_by)) {
                $vendorId = User::query()->whereKey($complaint->created_by)->value('vendor_id');
                if ($vendorId) $complaint->vendor_id = $vendorId;
            }
            if ($complaint->source === '3PL' && blank($complaint->reporting_vendor_id) && filled($complaint->vendor_id)) {
                $complaint->reporting_vendor_id = $complaint->vendor_id;
            }
            $waybill = trim((string) $complaint->waybill_no);
            if ($waybill === '') {
                $complaint->waybill_no = null;
                return;
            }

            $complaint->waybill_no = $waybill;
        });
    }

    public function missingInitialData(): array
    {
        // These are the only fields required to identify and verify a complaint.
        // Other shipment, agent, office, PIC, and vendor fields are optional
        // snapshots whose owner may be CS, VM, or another connected source.
        $required = [
            'waybill_no' => 'No. Resi Wahana',
            'description' => 'Keluhan',
        ];

        return array_filter($required, fn (string $label, string $field): bool => blank($this->{$field}), ARRAY_FILTER_USE_BOTH);
    }

    public function vendor() { return $this->belongsTo(Vendor::class); }
    public function reportingVendor() { return $this->belongsTo(Vendor::class, 'reporting_vendor_id'); }
    public function recommendedVendor() { return $this->belongsTo(Vendor::class, 'recommended_vendor_id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function picUser() { return $this->belongsTo(User::class, 'pic_user_id'); }
    public function histories() { return $this->hasMany(StatusHistory::class); }
    public function evidences() { return $this->hasMany(Evidence::class); }
    public function messages() { return $this->hasMany(Message::class); }
    public function followUps() { return $this->hasMany(FollowUp::class); }
    public function revisions() { return $this->hasMany(Revision::class); }
    public function activities() { return $this->hasMany(ActivityLog::class); }
    public function assignments() { return $this->hasMany(Assignment::class); }
    public function handlings() { return $this->hasMany(Handling::class); }
    public function resolvedVendor(): ?Vendor
    {
        return $this->vendor ?: $this->reportingVendor ?: $this->creator?->vendor;
    }
    public function closure() { return $this->hasOne(Closure::class)->latestOfMany('closed_at'); }
    public function closures() { return $this->hasMany(Closure::class)->orderBy('closed_at'); }
    public function customerSatisfaction() { return $this->hasOne(CustomerSatisfactionSurvey::class); }
    public function roleStatusHistories() { return $this->hasMany(ComplaintRoleStatusHistory::class); }
    public function threeplDetails() { return $this->hasOne(ThreeplComplaint::class, 'complaint_id'); }

    public function setRoleStatus(string $role, string $status, ?User $user = null, ?string $reason = null): void
    {
        $column = match ($role) {
            'cs' => 'cs_status',
            'vm' => 'vm_status',
            '3pl' => 'threepl_status',
            default => throw new \InvalidArgumentException('Peran status tidak valid.'),
        };
        $from = $this->{$column};
        if ($from === $status && $this->threepl_status_reason === ($role === '3pl' ? $reason : $this->threepl_status_reason)) {
            return;
        }

        $changes = [$column => $status];
        if ($role === '3pl') {
            $changes['threepl_status_reason'] = $reason;
        }
        $this->forceFill($changes)->save();
        $this->roleStatusHistories()->create([
            'user_id' => $user?->id,
            'role' => $role,
            'from_status' => $from,
            'to_status' => $status,
            'reason' => $reason,
        ]);
    }

    public function statusForRole(?string $role = null): string
    {
        $role ??= auth()->user()?->role;

        $roleColumn = match ($role) {
            'cs' => 'cs_status',
            'vm' => 'vm_status',
            '3pl' => 'threepl_status',
            default => null,
        };
        if ($roleColumn && filled($this->{$roleColumn})) {
            $storedStatus = $this->{$roleColumn};
            $legacyLabels = [
                'cs' => [
                    'Dikembalikan untuk Dilengkapi' => 'Perlu Revisi',
                    'Ditutup' => 'Selesai',
                    'Tindak Lanjut Selesai' => match ($this->status) {
                        'Menunggu Verifikasi' => 'Menunggu Verifikasi',
                        'Perlu Revisi Data' => 'Perlu Revisi',
                        'Siap Assignment' => 'Terverifikasi',
                        'Dalam Penanganan', 'Perlu Revisi', 'Revisi Penanganan' => 'Dalam Penanganan',
                        'Diajukan untuk Review VM' => 'Menunggu Verifikasi Hasil',
                        'Closed', 'Siap Ditutup' => 'Selesai',
                        default => $storedStatus,
                    },
                ],
                'vm' => [
                    'Dikembalikan ke CS' => 'Perlu Revisi',
                    'Siap Ditugaskan' => 'Terverifikasi',
                    'Ditugaskan ke 3PL' => $this->threepl_status === 'Sedang Ditangani' ? 'Dalam Penanganan' : 'Menunggu Penanganan',
                    'Menunggu Pemeriksaan Hasil' => 'Menunggu Verifikasi Hasil',
                    'Perlu Revisi' => in_array($this->status, ['Perlu Revisi', 'Revisi Penanganan'], true) ? 'Perlu Perbaikan' : 'Perlu Revisi',
                    'Ditutup' => 'Selesai',
                ],
                '3pl' => [
                    'Baru Ditugaskan' => 'New',
                    'Baru' => 'New',
                    'Tugas Diterima' => 'Menunggu Penanganan',
                    'Sedang Ditangani' => 'Dalam Penanganan',
                    'Hasil Dikirim untuk Diperiksa' => 'Menunggu Review',
                    'Menunggu Verifikasi Hasil' => 'Menunggu Review',
                    'Perlu Perbaikan' => 'Perlu Revisi',
                    'Penanganan Selesai' => 'Closed',
                    'Selesai' => 'Closed',
                ],
            ];

            return $legacyLabels[$role][$storedStatus] ?? $storedStatus;
        }

        if ($role === '3pl') {
            return match ($this->status) {
                'Siap Assignment' => 'New',
                'Reopen' => 'Reopen',
                'Dalam Penanganan' => $this->threepl_status === 'Sedang Ditangani' ? 'Dalam Penanganan' : 'New',
                'Diajukan untuk Review VM' => 'Menunggu Review',
                'Perlu Revisi', 'Revisi Penanganan' => 'Perlu Revisi',
                'Closed' => 'Closed',
                'Siap Ditutup', 'Menunggu Follow-up Customer' => 'Selesai',
                'Rejected' => 'Ditolak',
                default => $this->status === 'Menunggu Verifikasi' ? 'New' : $this->status,
            };
        }

        if ($role === 'cs') {
            return match ($this->status) {
                'New' => 'New',
                'Menunggu Verifikasi' => 'Menunggu Verifikasi',
                'Perlu Revisi Data' => 'Perlu Revisi',
                'Siap Assignment' => 'Terverifikasi',
                'Reopen' => 'Reopen',
                'Dalam Penanganan', 'Perlu Revisi', 'Revisi Penanganan' => 'Dalam Penanganan',
                'Diajukan untuk Review VM' => 'Menunggu Verifikasi Hasil',
                'Menunggu Follow-up Customer' => 'Perlu Tindak Lanjut Pelanggan',
                'Siap Ditutup' => 'Selesai',
                'Closed' => 'Selesai',
                default => 'Baru',
            };
        }

        if ($role === 'vm') {
            return match ($this->status) {
                'New' => 'New',
                'Menunggu Verifikasi' => 'Menunggu Verifikasi',
                'Perlu Revisi Data' => 'Perlu Revisi',
                'Siap Assignment' => 'Terverifikasi',
                'Reopen' => 'Reopen',
                'Dalam Penanganan' => $this->threepl_status === 'Sedang Ditangani' ? 'Dalam Penanganan' : 'Menunggu Penanganan',
                'Diajukan untuk Review VM' => 'Menunggu Verifikasi Hasil',
                'Perlu Revisi', 'Revisi Penanganan' => 'Perlu Perbaikan',
                'Menunggu Follow-up Customer' => 'Menunggu Tindak Lanjut CS',
                'Siap Ditutup' => 'Siap Ditutup',
                'Closed' => 'Selesai',
                default => 'Baru',
            };
        }

        return $this->status === 'Revisi Penanganan' ? 'Perlu Revisi' : $this->status;
    }

    /** Compact status labels for operational lists; stored workflow states remain unchanged. */
    public function simpleStatusForRole(?string $role = null): string
    {
        return self::simpleStatusLabel($this->statusForRole($role));
    }

    public static function simpleStatusLabel(string $status): string
    {
        if (in_array($status, ['New', 'Baru', 'Menunggu Verifikasi'], true)) {
            return 'New';
        }
        if (in_array($status, ['Closed', 'Selesai', 'Ditutup', 'Penanganan Selesai'], true)) {
            return 'Closed';
        }
        if (in_array($status, ['Rejected', 'Ditolak'], true)) {
            return 'Ditolak';
        }
        return 'On Process';
    }

    public static function workflowStatusLabel(string $status, string $role): string
    {
        $labels = [
            'cs' => ['Perlu Revisi Data' => 'Perlu Revisi', 'Siap Assignment' => 'Terverifikasi', 'Dalam Penanganan' => 'Dalam Penanganan', 'Diajukan untuk Review VM' => 'Menunggu Verifikasi Hasil', 'Perlu Revisi' => 'Dalam Penanganan', 'Revisi Penanganan' => 'Dalam Penanganan', 'Menunggu Informasi CS' => 'Menunggu Konfirmasi', 'Menunggu Follow-up Customer' => 'Perlu Tindak Lanjut Pelanggan', 'Siap Ditutup' => 'Selesai', 'Closed' => 'Selesai', 'Rejected' => 'Ditolak'],
            'vm' => ['Perlu Revisi Data' => 'Perlu Revisi', 'Siap Assignment' => 'Terverifikasi', 'Dalam Penanganan' => 'Menunggu Penanganan', 'Diajukan untuk Review VM' => 'Menunggu Verifikasi Hasil', 'Perlu Revisi' => 'Perlu Perbaikan', 'Revisi Penanganan' => 'Perlu Perbaikan', 'Menunggu Informasi CS' => 'Menunggu Konfirmasi CS', 'Menunggu Follow-up Customer' => 'Menunggu Tindak Lanjut CS', 'Siap Ditutup' => 'Siap Ditutup', 'Closed' => 'Selesai', 'Rejected' => 'Ditolak'],
            '3pl' => ['Siap Assignment' => 'New', 'Diajukan untuk Review VM' => 'Menunggu Review', 'Perlu Revisi' => 'Perlu Revisi', 'Revisi Penanganan' => 'Perlu Revisi', 'Menunggu Follow-up Customer' => 'Selesai', 'Siap Ditutup' => 'Selesai', 'Closed' => 'Closed', 'Rejected' => 'Ditolak'],
        ];

        return $labels[$role][$status] ?? $status;
    }

    public static function statusTone(string $label): string
    {
        return match ($label) {
            'New', 'Baru' => 'new',
            'Reopen' => 'revision',
            'Dalam Penanganan', 'Terverifikasi', 'Menunggu Penanganan', 'On Process' => 'handling',
            'Menunggu Review VM', 'Menunggu Verifikasi Hasil', 'Menunggu Review', 'Menunggu Verifikasi', 'Siap Ditutup' => 'review',
            'Perlu Revisi', 'Perlu Perbaikan', 'Ditolak', 'Perlu Revisi Data' => 'revision',
            'Closed', 'Selesai' => 'closed',
            default => 'neutral',
        };
    }
}
