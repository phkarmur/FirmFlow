<?php

declare(strict_types=1);

namespace FirmFlow;

final class XlsContainer
{
    private const END = 0xFFFFFFFE;
    private const FREE = 0xFFFFFFFF;
    private const MAX_STREAM = 32 * 1024 * 1024;

    private int $sectorSize;
    private int $sectorCount;
    private array $fat = [];

    private function __construct(private readonly mixed $file) {}

    public static function workbook(string $path): string
    {
        $file = fopen($path, 'rb');
        if (!$file) {
            self::invalid();
        }
        try {
            return (new self($file))->read();
        } finally {
            fclose($file);
        }
    }

    private function read(): string
    {
        $header = fread($this->file, 512);
        if (strlen($header) !== 512 || substr($header, 0, 8) !== hex2bin('d0cf11e0a1b11ae1')
            || substr($header, 28, 2) !== "\xfe\xff" || self::word($header, 32) !== 6) {
            self::invalid();
        }
        $shift = self::word($header, 30);
        if (!in_array($shift, [9, 12], true) || self::word($header, 26) !== ($shift === 9 ? 3 : 4)) {
            self::invalid();
        }
        $this->sectorSize = 1 << $shift;
        $size = fstat($this->file)['size'];
        $this->sectorCount = intdiv($size, $this->sectorSize) - 1;
        $wanted = self::dword($header, 44);
        if ($size % $this->sectorSize !== 0 || $this->sectorCount < 1 || $wanted < 1 || $wanted > $this->sectorCount) {
            self::invalid();
        }
        $sectors = array_values(array_filter(unpack('V*', substr($header, 76)), static fn ($id) => $id !== self::FREE));
        $next = self::dword($header, 68);
        $difats = self::dword($header, 72);
        if ($difats > $this->sectorCount) {
            self::invalid();
        }
        $seen = [];
        for ($i = 0; $i < $difats; $i++) {
            if (isset($seen[$next])) {
                self::invalid();
            }
            $seen[$next] = true;
            $values = unpack('V*', $this->sector($next));
            $next = array_pop($values);
            foreach ($values as $id) {
                if ($id !== self::FREE) {
                    $sectors[] = $id;
                }
            }
        }
        if (count($sectors) < $wanted || count(array_unique($sectors)) !== count($sectors)) {
            self::invalid();
        }
        foreach (array_slice($sectors, 0, $wanted) as $id) {
            foreach (unpack('V*', $this->sector($id)) as $entry) {
                $this->fat[] = $entry;
            }
        }
        $directory = $this->chain(self::dword($header, 48), $this->fat);
        $root = $stream = null;
        for ($i = 0; $i + 128 <= strlen($directory); $i += 128) {
            $entry = substr($directory, $i, 128);
            $type = ord($entry[66]);
            $length = self::word($entry, 64);
            if (!in_array($type, [2, 5], true) || $length < 2 || $length > 64 || $length % 2 !== 0) {
                continue;
            }
            $entrySize = self::dword($entry, 120);
            if ($shift === 12 && self::dword($entry, 124) !== 0 || $entrySize > self::MAX_STREAM) {
                if ($type === 5) {
                    self::invalid();
                }
                continue;
            }
            $pointer = [self::dword($entry, 116), $entrySize];
            if ($type === 5) {
                $root = $pointer;
            } elseif (in_array(mb_strtolower(mb_convert_encoding(substr($entry, 0, $length - 2), 'UTF-8', 'UTF-16LE')), ['workbook', 'book'], true)) {
                $stream = $pointer;
            }
        }
        if (!$stream || $stream[1] < 4 || self::dword($header, 56) !== 4096) {
            self::invalid();
        }
        if ($stream[1] >= 4096) {
            return $this->chain($stream[0], $this->fat, $stream[1]);
        }
        $miniSectors = self::dword($header, 64);
        if (!$root || $miniSectors < 1 || $miniSectors > intdiv(self::MAX_STREAM, $this->sectorSize)) {
            self::invalid();
        }
        $miniFat = array_values(unpack('V*', $this->chain(self::dword($header, 60), $this->fat, $miniSectors * $this->sectorSize)));
        $miniStream = $this->chain($root[0], $this->fat, $root[1]);

        return $this->chain($stream[0], $miniFat, $stream[1], $miniStream);
    }

    private function chain(int $id, array $fat, ?int $length = null, ?string $mini = null): string
    {
        $size = $mini === null ? $this->sectorSize : 64;
        $data = '';
        $seen = [];
        while ($id !== self::END && ($length === null || strlen($data) < $length)) {
            if (!isset($fat[$id]) || isset($seen[$id]) || strlen($data) > self::MAX_STREAM - $size) {
                self::invalid();
            }
            $seen[$id] = true;
            $sector = $mini === null ? $this->sector($id) : substr($mini, $id * $size, $size);
            if (strlen($sector) !== $size) {
                self::invalid();
            }
            $data .= $sector;
            $id = $fat[$id];
        }
        if ($length !== null && strlen($data) < $length) {
            self::invalid();
        }

        return $length === null ? $data : substr($data, 0, $length);
    }

    private function sector(int $id): string
    {
        if ($id < 0 || $id >= $this->sectorCount || fseek($this->file, ($id + 1) * $this->sectorSize) !== 0) {
            self::invalid();
        }

        return fread($this->file, $this->sectorSize);
    }

    public static function word(string $data, int $offset): int
    {
        if ($offset < 0 || strlen($data) < $offset + 2) {
            self::invalid();
        }

        return unpack('v', $data, $offset)[1];
    }

    public static function dword(string $data, int $offset): int
    {
        if ($offset < 0 || strlen($data) < $offset + 4) {
            self::invalid();
        }

        return unpack('V', $data, $offset)[1];
    }

    private static function invalid(): never
    {
        throw new InvalidFields(['file' => 'Could not read the legacy Excel workbook.']);
    }
}
