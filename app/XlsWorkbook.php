<?php

declare(strict_types=1);

namespace FirmFlow;

use Generator;

final class XlsWorkbook
{
    private array $strings = [];
    private int $version;
    private string $encoding = 'Windows-1252';

    public function rows(string $path): Generator
    {
        $book = XlsContainer::workbook($path);
        $offset = 0;
        [$record, $begin] = $this->record($book, $offset);
        $this->version = XlsContainer::word($begin, 0);
        if ($record !== 0x0809 || !in_array($this->version, [0x0500, 0x0600], true) || XlsContainer::word($begin, 2) !== 5) {
            $this->invalid();
        }
        $sheets = [];
        $active = 0;
        while ($offset < strlen($book)) {
            [$record, $data] = $this->record($book, $offset);
            if ($record === 0x000A) {
                break;
            }
            switch ($record) {
                case 0x002F:
                    throw new InvalidFields(['file' => 'Password-protected spreadsheets are not supported.']);
                case 0x0042:
                    $page = XlsContainer::word($data, 0);
                    $encoding = match ($page) {
                        437 => 'CP437', 850 => 'CP850', 866 => 'CP866', 932 => 'SJIS-win', 936 => 'CP936',
                        949 => 'UHC', 950 => 'BIG-5', 1200 => 'UTF-16LE', 10000, 32768 => 'MacRoman',
                        1250 => 'Windows-1250', 1251 => 'Windows-1251', 1252, 32769 => 'Windows-1252',
                        1254 => 'Windows-1254', 1257 => 'Windows-1257', 65001 => 'UTF-8',
                        default => 'Windows-1252',
                    };
                    if (in_array($encoding, mb_list_encodings(), true)) {
                        $this->encoding = $encoding;
                    }
                    break;
                case 0x003D:
                    $active = XlsContainer::word($data, 10);
                    break;
                case 0x0085:
                    if (strlen($data) < 7) {
                        $this->invalid();
                    }
                    $sheets[] = ['offset' => XlsContainer::dword($data, 0), 'kind' => ord($data[5])];
                    break;
                case 0x00FC:
                    $source = new XlsStringRecord($this->withContinuation($book, $offset, $data));
                    $source->bytes(4);
                    $count = XlsContainer::dword($source->bytes(4), 0);
                    if ($count > 300000) {
                        $this->invalid();
                    }
                    for ($index = 0; $index < $count; $index++) {
                        $this->strings[] = $source->unicode();
                    }
                    break;
            }
        }
        $sheet = $sheets[$active] ?? $sheets[0] ?? null;
        if (($sheet['kind'] ?? null) !== 0) {
            $sheet = current(array_filter($sheets, static fn (array $tab) => $tab['kind'] === 0));
        }
        if (!$sheet) {
            $this->invalid();
        }

        yield from $this->sheet($book, $sheet['offset']);
    }

    private function sheet(string $book, int $offset): Generator
    {
        [$start, $begin] = $this->record($book, $offset);
        if ($start !== 0x0809 || XlsContainer::word($begin, 2) !== 0x0010) {
            $this->invalid();
        }
        $rows = [];
        $formula = null;
        while ($offset < strlen($book)) {
            [$kind, $data] = $this->record($book, $offset);
            if ($kind === 0x000A) {
                break;
            }
            if ($kind === 0x0207 && $formula !== null) {
                [$row, $column] = $formula;
                $rows[$row][$column] = $this->version === 0x0600
                    ? (new XlsStringRecord($this->withContinuation($book, $offset, $data)))->unicode()
                    : $this->legacyText($data, 0, 1);
            }
            $formula = null;
            if (!in_array($kind, [0x00FD, 0x0203, 0x0204, 0x00D6, 0x027E, 0x00BD, 0x0205, 0x0006], true)) {
                continue;
            }
            $row = XlsContainer::word($data, 0);
            $column = XlsContainer::word($data, 2);
            if ($column > 255) {
                $this->invalid();
            }
            if ($kind === 0x00BD) {
                $end = XlsContainer::word($data, strlen($data) - 2);
                if ($end > 255 || $end < $column || strlen($data) !== 6 + 6 * ($end - $column + 1)) {
                    $this->invalid();
                }
                for ($index = 0; $column + $index <= $end; $index++) {
                    $rows[$row][$column + $index] = $this->rk(XlsContainer::dword($data, 6 + $index * 6));
                }
                continue;
            }
            if ($kind === 0x0006 && substr($data, 12, 2) === "\xff\xff" && ord($data[6]) === 0) {
                $formula = [$row, $column];
                continue;
            }
            $rows[$row][$column] = match ($kind) {
                0x00FD => $this->strings[XlsContainer::dword($data, 6)] ?? throw new InvalidFields(['file' => 'The workbook has an invalid shared string.']),
                0x0203 => $this->number($data, 6),
                0x0204, 0x00D6 => $this->version === 0x0600
                    ? (new XlsStringRecord($this->withContinuation($book, $offset, substr($data, 6))))->unicode()
                    : $this->legacyText($data, 6, 2),
                0x027E => $this->rk(XlsContainer::dword($data, 6)),
                0x0205 => strlen($data) > 7 && ord($data[7]) === 0 && ord($data[6]) !== 0 ? '1' : '',
                0x0006 => substr($data, 12, 2) === "\xff\xff"
                    ? (ord($data[6]) === 1 && ord($data[8]) !== 0 ? '1' : '') : $this->number($data, 6),
            };
        }
        ksort($rows);
        foreach ($rows as $row => $cells) {
            yield $row => $cells;
        }
    }

    private function record(string $book, int &$offset): array
    {
        $record = XlsContainer::word($book, $offset);
        $length = XlsContainer::word($book, $offset + 2);
        $offset += 4;
        if (strlen($book) - $offset < $length) {
            $this->invalid();
        }
        $payload = substr($book, $offset, $length);
        $offset += $length;

        return [$record, $payload];
    }

    private function withContinuation(string $book, int &$offset, string $first): array
    {
        $chunks = [$first];
        while ($offset + 4 <= strlen($book) && XlsContainer::word($book, $offset) === 0x003C) {
            [, $chunks[]] = $this->record($book, $offset);
        }

        return $chunks;
    }

    private function legacyText(string $data, int $offset, int $lengthSize): string
    {
        if (strlen($data) <= $offset) {
            $this->invalid();
        }
        $length = $lengthSize === 2 ? XlsContainer::word($data, $offset) : ord($data[$offset]);
        if (strlen($data) < $offset + $lengthSize + $length) {
            $this->invalid();
        }

        return mb_convert_encoding(substr($data, $offset + $lengthSize, $length), 'UTF-8', $this->encoding);
    }

    private function number(string $data, int $offset): string
    {
        if (strlen($data) < $offset + 8) {
            $this->invalid();
        }
        $number = unpack('e', $data, $offset)[1];

        return is_finite($number) ? (string) $number : '';
    }

    private function rk(int $raw): string
    {
        $number = ($raw & 2) !== 0 ? (($raw >> 2) - (($raw & 0x80000000) !== 0 ? 0x40000000 : 0))
            : unpack('e', pack('VV', 0, $raw & 0xFFFFFFFC))[1];
        if ($raw & 1) {
            $number /= 100;
        }

        return is_finite($number) ? (string) $number : '';
    }

    private function invalid(): never
    {
        throw new InvalidFields(['file' => 'Could not read the legacy Excel workbook.']);
    }
}
