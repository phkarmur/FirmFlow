<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class FinancialCalendar
{
    public function __construct(private readonly PDO $db) {}

    public function ensure(string $firmId, DateTimeImmutable $now): void
    {
        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $firm = Database::query($this->db, 'SELECT fy_start_month, timezone FROM accounts_firm WHERE id=? FOR UPDATE', [$firmId])->fetch();
            if (!$firm) {
                throw new \DomainException('The firm no longer exists.');
            }
            $local = $now->setTimezone(new DateTimeZone($firm['timezone']));
            $month = $firm['fy_start_month'] ?: 4;
            $last = (int) $local->format('Y') + ((int) $local->format('n') >= $month ? 1 : 0);
            $saved = Database::query($this->db, 'SELECT id, label, start_date FROM periods_financialyear
                WHERE firm_id=? ORDER BY start_date', [$firmId])->fetchAll();
            $ids = array_column($saved, 'id', 'label');
            $first = (int) substr($saved[0]['start_date'] ?? '2004', 0, 4);
            $events = new TaskEvents($this->db);
            for ($year = $first; $year <= $last; $year++) {
                $label = $month === 1 ? (string) $year : sprintf('%d-%02d', $year, ($year + 1) % 100);
                $start = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC'));
                $id = $ids[$label] ?? $events->insert('periods_financialyear', [
                    'firm_id' => $firmId, 'label' => $label, 'start_date' => $start->format('Y-m-d'),
                    'end_date' => $start->modify('+1 year -1 day')->format('Y-m-d'),
                ]);
                $periods = [];
                foreach (Database::query($this->db, 'SELECT kind, sequence, start_date, end_date FROM periods_period WHERE fy_id=?', [$id])->fetchAll() as $period) {
                    $periods[$period['kind']][$period['sequence']] = $period;
                }
                foreach (['year' => 12, 'month' => 1, 'quarter' => 3, 'half' => 6] as $kind => $length) {
                    for ($sequence = 1; $sequence <= intdiv(12, $length); $sequence++) {
                        if (isset($periods[$kind][$sequence])) {
                            continue;
                        }
                        $offset = ($sequence - 1) * $length;
                        $from = $start->modify('+'.$offset.' months');
                        $to = $from->modify('+'.$length.' months -1 day');
                        $name = match ($kind) {
                            'year' => 'FY '.$label,
                            'month' => $from->format('M Y'),
                            'quarter' => 'Q'.$sequence.' '.$label,
                            'half' => 'H'.$sequence.' '.$label,
                        };
                        $events->insert('periods_period', [
                            'fy_id' => $id, 'kind' => $kind, 'sequence' => $sequence, 'label' => $name,
                            'start_date' => $periods['month'][$offset + 1]['start_date'] ?? $from->format('Y-m-d'),
                            'end_date' => $periods['month'][$offset + $length]['end_date'] ?? $to->format('Y-m-d'),
                        ]);
                    }
                }
            }
            if ($ownsTransaction) {
                $this->db->commit();
            }
        } finally {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }
}
