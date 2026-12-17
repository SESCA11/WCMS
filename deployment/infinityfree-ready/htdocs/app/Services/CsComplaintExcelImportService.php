<?php

namespace App\Services;

class CsComplaintExcelImportService extends CsComplaintCsvImportService
{
    public function preview(string $path, ?int &$ignoredBlankRows = null): array
    {
        $temporaryPath = ExcelImportReader::toTemporaryDelimitedFile($path);
        try {
            return parent::preview($temporaryPath, $ignoredBlankRows);
        } finally {
            @unlink($temporaryPath);
        }
    }
}
