<?php

namespace Tests\Unit;

use App\Models\ActivityLog;
use App\Models\Complaint;
use App\Models\Evidence;
use App\Models\Handling;
use App\Models\Message;
use App\Models\Revision;
use App\Models\StatusHistory;
use App\Models\User;
use App\Services\ComplaintActivityTimeline;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Tests\TestCase;

class ComplaintActivityTimelineTest extends TestCase
{
    public function test_timeline_keeps_cross_role_identity_and_includes_role_updates(): void
    {
        $cs = User::make(['name' => 'CS User', 'role' => 'cs']);
        $vm = User::make(['name' => 'VM User', 'role' => 'vm']);
        $createdAt = Carbon::parse('2026-11-02 15:21:00', 'Asia/Jakarta');
        $statusAt = $createdAt->copy()->addMinutes(2);

        $created = ActivityLog::make(['action' => 'complaint_created', 'details' => 'Tiket dibuat dari impor Excel.']);
        $created->setRelation('user', $cs);
        $created->created_at = $createdAt;
        $message = ActivityLog::make(['action' => 'message_added', 'details' => 'Pesan komunikasi']);
        $message->setRelation('user', $cs);
        $message->created_at = $createdAt->copy()->addMinute();
        $message->user_id = $cs->id;
        $storedMessage = Message::make(['body' => 'Informasi tambahan untuk VM.', 'recipient_role' => 'vm', 'internal' => false]);
        $storedMessage->id = 9;
        $storedMessage->user_id = $cs->id;
        $storedMessage->created_at = $createdAt->copy()->addMinute();
        $storedMessage->setRelation('user', $cs);
        $storedMessage->setRelation('recipients', new Collection());
        $storedMessage->setRelation('reads', new Collection());
        $transition = ActivityLog::make(['action' => 'status_transition', 'details' => 'New -> Siap Assignment: Tiket diverifikasi.']);
        $transition->user_id = $vm->id;
        $transition->setRelation('user', $vm);
        $transition->created_at = $statusAt;

        $history = StatusHistory::make(['from_status' => 'New', 'to_status' => 'Siap Assignment', 'note' => 'Tiket diverifikasi.']);
        $history->user_id = $vm->id;
        $history->setRelation('user', $vm);
        $history->created_at = $statusAt->copy()->addSecond();

        $complaint = new Complaint();
        $this->setEmptyTimelineRelations($complaint);
        $complaint->setRelation('activities', new Collection([$created, $message, $transition]));
        $complaint->setRelation('messages', new Collection([$storedMessage]));
        $complaint->setRelation('histories', new Collection([$history]));

        $timeline = app(ComplaintActivityTimeline::class)->for($complaint);

        $this->assertCount(3, $timeline);
        $this->assertSame('VM User', $timeline->first()['actor']);
        $this->assertSame('vm', $timeline->first()['role']);
        $this->assertSame('cs', $timeline->last()['role']);
        $this->assertTrue($timeline->contains(fn (array $event) => $event['title'] === 'Informasi tambahan CS' && $event['recipient'] === 'VM'));
    }

    public function test_handling_version_replaces_generic_progress_log_and_keeps_notes(): void
    {
        $threepl = User::make(['name' => 'IDX3PL', 'role' => '3pl']);
        $createdAt = Carbon::parse('2026-11-04 10:16:00', 'Asia/Jakarta');
        $log = ActivityLog::make(['action' => 'handling_progress_saved', 'details' => 'Progres penanganan disimpan oleh 3PL.']);
        $log->user_id = $threepl->id;
        $log->setRelation('user', $threepl);
        $log->created_at = $createdAt;

        $handling = Handling::make([
            'status' => 'Progress',
            'action_detail' => 'Pengecekan Gudang',
            'investigation' => 'Paket sudah ditemukan.',
            'follow_up' => 'okei si',
        ]);
        $handling->id = 21;
        $handling->user_id = $threepl->id;
        $handling->setRelation('user', $threepl);
        $handling->created_at = $createdAt;
        $handling->submitted_at = $createdAt;

        $complaint = new Complaint();
        $this->setEmptyTimelineRelations($complaint);
        $complaint->setRelation('activities', new Collection([$log]));
        $complaint->setRelation('handlings', new Collection([$handling]));

        $timeline = app(ComplaintActivityTimeline::class)->for($complaint);

        $this->assertCount(1, $timeline);
        $this->assertStringContainsString('Pengecekan Gudang', $timeline->first()['title']);
        $this->assertStringContainsString('okei si', $timeline->first()['description']);
        $this->assertSame('3pl', $timeline->first()['role']);
    }

    private function setEmptyTimelineRelations(Complaint $complaint): void
    {
        foreach (['activities', 'histories', 'assignments', 'handlings', 'revisions', 'evidences', 'roleStatusHistories', 'messages'] as $relation) {
            $complaint->setRelation($relation, new Collection());
        }
    }
}
