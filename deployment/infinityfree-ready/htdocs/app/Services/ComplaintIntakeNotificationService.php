<?php

namespace App\Services;

use App\Models\Complaint;
use App\Models\User;
use App\Notifications\ComplaintNotification;

class ComplaintIntakeNotificationService
{
    public function notifyVerifiers(Complaint $complaint): void
    {
        $recipients = User::query()
            ->where('role', 'vm')
            ->where('active', true);

        if ($complaint->created_by !== null) {
            $recipients->whereKeyNot($complaint->created_by);
        }

        $recipients->get()->each(function (User $recipient) use ($complaint): void {
            $alreadyNotified = $recipient->notifications()
                ->where('type', ComplaintNotification::class)
                ->where('data->event', 'ticket_created')
                ->where('data->complaint_id', $complaint->id)
                ->exists();

            if ($alreadyNotified) {
                return;
            }

            $recipient->notify(new ComplaintNotification(
                'Tiket baru',
                $complaint->ticket_no.' menunggu pemeriksaan VM.',
                $complaint->id,
                'ticket_created',
            ));
        });
    }
}
