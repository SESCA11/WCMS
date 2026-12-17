<?php

namespace App\Services;

use App\Models\Complaint;
use Illuminate\Support\Collection;

class ComplaintPriorityRecommendationService
{
    private const LEVELS = ['Low', 'Medium', 'High', 'Critical'];

    public function recommend(Complaint $complaint, Collection $slaRules): array
    {
        $score = 0;
        $reasons = [];
        $category = mb_strtolower((string) $complaint->category);

        if (preg_match('/lost|hilang|palsu|fraud|dicuri|curi/', $category)) {
            $score += 3;
            $reasons[] = 'Kategori berisiko tinggi';
        } elseif (preg_match('/damage|rusak|terlambat|stuck|tertahan|tidak diterima/', $category)) {
            $score += 2;
            $reasons[] = 'Kategori berdampak pada pelanggan';
        }

        $now = now();
        $deadline = $complaint->sla_deadline;
        if ($deadline) {
            $remainingMinutes = (int) $now->diffInMinutes($deadline, false);
            $warningMinutes = max(1, (int) ($slaRules->get($complaint->priority)?->warning_hours ?? 4) * 60);
            if ($remainingMinutes <= 0) {
                $score += 3;
                $reasons[] = 'SLA sudah terlewati';
            } elseif ($remainingMinutes <= 60) {
                $score += 3;
                $reasons[] = 'SLA tersisa paling lama 1 jam';
            } elseif ($remainingMinutes <= $warningMinutes) {
                $score += 2;
                $reasons[] = 'SLA mendekati tenggat';
            }
        }

        $assignment = $complaint->assignments->sortByDesc('assigned_at')->first();
        $ticketAgeStartedAt = $assignment?->assigned_at ?? $complaint->created_at;
        $ticketAgeHours = $ticketAgeStartedAt ? $ticketAgeStartedAt->diffInHours($now) : 0;
        if (! $complaint->accepted_at && $complaint->status === 'Dalam Penanganan' && $ticketAgeHours >= 2) {
            $score += 2;
            $reasons[] = 'Belum diterima 3PL selama '.$ticketAgeHours.' jam';
        } elseif ($ticketAgeHours >= 48 && ! in_array($complaint->status, ['Closed', 'Rejected'], true)) {
            $score += 2;
            $reasons[] = 'Tiket lama belum terselesaikan';
        } elseif ($ticketAgeHours >= 24 && ! in_array($complaint->status, ['Closed', 'Rejected'], true)) {
            $score++;
            $reasons[] = 'Tiket belum terselesaikan lebih dari 24 jam';
        }

        $scorePriority = match (true) {
            $score >= 6 => 'Critical',
            $score >= 4 => 'High',
            $score >= 2 => 'Medium',
            default => 'Low',
        };
        $currentPriority = in_array($complaint->priority, self::LEVELS, true) ? $complaint->priority : 'Low';
        $recommended = self::LEVELS[max(array_search($currentPriority, self::LEVELS, true), array_search($scorePriority, self::LEVELS, true))];

        return [
            'priority' => $recommended,
            'reasons' => $reasons ?: ['SLA dan risiko saat ini terkendali'],
            'promoted' => array_search($recommended, self::LEVELS, true) > array_search($currentPriority, self::LEVELS, true),
        ];
    }
}
