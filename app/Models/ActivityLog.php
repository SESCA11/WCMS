<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $fillable = ['complaint_id', 'user_id', 'action', 'details', 'from_status', 'to_status', 'activity_key'];

    protected static function booted(): void
    {
        static::creating(function (self $activity): bool {
            if (! $activity->activity_key) {
                $activity->activity_key = sha1(implode('|', [
                    (int) $activity->complaint_id,
                    (int) $activity->user_id,
                    (string) $activity->action,
                    (string) $activity->details,
                    (string) $activity->from_status,
                    (string) $activity->to_status,
                ]));
            }
            // Retries must not create the same event twice. A later action with
            // a different timestamp/details remains a separate timeline event.
            if ($activity->complaint_id && $activity->user_id && $activity->action) {
                $createdAt = $activity->created_at ?: now();
                $duplicate = self::query()
                    ->where('complaint_id', $activity->complaint_id)
                    ->where('user_id', $activity->user_id)
                    ->where('action', $activity->action)
                    ->where('details', $activity->details)
                    ->whereBetween('created_at', [$createdAt->copy()->subSeconds(5), $createdAt->copy()->addSeconds(5)])
                    ->exists();
                if ($duplicate) return false;
            }
            return true;
        });
        static::created(function (self $activity): void {
            Complaint::query()->whereKey($activity->complaint_id)->update(['updated_at' => now()]);
        });
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
