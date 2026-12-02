<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class TaskOverviewReport
{
    public const STATUS = ['not_started' => 'Not started', 'in_process' => 'In progress', 'on_hold' => 'On hold', 'completed' => 'Completed'];
    public const WEEKS = [4 => '4 weeks', 8 => '8 weeks', 12 => '12 weeks'];

    public function __construct(private readonly PDO $db, private readonly array $firm, private readonly array $actor) {}

    public function people(): array
    {
        if (!Auth::isAdmin($this->actor)) {
            return [];
        }

        return Database::query($this->db, 'SELECT id, full_name, is_active FROM accounts_user
            WHERE firm_id=? ORDER BY is_active DESC, full_name, id', [$this->firm['id']])->fetchAll();
    }

    public function read(array $input, Http $http, string $path): array
    {
        $admin = Auth::isAdmin($this->actor);
        $scope = $input['scope'] ?? ($admin ? 'firm' : 'mine');
        if (!$admin && $scope !== 'mine') {
            throw new RequestProblem(403, ['detail' => 'You can view reports for your own work.']);
        }
        $person = match ($scope) {
            'firm' => null,
            'mine' => $this->actor['id'],
            default => TaskInput::id(['scope' => $scope], 'scope'),
        };
        if ($scope !== 'mine' && $person !== null && !Database::query($this->db,
            'SELECT 1 FROM accounts_user WHERE id=? AND firm_id=?', [$person, $this->firm['id']])->fetchColumn()) {
            throw new InvalidFields(['scope' => 'Choose a user from this firm.']);
        }
        if ($scope !== 'mine' && $person !== null) {
            $scope = $person;
        }
        $weeks = TaskInput::integer($input + ['weeks' => 8], 'weeks', 4, 12);
        if (!isset(self::WEEKS[$weeks])) {
            throw new InvalidFields(['weeks' => 'Choose a valid trend period.']);
        }
        $today = new DateTimeImmutable('today', new DateTimeZone($this->firm['timezone']));
        $where = "t.firm_id=? AND t.status<>'deleted'";
        $bind = [$this->firm['id']];
        if ($person !== null) {
            $where .= ' AND '.TaskRead::RELATED_USER;
            array_push($bind, ...array_fill(0, 4, $person));
        }

        $from = 'FROM tasks_task t WHERE '.$where;
        $since = $this->utc($today->modify('-6 days'));
        $until = $this->utc($today->modify('+1 day'));
        $counts = Database::query($this->db, "SELECT COUNT(*) AS total,
            COUNT(CASE WHEN t.status='completed' AND t.completed_at>=? AND t.completed_at<? THEN 1 END) AS completed,
            COUNT(CASE WHEN t.updated_at>=? AND t.updated_at<? THEN 1 END) AS updated,
            COUNT(CASE WHEN t.created_at>=? AND t.created_at<? THEN 1 END) AS created,
            COUNT(CASE WHEN t.status IN ('not_started','in_process','on_hold') AND t.due_date>? AND t.due_date<=? THEN 1 END) AS due
            {$from}", [$since, $until, $since, $until, $since, $until, $today->format('Y-m-d'), $today->modify('+7 days')->format('Y-m-d'), ...$bind])->fetch();
        $status = Database::query($this->db, "SELECT t.status AS label, COUNT(*) AS total {$from} GROUP BY t.status", $bind)->fetchAll();
        $byStatus = array_column($status, 'total', 'label');
        $type = Database::query($this->db, "SELECT t.task_type_name_snapshot AS label, COUNT(*) AS total
            {$from} GROUP BY t.task_type_name_snapshot ORDER BY total DESC, label", $bind)->fetchAll();
        $assignee = Database::query($this->db, "SELECT COALESCE(u.full_name, 'Unassigned') AS label, COUNT(*) AS total
            FROM tasks_task t LEFT JOIN accounts_user u ON u.id=t.assigned_user_id AND u.firm_id=t.firm_id
            WHERE {$where} GROUP BY u.id, u.full_name ORDER BY total DESC, label, u.id", $bind)->fetchAll();

        $page = Page::for((int) $counts['total'], $http, $path);
        $tasks = Database::query($this->db, "SELECT t.id, t.task_number, t.title, t.status, t.priority, t.due_date, t.task_type_name_snapshot AS task_type,
            c.name AS client, COALESCE(u.full_name, 'Unassigned') AS assignee
            FROM tasks_task t JOIN clients_client c ON c.id=t.client_id AND c.firm_id=t.firm_id
            LEFT JOIN accounts_user u ON u.id=t.assigned_user_id AND u.firm_id=t.firm_id WHERE {$where}
            ORDER BY t.due_date, t.task_number, t.id".$page->limit(), $bind)->fetchAll();

        return [
            'scope' => $scope, 'weeks' => $weeks, 'counts' => array_map('intval', $counts),
            'breakdowns' => [
                'status' => array_map(static fn ($key, $label) => ['label' => $label, 'total' => (int) ($byStatus[$key] ?? 0)], array_keys(self::STATUS), array_values(self::STATUS)),
                'type' => $this->group($type), 'assignee' => $this->group($assignee),
            ],
            'trends' => $this->trends($today, $weeks, $where, $bind),
            'tasks' => $page->result($tasks),
        ];
    }

    private function group(array $rows): array
    {
        if (count($rows) > 7) {
            $rows = [...array_slice($rows, 0, 6), ['label' => 'Other', 'total' => array_sum(array_column(array_slice($rows, 6), 'total'))]];
        }

        return $rows;
    }

    private function trends(DateTimeImmutable $today, int $weeks, string $where, array $bind): array
    {
        $monday = $today->modify('monday this week');
        $start = $monday->modify('-'.($weeks - 1).' weeks');
        $buckets = $dates = [];
        for ($index = 0; $index < $weeks; $index++) {
            $end = $index === $weeks - 1 ? $today->modify('+1 day') : $start->modify('+1 week');
            $buckets[] = 'SELECT ? AS week, CAST(? AS DATETIME) AS starts, CAST(? AS DATETIME) AS ends';
            array_push($dates, $start->format('Y-m-d'), $this->utc($start), $this->utc($end));
            $start = $start->modify('+1 week');
        }
        $ranges = implode(' UNION ALL ', $buckets);
        $completed = "t.status='completed' AND t.completed_at>=w.starts AND t.completed_at<w.ends";

        return Database::query($this->db, "WITH weeks AS ({$ranges})
            SELECT w.week, COUNT(CASE WHEN t.created_at>=w.starts AND t.created_at<w.ends THEN 1 END) AS created,
            COUNT(CASE WHEN {$completed} THEN 1 END) AS completed,
            ROUND(AVG(CASE WHEN {$completed} AND t.completed_at>=t.created_at
                THEN TIMESTAMPDIFF(SECOND,t.created_at,t.completed_at)/86400 END),2) AS `lead`,
            ROUND(AVG(CASE WHEN {$completed} THEN TIMESTAMPDIFF(SECOND,(
                SELECT MIN(s.changed_at) FROM tasks_taskstatuslog s WHERE s.task_id=t.id AND s.new_status='in_process'
                AND s.changed_at>=t.created_at AND s.changed_at<=t.completed_at
            ),t.completed_at)/86400 END),2) AS cycle
            FROM weeks w LEFT JOIN tasks_task t ON {$where}
                AND ((t.created_at>=w.starts AND t.created_at<w.ends) OR ({$completed}))
            GROUP BY w.week ORDER BY w.week", [...$dates, ...$bind])->fetchAll();
    }

    private function utc(DateTimeImmutable $day): string
    {
        return $day->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
