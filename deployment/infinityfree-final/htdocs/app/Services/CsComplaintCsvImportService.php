<?php

namespace App\Services;

use App\Models\Complaint;
use App\Models\Vendor;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class CsComplaintCsvImportService
{
    private int $ignoredBlankRows = 0;

    public function preview(string $path, ?int &$ignoredBlankRows = null): array
    {
        $this->ignoredBlankRows = 0;
        try {
            $delimiter = ComplaintCsvFormat::delimiter($path);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['Excel' => $exception->getMessage()]);
        }

        $handle = fopen($path, 'r');
        if ($handle === false) throw ValidationException::withMessages(['Excel' => 'File Excel tidak dapat dibaca.']);
        try {
            $rawHeaders = fgetcsv($handle, 0, $delimiter, '"', '');
            if (!$rawHeaders) throw ValidationException::withMessages(['Excel' => 'File Excel tidak memiliki header.']);
            $normalizedHeaders = array_map(fn ($header) => ComplaintCsvFormat::normalizeHeader((string) $header), $rawHeaders);
            if (count(array_unique($normalizedHeaders)) !== count($normalizedHeaders)) throw ValidationException::withMessages(['Excel' => 'Header Excel memiliki nama kolom duplikat setelah normalisasi.']);

            $headerMap = [];
            foreach (ComplaintCsvFormat::CS_HEADER_FIELDS as $label => $field) $headerMap[ComplaintCsvFormat::normalizeHeader($label)] = $field;
            $missing = array_diff(array_keys($headerMap), $normalizedHeaders);
            $unknown = array_diff($normalizedHeaders, array_keys($headerMap));
            if ($missing || $unknown) throw ValidationException::withMessages(['Excel' => 'Header Excel tidak sesuai template. Unduh template terbaru dan periksa kembali nama kolom.']);

            $rows = [];
            $activeVendors = Vendor::query()->where('active', true)->get(['id', 'name', 'code']);
            $line = 1;
            while (($record = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                $line++;
                if ($this->isBlankRow($record)) {
                    $this->ignoredBlankRows++;
                    continue;
                }
                if (count($rows) >= 500) throw ValidationException::withMessages(['Excel' => 'File maksimal berisi 500 baris data per impor.']);
                $values = array_fill_keys(array_values(ComplaintCsvFormat::CS_HEADER_FIELDS), '');
                foreach ($normalizedHeaders as $index => $header) {
                    if (isset($headerMap[$header])) {
                        $value = trim((string) ($record[$index] ?? ''));
                        $values[$headerMap[$header]] = $value === '-' ? '' : $value;
                    }
                }
                $errors = [];
                if (count($record) !== count($normalizedHeaders)) $errors[] = 'Jumlah kolom pada baris ini tidak sesuai dengan header Excel.';
                foreach (ComplaintCsvFormat::CS_REQUIRED_FIELDS as $field) if ($values[$field] === '') $errors[] = (array_search($field, ComplaintCsvFormat::CS_HEADER_FIELDS, true) ?: $field).' wajib diisi.';
                $fieldLabels = array_flip(ComplaintCsvFormat::CS_HEADER_FIELDS);
                foreach (['waybill_no' => 100, 'third_party_waybill' => 100, 'recommended_vendor_name' => 150, 'agent_name' => 150, 'agent_id' => 100, 'agent_city' => 150, 'destination' => 150, 'pic' => 150, 'last_status' => 150, 'description' => 5000] as $field => $limit) {
                    if (mb_strlen($values[$field]) > $limit) $errors[] = 'Kolom '.($fieldLabels[$field] ?? $field).' maksimal '.$limit.' karakter.';
                }
                $vendorName = $this->normalizeIdentity($values['recommended_vendor_name']);
                $vendorMatches = $activeVendors->filter(fn (Vendor $vendor) =>
                    $this->normalizeIdentity($vendor->name) === $vendorName
                    || $this->normalizeIdentity($vendor->code) === $vendorName
                );
                if ($values['recommended_vendor_name'] !== '') {
                    if ($vendorMatches->count() === 1) $values['recommended_vendor_id'] = $vendorMatches->first()->id;
                    elseif ($vendorMatches->count() > 1) $errors[] = 'Nama 3PL cocok dengan lebih dari satu akun aktif. Gunakan nama yang unik.';
                    else $errors[] = 'Nama 3PL "'.$values['recommended_vendor_name'].'" tidak ditemukan atau tidak aktif di Master Data 3PL.';
                }
                $date = $values['waybill_date'];
                $parsedDate = \DateTimeImmutable::createFromFormat('!d/m/Y', $date)
                    ?: \DateTimeImmutable::createFromFormat('!Y-m-d', $date)
                    ?: \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date);
                $excelSerial = str_contains($date, ' ');
                if (!$parsedDate && is_numeric($date) && (float) $date >= 1) {
                    try {
                        $parsedDate = ExcelDate::excelToDateTimeObject((float) $date);
                        $excelSerial = true;
                    } catch (\Throwable) {
                        $parsedDate = null;
                    }
                }
                if (!$parsedDate || (!$excelSerial && $parsedDate->format('d/m/Y') !== $date && $parsedDate->format('Y-m-d') !== $date)) $errors[] = 'Tanggal Resi Dibuat harus menggunakan format dd/mm/yyyy atau yyyy-mm-dd.';
                else $values['waybill_date'] = $parsedDate->format('Y-m-d');
                $rows[] = ['row_number' => $line, 'values' => $values, 'valid' => $errors === [], 'errors' => array_values(array_unique($errors))];
            }
            if ($rows === []) throw ValidationException::withMessages(['Excel' => 'File Excel tidak berisi baris data untuk diperiksa.']);
            $ignoredBlankRows = $this->ignoredBlankRows;
            return $rows;
        } finally {
            fclose($handle);
        }
    }

    public function ignoredBlankRows(): int
    {
        return $this->ignoredBlankRows;
    }

    private function isBlankRow(array $record): bool
    {
        foreach ($record as $value) {
            $value = trim((string) $value);
            if ($value !== '' && $value !== '-') return false;
        }

        return true;
    }

    private function normalizeIdentity(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);

        return mb_strtolower($value, 'UTF-8');
    }
}

