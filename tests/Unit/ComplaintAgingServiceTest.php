<?php

namespace Tests\Unit;

use App\Models\Complaint;
use App\Models\StatusHistory;
use App\Models\User;
use App\Services\ComplaintAgingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ComplaintAgingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_aging_uses_transition_timestamps_and_accumulates_each_stage(): void
    {
        $user = User::factory()->create(['role' => 'vm']);
        $start = Carbon::parse('2026-01-01 08:00:00');
        $complaint = Complaint::create([
            'ticket_no' => 'AGING-001',
            'category' => 'Damage',
            'description' => 'Test aging.',
            'source' => 'VM',
            'status' => 'Dalam Penanganan',
            'created_by' => $user->id,
            'created_at' => $start,
            'updated_at' => $start,
        ]);

        foreach ([
            [null, 'Menunggu Verifikasi', $start],
            ['Menunggu Verifikasi', 'Siap Assignment', $start->copy()->addDay()],
            ['Siap Assignment', 'Dalam Penanganan', $start->copy()->addDays(3)],
        ] as [$from, $to, $at]) {
            StatusHistory::forceCreate([
                'complaint_id' => $complaint->id,
                'user_id' => $user->id,
                'from_status' => $from,
                'to_status' => $to,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }

        // An unrelated edit should not restart the stage clock.
        $complaint->update(['updated_at' => $start->copy()->addDays(4)->addHours(23)]);
        $aging = app(ComplaintAgingService::class)->summarize($complaint->fresh()->load('histories'), $start->copy()->addDays(3)->addHours(2));
        $this->assertSame(7200, $aging['current_seconds']);
        $this->assertSame(86400, $aging['stages']['Menunggu Verifikasi']);
        $this->assertSame(172800, $aging['stages']['Siap Assignment']);
        $this->assertSame(7200, $aging['stages']['Dalam Penanganan']);
        $this->assertSame(266400, $aging['total_seconds']);
    }
}
