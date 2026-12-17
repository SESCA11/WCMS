<?php

namespace App\Services;

class VmComplaintExcelImportService extends VmComplaintCsvImportService
{
    public function preview(string $path): array
    {
        $temporaryPath = ExcelImportReader::toTemporaryDelimitedFile($path);
        try {
            return parent::preview($temporaryPath);
        } finally {
            @unlink($temporaryPath);
        }
    }
}
