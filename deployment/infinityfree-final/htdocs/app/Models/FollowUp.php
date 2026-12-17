<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FollowUp extends Model
{
    protected $touches = ['complaint'];
    protected $table = 'customer_follow_ups';
    protected $guarded = [];

    protected $casts = [
        'contacted_at' => 'datetime',
        'sent_to_vendor_at' => 'datetime',
        'vendor_read_at' => 'datetime',
        'cs_read_at' => 'datetime',
        'cs_assigned_at' => 'datetime',
    ];

    public function complaint(): BelongsTo { return $this->belongsTo(Complaint::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_follow_up_id'); }
    public function children(): HasMany { return $this->hasMany(self::class, 'parent_follow_up_id'); }
    public function assignedCs(): BelongsTo { return $this->belongsTo(User::class, 'assigned_cs_id'); }
    public function csAssignedByVm(): BelongsTo { return $this->belongsTo(User::class, 'cs_assigned_by_vm_id'); }
    public function resultForwardedByVm(): BelongsTo { return $this->belongsTo(User::class, 'result_forwarded_by_vm_id'); }
}
