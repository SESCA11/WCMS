<?php

namespace App\Services;

use App\Models\Vendor;
use Illuminate\Support\Collection;

class VendorPerformanceService
{
    public function summarize(): Collection
    {
        return Vendor::query()->with(['complaints' => function ($query): void {
            $query->with(['assignments', 'handlings'])
                ->withCount(['revisions as handling_revision_count' => fn ($revision) => $revision->where('type', 'handling')]);
        }])->orderBy('name')->get()->map(function (Vendor $vendor): array {
            $tickets = $vendor->complaints->filter(fn ($complaint) => $complaint->assignments->contains('vendor_id', $vendor->id));
            $closed = $tickets->where('status', 'Closed');
            $durations = $closed->map(function ($complaint) use ($vendor): ?int {
                $assignment = $complaint->assignments->where('vendor_id', $vendor->id)->sortBy('assigned_at')->first();
                $start = $assignment?->assigned_at;
                $end = $complaint->closed_at;
                return $start && $end ? max(0, $start->diffInMinutes($end)) : null;
            })->filter(fn ($minutes) => $minutes !== null);
            $overdue = $tickets->filter(function ($complaint): bool {
                if (! $complaint->sla_deadline) return false;
                $resolvedAt = $complaint->status === 'Closed' ? ($complaint->closed_at ?? $complaint->updated_at) : now();
                return $resolvedAt && $resolvedAt->greaterThan($complaint->sla_deadline);
            })->count();
            $count = $tickets->count();

            return [
                'vendor' => $vendor,
                'assigned' => $count,
                'closed' => $closed->count(),
                'resolution_rate' => $count ? round($closed->count() * 100 / $count, 1) : 0.0,
                'average_handling_hours' => $durations->isNotEmpty() ? round($durations->avg() / 60, 1) : null,
                'revisions' => (int) $tickets->sum('handling_revision_count'),
                'overdue' => $overdue,
                'overdue_rate' => $count ? round($overdue * 100 / $count, 1) : 0.0,
            ];
        });
    }
}
