<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Writer\Xls;

final class ExcelFixture
{
    public static function upload(string $filename, array $rows, bool $withLegacyComment = false, int $formatThroughRow = 0): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($rows as $rowIndex => $row) {
            foreach (array_values($row) as $columnIndex => $value) {
                $coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 1);
                if ($value instanceof \DateTimeInterface) {
                    $sheet->setCellValue($coordinate, $value);
                    $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                } else {
                    $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
                    $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode('@');
                }
            }
        }
        for ($row = count($rows) + 1; $row <= $formatThroughRow; $row++) {
            for ($column = 1; $column <= count($rows[0] ?? []); $column++) {
                $sheet->getStyle(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column).$row)->getNumberFormat()->setFormatCode('@');
            }
        }
        if ($withLegacyComment) $sheet->getComment('A1')->getText()->createTextRun('Legacy Excel comment');

        $temporaryPath = tempnam(sys_get_temp_dir(), 'wcms-test-xlsx-');
        (new Xlsx($spreadsheet))->save($temporaryPath);
        $contents = file_get_contents($temporaryPath);
        @unlink($temporaryPath);
        $spreadsheet->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent($filename, $contents);
    }

    public static function uploadXls(string $filename, array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($rows as $rowIndex => $row) {
            foreach (array_values($row) as $columnIndex => $value) {
                $coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 1);
                $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
                $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode('@');
            }
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'wcms-test-xls-');
        (new Xls($spreadsheet))->save($temporaryPath);
        $contents = file_get_contents($temporaryPath);
        @unlink($temporaryPath);
        $spreadsheet->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent($filename, $contents);
    }
}
