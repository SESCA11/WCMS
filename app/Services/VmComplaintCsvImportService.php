<?php

namespace App\Services;

use App\Models\City;
use App\Models\Complaint;
use App\Models\Vendor;
use Illuminate\Validation\ValidationException;

class VmComplaintCsvImportService
{
    public const HEADER_FIELDS = [
        'No. Resi Wahana *' => 'waybill_no',
        'No. Resi 3PL *' => 'third_party_waybill',
        'Nama 3PL *' => 'recommended_vendor_name',
        'Alamat / Lokasi Keluhan' => 'complaint_location',
        'Deskripsi / Keluhan' => 'description',
    ];

    private const UPDATE_FIELDS = ['waybill_no', 'third_party_waybill', 'recommended_vendor_id', 'complaint_location', 'category', 'description'];

    public static function headers(): array
    {
        return array_keys(self::HEADER_FIELDS);
    }

    public function preview(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['Excel' => 'File Excel tidak dapat dibaca.']);
        }

        try {
            try {
                $delimiter = ComplaintCsvFormat::delimiter($path);
            } catch (\RuntimeException $exception) {
                throw ValidationException::withMessages(['Excel' => $exception->getMessage()]);
            }
            rewind($handle);
            $rawHeaders = fgetcsv($handle, 0, $delimiter, '"', '');
            if ($rawHeaders === false || $rawHeaders === [null]) {
                throw ValidationException::withMessages(['Excel' => 'File Excel kosong atau tidak memiliki header.']);
            }

            $headers = array_map(static fn ($header) => ComplaintCsvFormat::normalizeHeader((string) $header), $rawHeaders);
            if (count(array_unique($headers)) !== count($headers)) {
                throw ValidationException::withMessages(['Excel' => 'Header Excel memiliki nama kolom duplikat setelah normalisasi. Periksa header dan unggah kembali.']);
            }

            $fieldMap = [];
            foreach (self::HEADER_FIELDS as $label => $field) {
                $fieldMap[ComplaintCsvFormat::normalizeHeader($label)] = $field;
            }
            $fieldMap[ComplaintCsvFormat::normalizeHeader('No. Resi Wahana')] = 'waybill_no';
            $fieldMap[ComplaintCsvFormat::normalizeHeader('Kota / Alamat Keluhan')] = 'complaint_location';
            $fieldMap[ComplaintCsvFormat::normalizeHeader('Keluhan / Deskripsi')] = 'description';
            // Optional for backward-compatible templates; new files may carry
            // the VM complaint type explicitly.
            $fieldMap[ComplaintCsvFormat::normalizeHeader('Jenis Komplain')] = 'category';
            $fieldMap[ComplaintCsvFormat::normalizeHeader('Jenis Keluhan')] = 'category';
            $ticketAliases = [ComplaintCsvFormat::normalizeHeader('No. Tiket'), ComplaintCsvFormat::normalizeHeader('No. Tiket (opsional)')];
            $allowed = array_merge(array_keys($fieldMap), $ticketAliases);
            if (array_diff($headers, $allowed)) {
                throw ValidationException::withMessages(['Excel' => 'Header Excel tidak dikenali. Unduh template terbaru dan periksa nama kolom.']);
            }

            $indexes = array_flip($headers);
            $ticketHeader = current(array_intersect($ticketAliases, $headers)) ?: null;
            $legacyMode = in_array(ComplaintCsvFormat::normalizeHeader('Kota / Alamat Keluhan'), $headers, true)
                || in_array(ComplaintCsvFormat::normalizeHeader('Alamat / Lokasi Keluhan'), $headers, true)
                || in_array(ComplaintCsvFormat::normalizeHeader('Keluhan / Deskripsi'), $headers, true)
                || in_array(ComplaintCsvFormat::normalizeHeader('Deskripsi / Keluhan'), $headers, true);
            $requiredFields = $legacyMode
                ? ['waybill_no', 'third_party_waybill', 'complaint_location', 'description']
                : array_values(self::HEADER_FIELDS);
            $availableFields = array_values(array_intersect_key($fieldMap, array_flip($headers)));
            $missingFields = array_diff($requiredFields, $availableFields);
            if ($missingFields) {
                $labels = ['waybill_no' => 'No. Resi Wahana', 'third_party_waybill' => 'No. Resi 3PL', 'complaint_location' => 'Alamat / Lokasi Keluhan', 'description' => 'Deskripsi / Keluhan'];
                $missingLabels = array_map(static fn ($field) => $labels[$field] ?? $field, $missingFields);
                throw ValidationException::withMessages(['Excel' => 'Kolom header wajib tidak ditemukan: '.implode(', ', $missingLabels).'.']);
            }

            $fieldIndexes = [];
            foreach ($indexes as $header => $index) {
                if (isset($fieldMap[$header])) $fieldIndexes[$fieldMap[$header]] = $index;
            }

            $rows = [];
            $lineNumber = 1;
            while (($record = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                if ($record === [null] || (count($record) === 1 && trim((string) $record[0]) === '')) continue;
                $lineNumber++;
                $values = array_fill_keys(['ticket_no', ...array_values(self::HEADER_FIELDS), 'category'], '');
                if ($ticketHeader !== null) $values['ticket_no'] = trim((string) ($record[$indexes[$ticketHeader]] ?? ''));
                foreach ($fieldIndexes as $field => $index) $values[$field] = trim((string) ($record[$index] ?? ''));
                if ($values['category'] !== '') {
                    $values['category'] = \App\Services\ComplaintIdentityService::canonicalCategory($values['category']);
                    if (!in_array($values['category'], Complaint::COMPLAINT_TYPES, true)) {
                        $rowCategoryError = 'Jenis Keluhan tidak dikenal.';
                    }
                }
                $vendor = Vendor::query()->where('active', true)->where(function ($query) use ($values): void {
                    $query->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($values['recommended_vendor_name']), 'UTF-8')])
                        ->orWhereRaw('LOWER(TRIM(code)) = ?', [mb_strtolower(trim($values['recommended_vendor_name']), 'UTF-8')]);
                })->first();
                if (!$legacyMode && ($values['recommended_vendor_name'] === '' || ! $vendor)) $rowVendorError = 'Nama 3PL wajib diisi dengan pilihan yang tersedia pada template.';
                elseif ($vendor) $values['recommended_vendor_id'] = $vendor->id;
                if ($values['complaint_location'] !== '') $values['complaint_location'] = City::canonicalName($values['complaint_location']) ?? $values['complaint_location'];

                $row = [
                    'row_number' => $lineNumber,
                    'values' => $values,
                    'complaint_id' => null,
                    'matched_ticket_no' => null,
                    'update_fields' => [],
                    'status' => 'invalid',
                    'valid' => false,
                    'errors' => [],
                ];
                if (count($record) !== count($headers)) $row['errors'][] = 'Jumlah kolom pada baris ini tidak sesuai dengan header Excel.';
                if (isset($rowVendorError)) { $row['errors'][] = $rowVendorError; unset($rowVendorError); }
                if (isset($rowCategoryError)) { $row['errors'][] = $rowCategoryError; unset($rowCategoryError); }
                if (mb_strlen($values['ticket_no']) > 100) $row['errors'][] = 'No. Tiket maksimal 100 karakter.';
                $fieldLabels = array_flip(self::HEADER_FIELDS);
                foreach (['waybill_no' => 100, 'third_party_waybill' => 100, 'complaint_location' => 150, 'description' => 5000] as $field => $max) {
                    if (mb_strlen($values[$field]) > $max) $row['errors'][] = 'Kolom '.($fieldLabels[$field] ?? $field).' maksimal '.$max.' karakter.';
                }
                if ($row['errors']) {
                    $rows[] = $row;
                    continue;
                }

                $complaint = $this->findExistingComplaint($values['ticket_no'], $values['waybill_no'], $row['errors']);
                if ($values['ticket_no'] !== '' && !$complaint && !$row['errors']) $row['errors'][] = 'No. Tiket tidak ditemukan.';
                if ($values['ticket_no'] !== '' && $complaint && filled($complaint->waybill_no) && $values['waybill_no'] !== '' && $this->normalize($complaint->waybill_no) !== $this->normalize($values['waybill_no'])) {
                    $row['errors'][] = 'No. Resi Wahana tidak sesuai dengan No. Tiket yang ditemukan.';
                }

                if (!$row['errors'] && $values['waybill_no'] === '') $row['errors'][] = 'No. Resi Wahana wajib diisi.';
                if (!$row['errors'] && $values['third_party_waybill'] === '') $row['errors'][] = 'No. Resi 3PL wajib diisi.';
                if (!$row['errors'] && $values['complaint_location'] === '' && !$complaint) $row['errors'][] = 'Alamat / Lokasi Keluhan wajib diisi untuk tiket baru.';
                if (!$row['errors'] && $complaint) {
                    if (!wcmsCanEditComplaint($complaint, auth()->user())) {
                        $row['errors'][] = 'Tiket '.$complaint->ticket_no.' tidak dapat diedit VM pada status database "'.$complaint->status.'". Tiket harus berada pada tahap yang masih dapat diedit VM dan belum ditugaskan.';
                    } elseif ($complaint->missingInitialData() === []) {
                        $row['status'] = 'complete';
                        $row['matched_ticket_no'] = $complaint->ticket_no;
                        $row['errors'][] = 'Tiket sudah lengkap dan tidak perlu diimpor ulang.';
                    } else {
                        foreach (self::UPDATE_FIELDS as $field) {
                            if (blank($complaint->{$field}) && filled($values[$field])) $row['update_fields'][] = $field;
                        }
                        if ($row['update_fields'] === []) {
                            $row['errors'][] = 'Tiket masih membutuhkan pelengkapan, tetapi Excel ini tidak berisi nilai untuk kolom yang masih kosong.';
                        } else {
                            $row['status'] = 'completion';
                            $row['valid'] = true;
                            $row['complaint_id'] = $complaint->id;
                            $row['matched_ticket_no'] = $complaint->ticket_no;
                        }
                    }
                } elseif (!$row['errors']) {
                    if ($values['description'] === '') $row['errors'][] = 'Deskripsi / Keluhan wajib diisi.';
                    if (!$row['errors']) {
                        $row['status'] = 'valid';
                        $row['valid'] = true;
                        $row['update_fields'] = self::UPDATE_FIELDS;
                    }
                }
                if ($row['errors'] && !in_array($row['status'], ['complete'], true)) $row['status'] = 'invalid';
                $rows[] = $row;
                if (count($rows) > 500) throw ValidationException::withMessages(['Excel' => 'File maksimal berisi 500 baris data per impor.']);
            }

            if ($rows === []) throw ValidationException::withMessages(['Excel' => 'File Excel tidak berisi baris data untuk diperiksa.']);

            $seenTickets = [];
            foreach ($rows as &$row) {
                $ticketKey = $this->normalize($row['values']['ticket_no']);
                $duplicate = ($ticketKey !== '' && isset($seenTickets[$ticketKey]));
                if ($duplicate) {
                    $row['status'] = 'duplicate';
                    $row['valid'] = false;
                    $row['errors'][] = 'Baris duplikat: No. Tiket muncul lebih dari sekali dalam file Excel.';
                    $row['complaint_id'] = null;
                }
                if ($ticketKey !== '') $seenTickets[$ticketKey] = true;
            }
            unset($row);

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function findExistingComplaint(string $ticketNo, string $waybillNo, array &$errors): ?Complaint
    {
        $complaint = null;
        if ($ticketNo !== '') {
            $byTicket = Complaint::query()->where('ticket_no', $ticketNo)->first();
            if (!$byTicket) return null;
            if ($complaint && $complaint->id !== $byTicket->id) {
                $errors[] = 'No. Tiket dan No. Resi Wahana mengarah ke tiket yang berbeda.';
                return null;
            }
            $complaint ??= $byTicket;
        }
        return $complaint;
    }

    private function normalize(?string $value): string
    {
        return mb_strtolower(trim((string) $value), 'UTF-8');
    }
}

