<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ComplaintNotification extends Notification
{
    use Queueable;

    public function __construct(public string $title, public string $message, public ?int $complaintId = null, public string $event = 'complaint_updated') {}
    public function via(object $notifiable): array { return ['database']; }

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

        return ['title' => $this->title, 'message' => $this->message, 'complaint_id' => $this->complaintId, 'event' => $this->event, 'url' => $url];
    }
}
