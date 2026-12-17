<?php

namespace App\Services;

use App\Models\Complaint;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TicketNumberGenerator
{
    public function next(?string $source = null): string
    {
        $source = $this->normalizeSource($source);
        $prefix = 'WCM-'.$source.'-';

        $number = DB::transaction(function () use ($source, $prefix): int {
            // The source is the sequence key. Keeping one locked row per
            // source prevents duplicate numbers during concurrent intake.
            $sequence = DB::table('ticket_number_sequences')->where('period', $source)->lockForUpdate()->first();
            if ($sequence === null) {
                DB::table('ticket_number_sequences')->insertOrIgnore([
                    'period' => $source,
                    'last_number' => $this->latestExistingNumber($source),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $sequence = DB::table('ticket_number_sequences')->where('period', $source)->lockForUpdate()->first();
            }
            if ($sequence === null) {
                throw new \RuntimeException('Urutan nomor tiket gagal dikunci.');
            }

            // The complaints table is authoritative. This deliberately
            // replaces stale sequence values, including a stale high value
            // left behind after all tickets for this source were deleted.
            $latest = $this->latestExistingNumber($source);
            $next = $latest + 1;
            DB::table('ticket_number_sequences')->where('period', $source)->update([
                'last_number' => $latest,
                'updated_at' => now(),
            ]);

            return $next;
        });

        return $prefix.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
    }

    private function normalizeSource(?string $source): string
    {
        // A source is explicit in every real intake path. Keep VM as the
        // legacy CLI/test fallback when this low-level helper is called
        // without an authenticated request context.
        $source = strtoupper(trim((string) ($source ?: (auth()->user()?->role ?? 'VM'))));

        return match ($source) {
            'CS', 'VM', '3PL' => $source,
            default => throw new InvalidArgumentException('Sumber tiket harus CS, VM, atau 3PL.'),
        };
    }

    private function latestExistingNumber(string $source): int
    {
        $max = 0;
        Complaint::query()
            ->where('source', $source)
            ->pluck('ticket_no')
            ->each(function (string $ticketNo) use (&$max, $source): void {
                if (preg_match('/^(?:WCM-)?'.preg_quote($source, '/').'-(\d+)$/', $ticketNo, $matches) === 1) {
                    $suffix = $matches[1];
                    $max = max($max, (int) $suffix);
                }
            });

        return $max;
    }
}
