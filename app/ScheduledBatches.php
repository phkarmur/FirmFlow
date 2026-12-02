<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

final class ScheduledBatches
{
    public function __construct(private readonly PDO $db) {}

    public function run(DateTimeImmutable $now): int
    {
        $count = 0;
        $records = Database::query($this->db, 'SELECT id, firm_id FROM bulk_bulkbatch WHERE is_active=1 ORDER BY id')->fetchAll();
        foreach ($records as $record) {
            $firm = Database::query($this->db, 'SELECT * FROM accounts_firm WHERE id=?', [$record['firm_id']])->fetch();
            if (!$firm) {
                continue;
            }
            $batches = new Batches($this->db, $firm);
            $batch = $batches->find($record['id']);
            if (!$batch['is_active']) {
                continue;
            }
            $today = $now->setTimezone(new DateTimeZone($firm['timezone']));
            $schedule = json_decode($batch['schedule'], true, flags: JSON_THROW_ON_ERROR);
            $months = $schedule['months'] ?? [];
            if ((int) $today->format('j') !== (int) ($schedule['day_of_month'] ?? 0)
                || $months && !in_array((int) $today->format('n'), $months, true)) {
                continue;
            }
            $period = (new Periods($this->db))->findPeriod($firm['id'], $batch['period_kind'], $today->format('Y-m-d'), (int) ($schedule['period_offset'] ?? -1));
            if (!$period) {
                continue;
            }
            $lock = 'firmflow.bulk.'.substr(hash('sha256', $batch['id'].$period['id']), 0, 48);
            if ((int) Database::query($this->db, 'SELECT GET_LOCK(?, 0)', [$lock])->fetchColumn() !== 1) {
                continue;
            }
            try {
                $runs = new BatchRuns($this->db, $firm, $batches);
                $bind = [$batch['id'], $period['id']];
                if (Database::query($this->db, "SELECT 1 FROM bulk_bulkbatchrun WHERE batch_id=? AND period_id=?
                    AND status='committed' LIMIT 1", $bind)->fetchColumn()) {
                    continue;
                }
                $actor = ['id' => null, 'firm_id' => $firm['id']];
                $id = Database::query($this->db, "SELECT id FROM bulk_bulkbatchrun WHERE batch_id=? AND period_id=?
                    AND status='preview' AND run_by_id IS NULL ORDER BY run_at, id LIMIT 1", $bind)->fetchColumn();
                $id = $id ?: $runs->preview($actor, $batch, $period['id'])['id'];
                $runs->commit($actor, $batch, $id);
                $count++;
            } catch (Throwable $failure) {
                error_log('FirmFlow scheduled batch '.$batch['id'].' failed: '.$failure::class);
                (new BatchRuns($this->db, $firm, $batches))->notifyAdmins($batch,
                    "Batch \"{$batch['name']}\" failed for {$period['label']}", 'See the server log for details.');
            } finally {
                Database::query($this->db, 'SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }

        return $count;
    }
}
