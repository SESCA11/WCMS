<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;

class ComplaintNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $title,
        public string $message,
        public ?int $complaintId = null,
        public string $event = 'complaint_updated',
        public ?string $activityKey = null,
        public ?string $senderRole = null,
    ) {
        $this->senderRole ??= auth()->user()?->role;
        $this->activityKey ??= sha1(implode('|', [$this->title, $this->message, $this->event]));
    }

    public function via(object $notifiable): array
    {
        // The unique delivery row is claimed before writing the database
        // notification. This makes refreshes, retries, and double submits
        // idempotent even when two requests arrive at the same time.
        if ($this->complaintId && $notifiable->getKey()) {
            $claimed = DB::table('complaint_notification_deliveries')->insertOrIgnore([
                'complaint_id' => $this->complaintId,
                'recipient_id' => $notifiable->getKey(),
                'event' => $this->event,
                'activity_key' => $this->activityKey,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($claimed === 0) return [];
        }

        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $url = route('dashboard');
        if ($this->event === 'complaint_report_submitted') {
            $url = $notifiable->role === 'cs' ? route('customer-followups.index') : ($notifiable->role === 'vm' ? route('vm.monitoring') : route('dashboard'));
        }
        if ($this->complaintId) {
            $url = match (true) {
                $notifiable->role === '3pl' => route('3pl.handling.show', $this->complaintId),
                $notifiable->role === 'vm' && in_array($this->event, ['customer_followup_requested', 'customer_followup_cs_completed'], true) => route('customer-followups.index'),
                $notifiable->role === 'vm' && in_array($this->event, ['customer_followup_cs_update', 'threepl_handling_update'], true) => route('vm.complaints.review', $this->complaintId),
                $notifiable->role === 'cs' && in_array($this->event, ['customer_followup_assigned_to_cs', 'customer_followup_requested'], true) => route('customer-followups.index'),
                default => route('complaints.show', $this->complaintId),
            };
        }

        $complaint = $this->complaintId
            ? \App\Models\Complaint::query()->find($this->complaintId)
            : null;

        return [
            'title' => $this->title,
            'message' => $this->message,
            'complaint_id' => $this->complaintId,
            'ticket_no' => $complaint?->ticket_no,
            'waybill_no' => $complaint?->waybill_no,
            'category' => $complaint?->category,
            'sender_role' => $this->senderRole,
            'event' => $this->event,
            'activity_key' => $this->activityKey,
            'url' => $url,
        ];
    }
}
