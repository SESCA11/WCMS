<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Models\Evidence;
use App\Models\Handling;
use App\Services\ComplaintWorkflowService;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class ThreeplHandlingImportController extends Controller
{
    public const CSV_HEADERS = [
        'ticket_no', 'action', 'action_other', 'investigation', 'follow_up',
        'obstacle', 'evidence_url', 'evidence_title', 'evidence_description',
    ];
    public const HANDLING_HEADERS = [
        'ticket_no', 'action', 'action_other', 'investigation', 'handling_note', 'follow_up',
        'obstacle', 'evidence_url', 'evidence_title', 'evidence_description',
    ];
    public const SIMPLE_HEADERS = [
        'No. Tiket', 'Jenis Penanganan *', 'Masukkan Jenis Penanganan', 'Hasil Penanganan *', 'Upload Bukti Penanganan',
    ];
    private const SIMPLE_FIELDS = ['ticket_no', 'action', 'action_other', 'investigation', 'evidence_url'];

    private const MAX_ROWS = 500;

    public function preview(Request $request)
    {
        abort_unless($request->user()->role === '3pl' && $request->user()->vendor_id, 403);
        $input = $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls|extensions:xlsx,xls|max:5120',
            'selected_complaint_id' => 'nullable|integer',
        ]);
        $file = $input['excel_file'];
        $temporaryPath = \App\Services\ExcelImportReader::toTemporaryDelimitedFile($file->getRealPath());
        $stream = fopen($temporaryPath, 'r');
        if (! $stream) {
            @unlink($temporaryPath);
            throw ValidationException::withMessages(['excel_import' => 'File Excel tidak dapat dibaca.']);
        }

        $headers = fgetcsv($stream, 0, ',', '"', '');
        $headers = array_map(fn ($value) => $this->normalizeHeader($value), $headers ?: []);
        $simpleHeaders = $headers === self::SIMPLE_HEADERS;
        $legacyHeaders = $headers === self::CSV_HEADERS;
        if (! $simpleHeaders && $headers !== self::HANDLING_HEADERS && ! $legacyHeaders) {
            fclose($stream);
            @unlink($temporaryPath);
            throw ValidationException::withMessages([
                'excel_import' => 'Nama dan urutan header Excel harus sama persis dengan template terbaru: '.implode(',', self::SIMPLE_HEADERS).'.',
            ]);
        }

        $vendorId = (int) $request->user()->vendor_id;
        $selectedComplaintId = $input['selected_complaint_id'] ?? null;
        $selectedComplaint = $selectedComplaintId
            ? Complaint::query()->whereKey($selectedComplaintId)->where('vendor_id', $vendorId)
                ->whereHas('assignments', fn ($query) => $query->where('vendor_id', $vendorId))->first()
            : null;
        if ($selectedComplaintId && (! $selectedComplaint || ! $this->canUpdate($selectedComplaint))) {
            fclose($stream);
            @unlink($temporaryPath);
            throw ValidationException::withMessages(['selected_complaint_id' => 'Tiket pilihan tidak ditugaskan kepada vendor Anda atau sudah tidak dapat diperbarui.']);
        }
        $validRows = [];
        $errors = [];
        $seenTickets = [];
        $dataRows = 0;
        $rowNumber = 1;
        while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rowNumber++;
            if ($values === [null] || (count($values) === 1 && trim((string) $values[0]) === '')) continue;
            $dataRows++;
            if ($dataRows > self::MAX_ROWS) {
                $errors[] = ['row' => $rowNumber, 'ticket_no' => '', 'message' => 'File maksimal berisi 500 baris data.'];
                break;
            }
            if ($legacyHeaders && count($values) === count(self::CSV_HEADERS)) {
                array_splice($values, 4, 0, ['']);
            }
            $expectedColumnCount = $simpleHeaders ? count(self::SIMPLE_HEADERS) : count(self::HANDLING_HEADERS);
            if (count($values) !== $expectedColumnCount) {
                $errors[] = ['row' => $rowNumber, 'ticket_no' => '', 'message' => 'Jumlah kolom tidak sesuai header.'];
                continue;
            }

            $rowFields = $simpleHeaders ? self::SIMPLE_FIELDS : self::HANDLING_HEADERS;
            $data = array_replace(array_fill_keys(self::HANDLING_HEADERS, ''), array_map(fn ($value) => trim((string) $value), array_combine($rowFields, $values)));
            $ticketNo = trim((string) ($data['ticket_no'] ?? ''));
            if ($ticketNo === '') {
                $errors[] = ['row' => $rowNumber, 'ticket_no' => '', 'message' => 'ticket_no wajib diisi.'];
                continue;
            }
            if ($selectedComplaint && strcasecmp($ticketNo, (string) $selectedComplaint->ticket_no) !== 0) {
                $errors[] = ['row' => $rowNumber, 'ticket_no' => $ticketNo, 'message' => 'Template ini hanya dapat digunakan untuk tiket '.$selectedComplaint->ticket_no.'.'];
                continue;
            }
            $ticketKey = mb_strtolower($ticketNo);
            if (isset($seenTickets[$ticketKey])) {
                $errors[] = ['row' => $rowNumber, 'ticket_no' => $ticketNo, 'message' => 'Nomor tiket duplikat di dalam file.'];
                continue;
            }
            $seenTickets[$ticketKey] = true;

            $rowErrors = $this->validateRow($data);
            if ($rowErrors) {
                $errors[] = ['row' => $rowNumber, 'ticket_no' => $ticketNo, 'message' => implode(' ', $rowErrors)];
                continue;
            }

            $complaint = Complaint::query()->where('ticket_no', $ticketNo)
                ->where('vendor_id', $vendorId)
                ->whereHas('assignments', fn ($query) => $query->where('vendor_id', $vendorId))
                ->first();
            if (! $complaint) {
                $errors[] = ['row' => $rowNumber, 'ticket_no' => $ticketNo, 'message' => 'Tiket tidak ditemukan pada assignment vendor Anda.'];
                continue;
            }
            if (! $this->canUpdate($complaint)) {
                $errors[] = ['row' => $rowNumber, 'ticket_no' => $ticketNo, 'message' => 'Tiket sudah tidak memenuhi syarat untuk diperbarui.'];
                continue;
            }

            $validRows[] = [
                'complaint_id' => $complaint->id,
                'ticket_no' => $complaint->ticket_no,
                'data' => $data,
                'row' => $rowNumber,
            ];
        }
        fclose($stream);
        @unlink($temporaryPath);

        if ($dataRows === 0) $errors[] = ['row' => 0, 'ticket_no' => '', 'message' => 'File tidak berisi baris data.'];
        $token = bin2hex(random_bytes(24));
        $preview = [
            'user_id' => $request->user()->id,
            'rows' => $validRows,
            'errors' => $errors,
            'filename' => $file->getClientOriginalName(),
            'selected_ticket_no' => $selectedComplaint?->ticket_no,
            'selected_complaint_id' => $selectedComplaint?->id,
        ];
        $request->session()->put('threepl_handling_import.'.$token, $preview);

        return redirect()->route('3pl.handling.import.preview', $token);
    }

    public function show(Request $request, string $token)
    {
        abort_unless($request->user()->role === '3pl', 403);
        $preview = $request->session()->get('threepl_handling_import.'.$token);
        abort_unless($preview && (int) $preview['user_id'] === (int) $request->user()->id, 404);

        return view('complaints.3pl-import-preview', compact('preview', 'token'));
    }

    public function commit(Request $request, ComplaintWorkflowService $workflow)
    {
        abort_unless($request->user()->role === '3pl' && $request->user()->vendor_id, 403);
        $token = $request->validate(['preview_token' => 'required|string|size:48'])['preview_token'];
        $key = 'threepl_handling_import.'.$token;
        $preview = $request->session()->get($key);
        abort_unless($preview && (int) $preview['user_id'] === (int) $request->user()->id, 404);
        $request->session()->forget($key);

        $vendorId = (int) $request->user()->vendor_id;
        $errors = $preview['errors'];
        $succeeded = 0;
        foreach ($preview['rows'] as $row) {
            try {
                DB::transaction(function () use ($row, $workflow, $request, $vendorId): void {
                    $complaint = Complaint::query()->lockForUpdate()->where('vendor_id', $vendorId)
                        ->whereHas('assignments', fn ($query) => $query->where('vendor_id', $vendorId))
                        ->findOrFail($row['complaint_id']);
                    if (! $this->canUpdate($complaint)) {
                        throw ValidationException::withMessages(['status' => 'Tiket sudah tidak memenuhi syarat untuk diperbarui.']);
                    }

                    $data = $row['data'];
                    $data['input_method'] = 'excel';
                    $evidence = null;
                    if (filled($data['evidence_url'] ?? null)) {
                        $assignment = $complaint->assignments()->where('vendor_id', $vendorId)
                            ->orderByDesc('assigned_at')->orderByDesc('id')->firstOrFail();
                        $evidence = Evidence::create([
                            'complaint_id' => $complaint->id,
                            'assignment_id' => $assignment->id,
                            'user_id' => $request->user()->id,
                            'title' => filled($data['evidence_title'] ?? null) ? $data['evidence_title'] : 'Bukti penanganan 3PL',
                            'description' => $data['evidence_description'] ?? null,
                            'url' => $data['evidence_url'],
                        ]);
                        wcmsRecordEvidenceUpload($evidence);
                    }
                    $workflow->submit($complaint, $request->user(), $data);
                    if ($evidence) {
                        $evidence->update(['handling_id' => $complaint->handlings()->where('user_id', $request->user()->id)->orderByDesc('version')->value('id')]);
                    }
                });
                $succeeded++;
            } catch (Throwable $exception) {
                $message = $exception instanceof ValidationException
                    ? collect($exception->errors())->flatten()->implode(' ')
                    : 'Gagal menyimpan baris karena kesalahan database atau sistem.';
                if (! $exception instanceof ValidationException) {
                    Log::error('Threepl handling CSV row failed.', ['row' => $row['row'], 'ticket_no' => $row['ticket_no'], 'exception' => $exception]);
                }
                $errors[] = ['row' => $row['row'], 'ticket_no' => $row['ticket_no'], 'message' => $message];
            }
        }

        $result = [
            'succeeded' => $succeeded,
            'failed' => count($errors),
            'errors' => $errors,
            'filename' => $preview['filename'],
        ];

        return redirect()->route('3pl.monitoring')
            ->with('import_result', $result)
            ->with('ok', "$succeeded tiket berhasil diperbarui; ".count($errors).' baris gagal.');
    }

    private function normalizeHeader(mixed $value): string
    {
        return preg_replace('/^\xEF\xBB\xBF/', '', (string) $value) ?? (string) $value;
    }

    private function validateRow(array $data): array
    {
        $errors = [];
        foreach (['action', 'investigation'] as $field) {
            if (blank($data[$field] ?? null)) $errors[] = "$field wajib diisi.";
        }
        if (filled($data['action'] ?? null) && ! in_array($data['action'], Handling::actionOptions(), true)) {
            $errors[] = 'action tidak valid. Pilihan: '.implode(', ', Handling::actionOptions()).'.';
        }
        if (($data['action'] ?? null) === 'Lainnya' && blank($data['action_other'] ?? null)) {
            $errors[] = 'action_other wajib jika tindakan memilih Lainnya.';
        }
        foreach (['action_other' => 500, 'investigation' => 5000, 'handling_note' => 5000, 'follow_up' => 5000, 'obstacle' => 5000,
            'evidence_title' => 200, 'evidence_description' => 2000] as $field => $limit) {
            if (mb_strlen((string) ($data[$field] ?? '')) > $limit) $errors[] = "$field melebihi batas $limit karakter.";
        }
        if (filled($data['evidence_url'] ?? null)
            && (! filter_var($data['evidence_url'], FILTER_VALIDATE_URL)
                || ! in_array(strtolower((string) parse_url($data['evidence_url'], PHP_URL_SCHEME)), ['http', 'https'], true)
                || mb_strlen($data['evidence_url']) > 2048)) {
            $errors[] = 'evidence_url harus berupa URL HTTP/HTTPS yang valid (maksimal 2048 karakter).';
        }

        return $errors;
    }

    private function canUpdate(Complaint $complaint): bool
    {
        return in_array($complaint->status, ['Dalam Penanganan', 'Perlu Revisi', 'Revisi Penanganan'], true)
            && in_array($complaint->threepl_status, [null, 'Baru', 'Baru Ditugaskan', 'Tugas Diterima', 'Menunggu Penanganan', 'Sedang Ditangani', 'Perlu Revisi', 'Perlu Perbaikan'], true);
    }

    public static function configureActionDropdown(Spreadsheet $spreadsheet, Worksheet $sheet, string $column, int $firstRow = 2, int $lastRow = 501, string $otherColumn = 'C'): void
    {
        $options = array_values(array_filter(Handling::actionOptions(), fn (string $option): bool => $option !== 'Lainnya'));
        $options[] = 'Lainnya';

        $listSheet = $spreadsheet->createSheet();
        $listSheet->setTitle('Pilihan Jenis');
        $listSheet->setCellValue('A1', 'Jenis Penanganan');
        foreach ($options as $index => $option) {
            $listSheet->setCellValueExplicit('A'.($index + 2), $option, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        $lastOptionRow = count($options) + 1;
        $spreadsheet->addNamedRange(new NamedRange('JenisPenanganan3PL', $listSheet, '$A$2:$A$'.$lastOptionRow));
        $listSheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        for ($row = $firstRow; $row <= $lastRow; $row++) {
            $validation = $sheet->getCell($column.$row)->getDataValidation();
            $validation->setType(DataValidation::TYPE_LIST);
            $validation->setErrorStyle(DataValidation::STYLE_STOP);
            $validation->setAllowBlank(false);
            $validation->setShowInputMessage(true);
            $validation->setPromptTitle('Jenis Penanganan');
            $validation->setPrompt('Pilih jenis penanganan dari daftar.');
            $validation->setShowErrorMessage(true);
            $validation->setErrorTitle('Pilihan tidak tersedia');
            $validation->setError('Pilih salah satu jenis penanganan yang tersedia.');
            $validation->setFormula1('=JenisPenanganan3PL');

            $otherValidation = $sheet->getCell($otherColumn.$row)->getDataValidation();
            $otherValidation->setType(DataValidation::TYPE_CUSTOM);
            $otherValidation->setErrorStyle(DataValidation::STYLE_STOP);
            $otherValidation->setAllowBlank(false);
            $otherValidation->setShowErrorMessage(true);
            $otherValidation->setErrorTitle('Jenis penanganan lainnya wajib diisi');
            $otherValidation->setError('Isi kolom Masukkan Jenis Penanganan jika memilih Lainnya.');
            $otherValidation->setFormula1('=OR($'.$column.$row.'<>"Lainnya",$'.$otherColumn.$row.'<>"")');
        }
    }
}
