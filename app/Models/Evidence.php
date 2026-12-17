<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Evidence extends Model
{
    protected $table = 'evidences';
    protected $fillable = ['complaint_id', 'assignment_id', 'handling_id', 'user_id', 'title', 'description', 'path', 'url'];

    protected static function booted(): void
    {
        static::creating(function (Evidence $evidence): void {
            if ($evidence->assignment_id || ! $evidence->complaint_id || ! $evidence->user_id) {
                return;
            }

            $user = User::query()->select(['id', 'role', 'vendor_id'])->find($evidence->user_id);
            if (! $user || $user->role !== '3pl' || ! $user->vendor_id) {
                return;
            }

            $evidence->assignment_id = Assignment::query()
                ->where('complaint_id', $evidence->complaint_id)
                ->where('vendor_id', $user->vendor_id)
                ->orderByDesc('assigned_at')
                ->orderByDesc('id')
                ->value('id');
        });
    }

    public function complaint() { return $this->belongsTo(Complaint::class); }
    public function assignment() { return $this->belongsTo(Assignment::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function handling() { return $this->belongsTo(Handling::class, 'handling_id'); }
    public function getIsLinkAttribute(): bool { return filled($this->url); }
}
