<?php

declare(strict_types=1);

namespace FirmFlow;

use Generator;
use SimpleXMLElement;
use ZipArchive;

final class SpreadsheetRows
{
    private const MAX_XML_BYTES = 32 * 1024 * 1024;

    public function read(string $path, string $extension): Generator
    {
        if ($extension === 'csv') {
            yield from $this->csv($path);
        } elseif ($extension === 'xlsx') {
            yield from $this->xlsx($path);
        } elseif ($extension === 'xls') {
            $headers = [];
            foreach ((new XlsWorkbook())->rows($path) as $number => $cells) {
                if ($number === 0) {
                    $headers = $cells;
                    continue;
                }
                $row = $this->row($headers, $cells);
                if (array_filter($row) !== []) {
                    yield $row;
                }
            }
        } else {
            throw new InvalidFields(['file' => 'File format not supported. Please upload a .csv, .xlsx or .xls file.']);
        }
    }

    private function csv(string $path): Generator
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new InvalidFields(['file' => 'Could not read the spreadsheet.']);
        }
        try {
            $headers = fgetcsv($stream, escape: '');
            if ($headers === false) {
                return;
            }
            $headers[0] = preg_replace('/\A\xEF\xBB\xBF/', '', $headers[0] ?? '');
            while (($cells = fgetcsv($stream, escape: '')) !== false) {
                if ($cells !== [null]) {
                    yield $this->row($headers, $cells);
                }
            }
        } finally {
            fclose($stream);
        }
    }

    private function xlsx(string $path): Generator
    {
        $archive = new ZipArchive();
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidFields(['file' => 'Could not read the spreadsheet.']);
        }

        try {
            $workbook = $this->entry($archive, 'xl/workbook.xml');
            $relationships = $this->entry($archive, 'xl/_rels/workbook.xml.rels');
            $activeTab = (int) ($workbook->bookViews->workbookView['activeTab'] ?? 0);
            $sheet = $workbook->sheets->sheet[$activeTab] ?? $workbook->sheets->sheet[0] ?? null;
            if (!$sheet) {
                throw new InvalidFields(['file' => 'The workbook has no readable worksheet.']);
            }
            $reference = null;
            foreach ($sheet->getNamespaces(true) as $namespace) {
                if (str_ends_with($namespace, '/relationships')) {
                    $reference = (string) ($sheet->attributes($namespace)['id'] ?? '');
                    break;
                }
            }

            $sheetPath = $stringsPath = null;
            foreach ($relationships->Relationship as $relationship) {
                if ((string) $relationship['TargetMode'] === 'External') {
                    continue;
                }
                $type = (string) $relationship['Type'];
                if (str_ends_with($type, '/worksheet') && (string) $relationship['Id'] === $reference) {
                    $sheetPath = $this->relative((string) $relationship['Target']);
                } elseif (str_ends_with($type, '/sharedStrings')) {
                    $stringsPath = $this->relative((string) $relationship['Target']);
                }
            }
            if (!$sheetPath) {
                throw new InvalidFields(['file' => 'The active worksheet is missing.']);
            }

            $strings = [];
            if ($stringsPath !== null) {
                foreach ($this->entry($archive, $stringsPath)->si as $item) {
                    $strings[] = $this->string($item);
                }
            }

            $headers = [];
            foreach ($this->entry($archive, $sheetPath)->sheetData->row as $row) {
                $cells = [];
                $position = 0;
                foreach ($row->c as $cell) {
                    if (preg_match('/\A([A-Z]+)[0-9]+\z/', (string) $cell['r'], $match)) {
                        $position = 0;
                        foreach (str_split($match[1]) as $letter) {
                            $position = $position * 26 + ord($letter) - 64;
                        }
                        $position--;
                    }
                    if ($position < 0 || $position >= 16384) {
                        throw new InvalidFields(['file' => 'The workbook contains an invalid cell reference.']);
                    }
                    $value = (string) ($cell->v ?? '');
                    $cells[$position++] = match ((string) $cell['t']) {
                        's' => $strings[(int) $value] ?? '',
                        'inlineStr' => isset($cell->is) ? $this->string($cell->is) : '',
                        default => $value,
                    };
                }
                if ((string) $row['r'] === '1' || $headers === [] && !isset($row['r'])) {
                    $headers = $cells;
                } else {
                    $result = $this->row($headers, $cells);
                    if (array_filter($result) !== []) {
                        yield $result;
                    }
                }
            }
        } finally {
            $archive->close();
        }
    }

    private function entry(ZipArchive $archive, string $path): SimpleXMLElement
    {
        $info = $archive->statName($path);
        if ($info === false || $info['size'] > self::MAX_XML_BYTES) {
            throw new InvalidFields(['file' => 'A required workbook part is missing or too large.']);
        }
        $content = $archive->getFromName($path);
        if ($content === false || str_contains($content, "\0") || stripos($content, '<!DOCTYPE') !== false) {
            throw new InvalidFields(['file' => 'The workbook contains invalid XML.']);
        }
        $xml = simplexml_load_string($content, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if (!$xml) {
            throw new InvalidFields(['file' => 'The workbook contains invalid XML.']);
        }

        return $xml;
    }

    private function relative(string $path): string
    {
        $parts = str_starts_with($path, '/') ? [] : ['xl'];
        foreach (explode('/', ltrim($path, '/')) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if (array_pop($parts) === null) {
                    throw new InvalidFields(['file' => 'The workbook contains an invalid relationship.']);
                }
            } else {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    private function string(SimpleXMLElement $item): string
    {
        $text = (string) ($item->t ?? '');
        foreach ($item->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private function row(array $headers, array $cells): array
    {
        $row = [];
        foreach ($headers as $index => $name) {
            if ($name !== null && trim($name) !== '') {
                $row[trim($name)] = trim($cells[$index] ?? '');
            }
        }
        if (!mb_check_encoding($row, 'UTF-8')) {
            throw new InvalidFields(['file' => 'Spreadsheet cells must be UTF-8 encoded.']);
        }

        return $row;
    }
}
