<?php

namespace App\Services;

use Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;

final class SpreadsheetRows
{
    public function rows(UploadedFile $file): Generator
    {
        $type = strtolower($file->getClientOriginalExtension());
        if ($type === 'csv') {
            yield from $this->csvRows($file->getPathname());

            return;
        }

        $readerType = match ($type) {
            'xlsx' => IOFactory::READER_XLSX,
            'xls' => IOFactory::READER_XLS,
            default => null,
        };
        if (! $readerType) {
            throw ValidationException::withMessages(['file' => 'File format not supported. Please upload a .csv or .xlsx file.']);
        }

        try {
            $spreadsheet = IOFactory::createReader($readerType)->setReadDataOnly(true)
                ->setReadEmptyCells(false)->load($file->getPathname());
        } catch (ReaderException) {
            throw ValidationException::withMessages(['file' => 'Could not read the spreadsheet.']);
        }

        try {
            $headers = [];
            foreach ($spreadsheet->getActiveSheet()->getRowIterator() as $line) {
                $row = [];
                $cells = $line->getCellIterator();
                $cells->setIterateOnlyExistingCells(true);
                foreach ($cells as $cell) {
                    $value = $cell->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell->getValue();
                    $label = trim((string) $value);
                    $column = $cell->getColumn();
                    if ($line->getRowIndex() === 1) {
                        $headers[$column] = $label;
                    } elseif (! empty($headers[$column])) {
                        $row[$headers[$column]] = $label;
                    }
                }
                if (array_filter($row) !== []) {
                    yield $row;
                }
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function csvRows(string $path): Generator
    {
        $file = fopen($path, 'rb');
        if ($file === false) {
            throw ValidationException::withMessages(['file' => 'Could not read the spreadsheet.']);
        }
        try {
            $headers = fgetcsv($file, escape: '');
            if ($headers === false) {
                return;
            }

            $headers[0] = preg_replace('/\A\xEF\xBB\xBF/', '', $headers[0] ?? '');
            while (($columns = fgetcsv($file, escape: '')) !== false) {
                if ($columns === [null]) {
                    continue;
                }
                $row = [];
                foreach ($headers as $index => $header) {
                    if ($header !== null && trim($header) !== '') {
                        $row[trim($header)] = trim($columns[$index] ?? '');
                    }
                }
                if (! mb_check_encoding($row, 'UTF-8')) {
                    throw ValidationException::withMessages(['file' => 'CSV files must be UTF-8 encoded.']);
                }
                yield $row;
            }
        } finally {
            fclose($file);
        }
    }
}
