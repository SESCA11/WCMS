<?php

namespace App\Services;

use App\Models\Complaint;
use Illuminate\Support\Carbon;

class ComplaintAgingService
{
    /** @return array{current_status:string,current_seconds:int,current_label:string,total_seconds:int,stages:array<string,int>} */
    public function summarize(Complaint $complaint, ?Carbon $asOf = null): array
    {
        $asOf ??= now();
        $events = $complaint->histories
            ->sortBy(fn ($history) => sprintf('%s-%010d', $history->created_at?->format('Y-m-d H:i:s.u') ?? '', $history->id))
            ->values();

        $stages = [];
        $currentStatus = null;
        $stageStartedAt = null;

        foreach ($events as $event) {
            $eventAt = $event->created_at;
            if (! $eventAt) {
                continue;
            }

            if ($currentStatus === null) {
                $currentStatus = $event->to_status;
                $stageStartedAt = $eventAt;
                continue;
            }

            if ($event->from_status === $event->to_status || $event->to_status === $currentStatus) {
                continue;
            }

            $elapsed = max(0, (int) ($stageStartedAt?->diffInSeconds($eventAt, false) ?? 0));
            $stages[$currentStatus] = ($stages[$currentStatus] ?? 0) + $elapsed;
            $currentStatus = $event->to_status;
            $stageStartedAt = $eventAt;
        }

        if ($currentStatus !== null && $currentStatus === $complaint->status && $stageStartedAt) {
            $stages[$currentStatus] = ($stages[$currentStatus] ?? 0) + max(0, (int) $stageStartedAt->diffInSeconds($asOf, false));
        } elseif ($currentStatus !== $complaint->status) {
            // Older/imported tickets may have a missing transition; use creation time, never updated_at.
            $currentStatus = $complaint->status;
            $stageStartedAt = $complaint->created_at;
            $stages[$currentStatus] = ($stages[$currentStatus] ?? 0) + max(0, (int) ($stageStartedAt?->diffInSeconds($asOf, false) ?? 0));
        }

        $currentSeconds = $currentStatus === $complaint->status && $stageStartedAt
            ? max(0, (int) $stageStartedAt->diffInSeconds($asOf, false))
            : 0;

        return [
            'current_status' => (string) $complaint->status,
            'current_seconds' => $currentSeconds,
            'current_label' => self::formatSeconds($currentSeconds),
            'total_seconds' => (int) array_sum($stages),
            'stages' => $stages,
        ];
    }

    public static function formatSeconds(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($days > 0) {
            return $days.' hari '.$hours.' jam';
        }

        if ($hours > 0) {
            return $hours.' jam '.$minutes.' menit';
        }

        return $minutes.' menit';
    }
}
