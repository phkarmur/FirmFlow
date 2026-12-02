<?php

declare(strict_types=1);

namespace FirmFlow;

final class XlsStringRecord
{
    private int $index = 0;
    private int $position = 0;

    public function __construct(private readonly array $chunks) {}

    public function unicode(): string
    {
        $length = XlsContainer::word($this->bytes(2), 0);
        $options = ord($this->bytes(1));
        $runs = ($options & 8) !== 0 ? XlsContainer::word($this->bytes(2), 0) : 0;
        $phonetic = ($options & 4) !== 0 ? XlsContainer::dword($this->bytes(4), 0) : 0;
        $text = '';
        $wide = ($options & 1) !== 0;
        while ($length > 0) {
            if ($this->remaining() === 0) {
                $this->advance();
                $wide = (ord($this->bytes(1)) & 1) !== 0;
            }
            $unit = $wide ? 2 : 1;
            $count = min($length, intdiv($this->remaining(), $unit));
            if ($count === 0) {
                $this->invalid();
            }
            $raw = $this->bytes($count * $unit);
            $text .= $wide ? $raw : mb_convert_encoding($raw, 'UTF-16LE', 'ISO-8859-1');
            $length -= $count;
        }
        $this->bytes($runs * 4 + $phonetic);

        return mb_convert_encoding($text, 'UTF-8', 'UTF-16LE');
    }

    public function bytes(int $length): string
    {
        $result = '';
        while ($length > 0) {
            if ($this->remaining() === 0) {
                $this->advance();
            }
            $count = min($length, $this->remaining());
            if ($count < 1) {
                $this->invalid();
            }
            $result .= substr($this->chunks[$this->index], $this->position, $count);
            $this->position += $count;
            $length -= $count;
        }

        return $result;
    }

    private function remaining(): int
    {
        return strlen($this->chunks[$this->index]) - $this->position;
    }

    private function advance(): void
    {
        $this->index++;
        $this->position = 0;
        if (!isset($this->chunks[$this->index])) {
            $this->invalid();
        }
    }

    private function invalid(): never
    {
        throw new InvalidFields(['file' => 'Could not read the legacy Excel workbook text.']);
    }
}
