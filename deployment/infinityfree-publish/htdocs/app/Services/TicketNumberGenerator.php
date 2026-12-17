<?php

namespace App\Services;

use App\Models\Complaint;
use Illuminate\Support\Facades\DB;

class TicketNumberGenerator
{
    public function next(?string $source = null): string
    {
        $source = strtoupper(trim((string) ($source ?: (auth()->user()?->role ?? 'VM'))));
        $source = match ($source) {
            'CS' => 'CS',
            '3PL' => '3PL',
            default => 'VM',
        };
        $period = $source;
        $prefix = 'WCM-'.$source.'-';

        $number = DB::transaction(function () use ($period, $prefix): int {
            $sequence = DB::table('ticket_number_sequences')->where('period', $period)->lockForUpdate()->first();
            if ($sequence === null) {
                DB::table('ticket_number_sequences')->insertOrIgnore([
                    'period' => $period,
                    'last_number' => $this->latestExistingNumber($prefix),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $sequence = DB::table('ticket_number_sequences')->where('period', $period)->lockForUpdate()->first();
            }
            if ($sequence === null) {
                throw new \RuntimeException('Urutan nomor tiket gagal dikunci.');
            }

            $next = (int) $sequence->last_number + 1;
            DB::table('ticket_number_sequences')->where('period', $period)->update([
                'last_number' => $next,
                'updated_at' => now(),
            ]);

            return $next;
        });

        return $prefix.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }

    private function latestExistingNumber(string $prefix): int
    {
        $max = 0;
        Complaint::query()->where('ticket_no', 'like', $prefix.'%')->pluck('ticket_no')->each(function (string $ticketNo) use (&$max, $prefix): void {
            $suffix = substr($ticketNo, strlen($prefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $max = max($max, (int) $suffix);
            }
        });

        return $max;
    }
}
