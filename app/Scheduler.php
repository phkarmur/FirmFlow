<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

final class Scheduler
{
    private readonly PracticeMail $mail;
    private readonly OperationsSchedules $schedules;

    public function __construct(private readonly PDO $db, private readonly array $config)
    {
        $this->mail = new PracticeMail($db, $config);
        $this->schedules = new OperationsSchedules($db, $config['daily_backup']);
    }

    public function tick(DateTimeImmutable $now): array
    {
        $ran = $failures = [];
        foreach ($this->schedules->policies() as $job => $rule) {
            if (!$this->schedules->due($rule, $now)) {
                continue;
            }
            $lock = 'firmflow.job.'.substr(hash('sha256', $this->config['database'].':'.$job), 0, 44);
            if ((int) Database::query($this->db, 'SELECT GET_LOCK(?, 0)', [$lock])->fetchColumn() !== 1) {
                continue;
            }
            try {
                if (!$this->claim($job, $now)) {
                    continue;
                }
                $this->run($job, $now);
                $ran[] = $job;
            } catch (Throwable $failure) {
                error_log('FirmFlow scheduled job '.$job.' failed: '.$failure::class.' '.$failure->getMessage());
                $failures[] = $job;
            } finally {
                Database::query($this->db, 'SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
        $this->mail->queued();

        return ['completed' => $ran, 'failed' => $failures];
    }

    private function claim(string $job, DateTimeImmutable $now): bool
    {
        $this->db->beginTransaction();
        try {
            Database::query($this->db, 'SELECT job FROM operations_job_schedules WHERE job=? FOR UPDATE', [$job]);
            $rule = $this->schedules->policies()[$job];
            if (!$this->schedules->due($rule, $now)) {
                $this->db->commit();
                return false;
            }
            $stamp = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            Database::query($this->db, 'INSERT INTO operations_job_schedules (job, is_enabled, type, timezone, settings, last_dispatched_at)
                VALUES (?, ?, ?, ?, ?, ?) AS dispatch ON DUPLICATE KEY UPDATE last_dispatched_at=dispatch.last_dispatched_at',
                [$job, (int) $rule['is_enabled'], $rule['type'], $rule['timezone'], json_encode($rule['settings'], JSON_THROW_ON_ERROR), $stamp]);
            $this->db->commit();

            return true;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function run(string $job, DateTimeImmutable $now): void
    {
        if (!isset(OperationsSchedules::JOBS[$job])) {
            throw new \InvalidArgumentException('Unknown scheduled job.');
        }
        if ($job === 'recurring-batches') {
            (new ScheduledBatches($this->db))->run($now);
            return;
        }
        if ($job === 'notification-cleanup') {
            Database::query($this->db, 'DELETE FROM notifications_notification WHERE created_at < ?',
                [$now->setTimezone(new DateTimeZone('UTC'))->modify('-180 days')->format('Y-m-d H:i:s')]);
            return;
        }
        if ($job === 'daily-backup') {
            (new PracticeArchive($this->db, $this->config))->create();
            return;
        }
        $calendar = new FinancialCalendar($this->db);
        foreach (Database::query($this->db, 'SELECT * FROM accounts_firm ORDER BY id')->fetchAll() as $firm) {
            match ($job) {
                'financial-years' => $calendar->ensure($firm['id'], $now),
                'daily-digest' => $this->mail->digest($firm, $now),
                'due-reminders' => $this->mail->reminders($firm, $now),
            };
        }
    }
}
