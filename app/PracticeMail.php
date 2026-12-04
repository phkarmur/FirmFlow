<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class PracticeMail
{
    public function __construct(private readonly PDO $db, private readonly array $config) {}

    public function send(string $recipient, string $subject, string $body): bool
    {
        $from = $this->config['from_email'];
        if (!filter_var($from, FILTER_VALIDATE_EMAIL) || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $subject = preg_replace('/[\r\n]+/', ' ', $subject);
        $encoded = mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
        return mail($recipient, $encoded, $body, ['From' => $from, 'Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function queued(): int
    {
        if (!filter_var($this->config['from_email'], FILTER_VALIDATE_EMAIL)) {
            return 0;
        }
        $lock = 'firmflow.mail.'.substr(hash('sha256', $this->config['database']), 0, 40);
        if ((int) Database::query($this->db, 'SELECT GET_LOCK(?,0)', [$lock])->fetchColumn() !== 1) {
            return 0;
        }
        $sent = 0;
        try {
            $rows = Database::query($this->db, "SELECT n.*, u.email, u.is_active, f.name, p.email_enabled
                FROM notifications_notification n JOIN accounts_user u ON u.id=n.user_id AND u.firm_id=n.firm_id
                JOIN accounts_firm f ON f.id=n.firm_id LEFT JOIN notifications_notificationpreference p ON p.user_id=u.id
                WHERE JSON_UNQUOTE(JSON_EXTRACT(n.channels_sent,'$.email'))='pending' ORDER BY n.created_at, n.id LIMIT 100")->fetchAll();
            foreach ($rows as $row) {
                $link = $row['link'] ?: ($row['task_id'] ? '/tasks?taskId='.$row['task_id'] : '');
                $message = $row['title']."\n\n".$row['body'];
                if ($link) {
                    $message .= "\n\nOpen: ".rtrim($this->config['app_url'], '/').$link;
                }
                $message .= "\n\n— {$row['name']} (FirmFlow). Change email settings on your Profile page.";
                $channels = json_decode($row['channels_sent'], true, flags: JSON_THROW_ON_ERROR);
                if (!$row['is_active'] || !($row['email_enabled'] ?? true)) {
                    $channels['email'] = false;
                    unset($channels['email_attempts']);
                } elseif ($this->send($row['email'], mb_substr("[{$row['name']}] {$row['title']}", 0, 200), $message)) {
                    $channels['email'] = true;
                    unset($channels['email_attempts']);
                    $sent++;
                } else {
                    $channels['email_attempts'] = ($channels['email_attempts'] ?? 0) + 1;
                    if ($channels['email_attempts'] >= 3) {
                        $channels['email'] = 'failed';
                        unset($channels['email_attempts']);
                        error_log('FirmFlow mail could not deliver notification '.$row['id']);
                    }
                }
                Database::query($this->db, 'UPDATE notifications_notification SET channels_sent=?, updated_at=UTC_TIMESTAMP(6) WHERE id=?',
                    [json_encode($channels, JSON_THROW_ON_ERROR), $row['id']]);
            }
        } finally {
            Database::query($this->db, 'SELECT RELEASE_LOCK(?)', [$lock]);
        }

        return $sent;
    }

    public function reminders(array $firm, DateTimeImmutable $now): void
    {
        $today = $now->setTimezone(new DateTimeZone($firm['timezone']))->setTime(0, 0);
        $day = $today->format('Y-m-d');
        [$from, $until] = $this->utcDays($today, $today->modify('+1 day'));
        $events = new TaskEvents($this->db);
        foreach (['due_today' => 'due today', 'overdue' => 'overdue'] as $kind => $label) {
            [$condition, $bind] = TaskRead::condition($kind, $firm, $today);
            $rows = Database::query($this->db, "SELECT u.id, p.in_app_enabled, p.email_enabled, COUNT(*) AS total
                FROM tasks_task t JOIN accounts_user u ON u.id=t.assigned_user_id AND u.firm_id=t.firm_id
                LEFT JOIN notifications_notificationpreference p ON p.user_id=u.id
                WHERE {$condition} AND t.firm_id=? AND u.is_active=1 AND NOT EXISTS (
                    SELECT 1 FROM notifications_notification n WHERE n.user_id=u.id AND n.kind=? AND n.created_at>=? AND n.created_at<?
                ) GROUP BY u.id,p.in_app_enabled,p.email_enabled", [...$bind, $firm['id'], $kind, $from, $until])->fetchAll();
            foreach ($rows as $row) {
                $channels = array_filter(['in_app' => ($row['in_app_enabled'] ?? true) ? true : null,
                    'email' => ($row['email_enabled'] ?? true) ? 'pending' : null]);
                if ($channels) {
                    $noun = $row['total'] === 1 ? 'task' : 'tasks';
                    $events->insert('notifications_notification', ['firm_id' => $firm['id'], 'user_id' => $row['id'], 'kind' => $kind,
                        'title' => "You have {$row['total']} {$noun} {$label}", 'body' => 'Open the task list to see them.',
                        'link' => '/tasks?tile='.$kind.'&role=assigned', 'channels_sent' => json_encode($channels, JSON_THROW_ON_ERROR)]);
                }
            }
        }
    }

    public function digest(array $firm, DateTimeImmutable $now): void
    {
        $today = $now->setTimezone(new DateTimeZone($firm['timezone']))->setTime(0, 0);
        $yesterday = $today->modify('-1 day');
        [$from, $until] = $this->utcDays($yesterday, $today);
        $firmId = $firm['id'];
        $recipients = Database::query($this->db, "SELECT u.email FROM accounts_user u LEFT JOIN notifications_notificationpreference p ON p.user_id=u.id
            WHERE u.firm_id=? AND u.is_active=1 AND u.system_role IN ('admin','superadmin') AND COALESCE(p.digest_enabled,1)=1",
            [$firmId])->fetchAll(PDO::FETCH_COLUMN);
        if (!$recipients) {
            return;
        }
        $counts = [];
        foreach (['due_today', 'overdue'] as $kind) {
            [$condition, $bind] = TaskRead::condition($kind, $firm, $today);
            $counts[$kind] = Database::query($this->db, "SELECT COUNT(*) FROM tasks_task t WHERE t.firm_id=? AND {$condition}", [$firmId, ...$bind])->fetchColumn();
        }
        foreach (['created_at', 'completed_at', 'deleted_at'] as $column) {
            $counts[$column] = Database::query($this->db, "SELECT COUNT(*) FROM tasks_task WHERE firm_id=? AND {$column}>=? AND {$column}<?",
                [$firmId, $from, $until])->fetchColumn();
        }
        foreach (['raised_at', 'resolved_at'] as $column) {
            $counts[$column] = Database::query($this->db, "SELECT COUNT(*) FROM tasks_taskissue i JOIN tasks_task t ON t.id=i.task_id
                WHERE t.firm_id=? AND i.{$column}>=? AND i.{$column}<?", [$firmId, $from, $until])->fetchColumn();
        }
        $names = Database::query($this->db, "SELECT u.full_name FROM accounts_user u WHERE u.firm_id=? AND u.is_active=1 AND u.system_role='staff'
            AND NOT EXISTS(SELECT 1 FROM tasks_tasktimelog l JOIN tasks_task t ON t.id=l.task_id
                WHERE l.user_id=u.id AND l.work_date=? AND t.firm_id=u.firm_id) ORDER BY u.full_name", [$firmId, $yesterday->format('Y-m-d')])->fetchAll(PDO::FETCH_COLUMN);
        try {
            $dscs = (new DscRegister($this->db, $firm))->expiring(30);
        } catch (\PDOException) {
            $dscs = [];
        }
        $dscLines = array_map(static fn (array $dsc): string => '- '.$dsc['holder_name'].' (expires '
            .(new \DateTimeImmutable($dsc['valid_to']))->format('d-m-Y').')', array_slice($dscs, 0, 10));
        if (count($dscs) > 10) {
            $dscLines[] = '- and '.(count($dscs) - 10).' more';
        }
        $message = implode("\n", [
            'Good morning,', '', "Here is your FirmFlow Daily Digest for {$firm['name']} ({$today->format('d-m-Y')}).", '',
            "Due Today: {$counts['due_today']}", "Overdue Pending: {$counts['overdue']}", "Created Yesterday: {$counts['created_at']}",
            "Completed Yesterday: {$counts['completed_at']}", "Deleted Yesterday: {$counts['deleted_at']}", '',
            "Issues Raised Yesterday: {$counts['raised_at']}", "Issues Resolved Yesterday: {$counts['resolved_at']}", '',
            'Staff without time logs yesterday: '.($names ? implode(', ', $names) : 'None (All logged!)'), '',
            'DSCs expiring in the next 30 days: '.count($dscs), ...$dscLines,
        ]);
        foreach ($recipients as $email) {
            if (!$this->send($email, "[{$firm['name']}] Daily Digest - {$today->format('d M Y')}", $message)) {
                error_log('FirmFlow mail could not deliver the practice digest for '.$firmId);
            }
        }
    }

    private function utcDays(DateTimeImmutable $first, DateTimeImmutable $last): array
    {
        $utc = new DateTimeZone('UTC');
        return [$first->setTimezone($utc)->format('Y-m-d H:i:s'), $last->setTimezone($utc)->format('Y-m-d H:i:s')];
    }
}
