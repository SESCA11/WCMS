<?php

namespace App\Console\Commands;

use App\Models\{Complaint, SlaConfiguration, User};
use App\Notifications\ComplaintNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckComplaintSla extends Command
{
    protected $signature = 'wcms:check-sla';

    protected $description = 'Update SLA status and notify the responsible CS, VM, and 3PL users';

    public function handle(): int
    {
        $warningHours = SlaConfiguration::query()
            ->where('active', true)
            ->pluck('warning_hours', 'priority');

        Complaint::query()
            ->whereNotNull('sla_deadline')
            ->whereNotIn('status', ['Closed', 'Rejected'])
            ->orderBy('id')
            ->chunkById(100, function ($complaints) use ($warningHours): void {
                foreach ($complaints as $complaint) {
                    $this->syncComplaint($complaint, $warningHours);
                }
            });

        return self::SUCCESS;
    }

    private function syncComplaint(Complaint $complaint, $warningHours): void
    {
        DB::transaction(function () use ($complaint, $warningHours): void {
            $ticket = Complaint::query()->lockForUpdate()->find($complaint->id);
            if (! $ticket || in_array($ticket->status, ['Closed', 'Rejected'], true) || ! $ticket->sla_deadline) {
                return;
            }

            $remainingMinutes = (int) now()->diffInMinutes($ticket->sla_deadline, false);
            $thresholdMinutes = max(0, (int) ($warningHours[$ticket->priority] ?? 4) * 60);
            $nextSlaStatus = $remainingMinutes <= 0
                ? 'Breach'
                : ($remainingMinutes <= $thresholdMinutes ? 'Warning' : 'On Track');

            if ($ticket->sla_status === $nextSlaStatus) {
                return;
            }

            $ticket->update(['sla_status' => $nextSlaStatus]);
            if (! in_array($nextSlaStatus, ['Warning', 'Breach'], true)) {
                return;
            }

            $title = $nextSlaStatus === 'Breach' ? 'SLA complaint terlewati' : 'SLA complaint segera berakhir';
            $timeMessage = $nextSlaStatus === 'Breach'
                ? 'terlambat '.max(1, (int) ceil(abs($remainingMinutes) / 60)).' jam'
                : 'tersisa paling lama '.max(1, (int) ceil($remainingMinutes / 60)).' jam';
            $message = "Tiket {$ticket->ticket_no} {$timeMessage}. Tenggat: {$ticket->sla_deadline->format('d M Y, H:i')}.";

            $recipients = User::query()->where('role', 'vm')->where('active', true)->get();

            if ($ticket->vendor_id) {
                $recipients = $recipients->merge(
                    User::query()->where('role', '3pl')->where('vendor_id', $ticket->vendor_id)->where('active', true)->get()
                );
            }

            $creator = $ticket->creator()->where('role', 'cs')->where('active', true)->first();
            if ($creator) {
                $recipients->push($creator);
            }

            $recipients->unique('id')->each(
                fn (User $user) => $user->notify(new ComplaintNotification($title, $message, $ticket->id))
            );
        });
    }
}
