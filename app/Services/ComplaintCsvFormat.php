<?php

namespace App\Services;

final class ComplaintCsvFormat
{
    public const CS_HEADER_FIELDS = [
        'No. Resi Wahana *' => 'waybill_no',
        'No. Resi 3PL *' => 'third_party_waybill',
        'Nama 3PL *' => 'recommended_vendor_name',
        'Nama Agen *' => 'agent_name',
        'ID Agen *' => 'agent_id',
        'Kota Asal Agen *' => 'agent_city',
        'Tujuan Pengiriman *' => 'destination',
        'Tanggal Resi Dibuat *' => 'waybill_date',
        'PIC *' => 'pic',
        'Status Terakhir *' => 'last_status',
        'Keluhan *' => 'description',
    ];

    public const CS_REQUIRED_FIELDS = [
        'waybill_no', 'third_party_waybill', 'recommended_vendor_name', 'agent_name', 'agent_id', 'agent_city', 'destination', 'waybill_date', 'pic',
        'last_status', 'description',
    ];

    public static function csHeaders(): array
    {
        return array_keys(self::CS_HEADER_FIELDS);
    }

    public static function normalizeHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
        $header = trim($header);
        if (strlen($header) >= 2 && $header[0] === '"' && $header[strlen($header) - 1] === '"') {
            $header = str_replace('""', '"', substr($header, 1, -1));
        }
        $header = preg_replace('/\s+/u', ' ', trim($header)) ?? trim($header);
        $header = rtrim($header, " \t\n\r\0\x0B*");

        return mb_strtolower(trim($header), 'UTF-8');
    }

    public static function delimiter(string $path): string
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException('File CSV tidak dapat dibaca.');
        }

        try {
            $line = '';
            while (($candidate = fgets($handle)) !== false) {
                if (trim($candidate) !== '') {
                    $line = $candidate;
                    break;
                }
            }
        } finally {
            fclose($handle);
        }

        if ($line === '') {
            throw new \RuntimeException('File CSV kosong atau tidak memiliki header.');
        }

        $line = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
        $bestDelimiter = ',';
        $bestCount = 1;
        foreach ([',', ';', "\t"] as $delimiter) {
            $columns = str_getcsv(rtrim($line, "\r\n"), $delimiter, '"', '');
            if (count($columns) > $bestCount) {
                $bestDelimiter = $delimiter;
                $bestCount = count($columns);
            }
        }

        if ($bestCount < 2) {
            throw new \RuntimeException('Pemisah CSV tidak dikenali. Gunakan koma, titik koma, atau tab.');
        }

        return $bestDelimiter;
    }
}
