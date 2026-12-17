<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;

final class ExcelImportReader
{
    /**
     * Read the first worksheet with PhpSpreadsheet and return normalized cell
     * text. The temporary delimited file keeps the existing role validators in
     * one place while ensuring XLSX cell formatting is honored (notably text
     * waybills with leading zeroes).
     */
    public static function toTemporaryDelimitedFile(string $path): string
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(false);
            // PhpSpreadsheet may emit this warning for legacy VML comments
            // without the x namespace. That VML part is optional and can be
            // ignored; keep styles enabled so date cells retain their format.
            set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
                return str_contains($message, 'SimpleXMLElement::xpath(): Undefined namespace prefix');
            });
            try {
                $spreadsheet = $reader->load($path);
            } finally {
                restore_error_handler();
            }
            $sheet = $spreadsheet->getSheet(0);
            $lastRow = 0;
            $lastColumn = 0;
            foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
                $cell = $sheet->getCell($coordinate);
                $value = $cell->getValue();
                if ($value === null || (is_string($value) && trim($value) === '')) continue;
                [$columnAddress, $row] = Coordinate::coordinateFromString($coordinate);
                $lastRow = max($lastRow, (int) $row);
                $lastColumn = max($lastColumn, Coordinate::columnIndexFromString($columnAddress));
            }
            if ($lastRow < 1 || $lastColumn < 1) {
                throw ValidationException::withMessages(['excel' => 'File Excel kosong atau tidak memiliki header.']);
            }

            $temporaryPath = tempnam(sys_get_temp_dir(), 'wcms-excel-');
            if ($temporaryPath === false) {
                throw ValidationException::withMessages(['excel' => 'File Excel tidak dapat diproses.']);
            }
            $handle = fopen($temporaryPath, 'w+b');
            if ($handle === false) {
                @unlink($temporaryPath);
                throw ValidationException::withMessages(['excel' => 'File Excel tidak dapat diproses.']);
            }

            for ($row = 1; $row <= $lastRow; $row++) {
                $values = [];
                for ($column = 1; $column <= $lastColumn; $column++) {
                    $cell = $sheet->getCell([$column, $row]);
                    if (Date::isDateTime($cell) && is_numeric($cell->getValue())) {
                        $value = Date::excelToDateTimeObject((float) $cell->getValue())->format('Y-m-d');
                    } else {
                        $value = $cell->getDataType() === \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_FORMULA
                            ? (string) $cell->getValue()
                            : $cell->getFormattedValue();
                    }
                    $values[] = trim((string) $value);
                }
                fputcsv($handle, $values, ',', '"', '');
            }
            fclose($handle);
            $spreadsheet->disconnectWorksheets();

            return $temporaryPath;
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['excel' => 'File Excel tidak dapat dibaca. Pastikan file .xlsx atau .xls valid dan tidak rusak.']);
        }
    }
}
