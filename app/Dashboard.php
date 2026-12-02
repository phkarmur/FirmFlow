<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class Dashboard
{
    private const PENDING = "t.status IN ('not_started','in_process','on_hold')";
    private const ACTIVE = "t.status IN ('not_started','in_process')";
    private const ASSIGNED = 't.assigned_user_id = ?';
    private const MEMBER = 'EXISTS (SELECT 1 FROM tasks_taskmember m WHERE m.task_id = t.id AND m.user_id = ? AND m.removed_at IS NULL)';
    private const OPEN_ISSUE = "EXISTS (SELECT 1 FROM tasks_taskissue i WHERE i.task_id = t.id AND i.status = 'open')";

    public function __construct(private readonly PDO $db) {}

    public function read(array $actor, array $firm, array $input): array
    {
        $showOffice = Auth::isAdmin($actor) && ($input['scope'] ?? '') !== 'mine';
        $selectedYear = $showOffice && is_string($input['fy_id'] ?? null) ? $input['fy_id'] : '';
        $today = new DateTimeImmutable('today', new DateTimeZone($firm['timezone']));
        $day = $today->format('Y-m-d');
        $years = Database::query($this->db, 'SELECT id, label, start_date, end_date FROM periods_financialyear
            WHERE firm_id = ? ORDER BY start_date DESC', [$firm['id']])->fetchAll();
        $currentYear = null;
        foreach ($years as $year) {
            if ($year['start_date'] <= $day && $year['end_date'] >= $day) {
                $currentYear = $year;
                break;
            }
        }

        $scope = 't.firm_id = ? AND t.status <> \'deleted\'';
        $parameters = [$firm['id']];
        if ($selectedYear !== '') {
            $scope .= ' AND t.fy_id = ?';
            $parameters[] = $selectedYear;
        }

        $assignedScope = $showOffice ? $scope : $scope.' AND '.self::ASSIGNED;
        $assignedParameters = $showOffice ? $parameters : [...$parameters, $actor['id']];
        $tiles = $this->tiles($showOffice, $firm, $today, $currentYear, $scope, $parameters, $assignedScope, $assignedParameters);
        $byRole = [];
        if (!$showOffice) {
            foreach (['assigned' => self::ASSIGNED, 'leader' => 't.leader_user_id = ?', 'manager' => 't.manager_user_id = ?', 'member' => self::MEMBER] as $role => $sql) {
                $byRole[$role] = $this->count($scope, self::PENDING.' AND '.$sql, [...$parameters, $actor['id']]);
            }
        }

        $urgent = Database::query($this->db, "SELECT t.id, t.task_number, c.name AS client_name, t.task_type_name_snapshot,
            u.full_name AS assignee, t.due_date FROM tasks_task t JOIN clients_client c ON c.id = t.client_id AND c.firm_id = t.firm_id
            LEFT JOIN accounts_user u ON u.id = t.assigned_user_id AND u.firm_id = t.firm_id
            WHERE {$assignedScope} AND ".self::PENDING.' ORDER BY t.due_date, t.id LIMIT 5', $assignedParameters)->fetchAll();
        $events = $this->events($firm['id'], $today);
        $todos = Database::query($this->db, 'SELECT * FROM tasks_personaltodo WHERE user_id = ?
            ORDER BY is_done, created_at DESC LIMIT 50', [$actor['id']])->fetchAll();
        $notes = Database::query($this->db, 'SELECT * FROM tasks_stickynote WHERE user_id = ?
            ORDER BY created_at DESC LIMIT 50', [$actor['id']])->fetchAll();

        $registerTiles = [...$this->registerTiles($firm), ...($showOffice ? $this->billingTiles($firm, $day) : [])];

        return compact('showOffice', 'selectedYear', 'years', 'day', 'tiles', 'byRole', 'urgent', 'events', 'todos', 'notes', 'registerTiles');
    }

    /** DSC / document register tiles; empty when the register tables are not migrated yet. */
    /** Admin office view only: money owed on issued invoices (from the billing module). */
    private function billingTiles(array $firm, string $day): array
    {
        try {
            $outstanding = $overdue = 0;
            foreach ((new BillingReads($this->db, $firm, $day))->openInvoices() as $invoice) {
                $outstanding += $invoice['balance'];
                if ($invoice['due_date'] < $day) {
                    $overdue += $invoice['balance'];
                }
            }
        } catch (\PDOException) {
            return []; // billing migration not applied yet
        }
        $help = 'Balance due on issued invoices.'.($overdue ? ' Overdue: '.BillingMoney::format($overdue).'.' : '');

        return [['Outstanding', BillingMoney::format($outstanding), 'billing_outstanding', '/billing', 'IndianRupee', $help]];
    }

    private function registerTiles(array $firm): array
    {
        try {
            return [
                ['DSC Expiring (30 Days)', count((new DscRegister($this->db, $firm))->expiring(30)), 'dsc_expiring', '/registers/dsc?status=expiring30',
                    'Fingerprint', 'Active DSCs whose certificate expires within 30 days.'],
                ['Originals Pending Return', (new DocumentRegister($this->db, $firm))->pendingCount(), 'originals_pending', '/registers/documents?return=pending',
                    'Undo2', 'Client originals held by the office that are still to be returned.'],
            ];
        } catch (\PDOException) {
            return [];
        }
    }

    private function tiles(bool $office, array $firm, DateTimeImmutable $today, ?array $year, string $scope, array $parameters, string $assignedScope, array $assignedParameters): array
    {
        $pending = self::PENDING;
        $active = self::ACTIVE;
        $day = $today->format('Y-m-d');
        $utc = new DateTimeZone('UTC');
        $monthStart = $today->modify('first day of this month')->setTimezone($utc)->format('Y-m-d H:i:s');
        $old = $today->modify('-'.($firm['long_due_days'] ?: 30).' days')->setTimezone($utc)->format('Y-m-d H:i:s');
        $week = $today->modify('+7 days')->format('Y-m-d');
        $unassigned = "$active AND t.assigned_user_id IS NULL";
        $definitions = [
            'pending' => ['Pending Tasks', $pending, []],
            'overdue' => ['Overdue Tasks', "$active AND t.due_date < ?", [$day]],
            'due_today' => ['Due Today', "$pending AND t.due_date = ?", [$day]],
            'due_in_7_days' => ['Due in 7 Days', "$pending AND t.due_date > ? AND t.due_date <= ?", [$day, $week]],
            'with_issues' => ['With Pending Issues', "$pending AND ".self::OPEN_ISSUE, []],
            'unassigned' => ['Unassigned Pool', $unassigned, []],
            'completed_fy' => ['Completed (FY)', $year ? "t.status = 'completed' AND t.completed_at >= ? AND t.completed_at < DATE_ADD(?, INTERVAL 1 DAY)" : '1 = 0',
                $year ? [$year['start_date'], $year['end_date']] : []],
            'not_started' => ['Not Started', "t.status = 'not_started'", []],
            'in_process' => ['In Process', "t.status = 'in_process'", []],
            'on_hold' => ['On Hold', "t.status = 'on_hold'", []],
            'priority_high' => ['High Priority', "$pending AND t.priority = 'high'", []],
            'long_due' => ['Long Due', "$pending AND t.created_at < ?", [$old]],
            'unbilled' => ['Unbilled Deliverables', "t.status = 'completed' AND t.billing_state = 'unbilled'", []],
            'completed_this_month' => ['Completed This Month', "t.status = 'completed' AND t.completed_at >= ?", [$monthStart]],
        ];

        $labels = $office ? array_column(array_slice($definitions, 0, 13, true), 0) : [
            'My Pending Tasks', 'My Overdue Tasks', 'My Due Today', 'Due in 7 Days', 'With Pending Issues',
            'High Priority', 'Completed This Month', 'Unassigned (Can Pick Up)',
        ];
        $keys = $office ? array_slice(array_keys($definitions), 0, 13) : [
            'pending', 'overdue', 'due_today', 'due_in_7_days', 'with_issues', 'priority_high', 'completed_this_month', 'unassigned',
        ];
        $tiles = [];
        foreach ($keys as $index => $key) {
            [, $test, $values] = $definitions[$key];
            $count = $key === 'unassigned' && !$office
                ? ($firm['allow_pickup'] ? $this->count($scope, $test, $parameters) : 0)
                : $this->count($assignedScope, $test, [...$assignedParameters, ...$values]);
            $tiles[] = [$labels[$index], $count, $key];
        }

        return $tiles;
    }

    private function count(string $scope, string $condition, array $parameters): int
    {
        return (int) Database::query($this->db, "SELECT COUNT(*) FROM tasks_task t WHERE {$scope} AND {$condition}", $parameters)->fetchColumn();
    }

    private function events(string $firm, DateTimeImmutable $today): array
    {
        $events = Database::query($this->db, 'SELECT * FROM services_complianceevent WHERE firm_id = ? AND is_active = 1 ORDER BY sort_order', [$firm])->fetchAll();
        $events = array_map(static fn (array $event) => ComplianceDates::describe($event, $today), $events);
        usort($events, static fn (array $left, array $right): int => $left['next_due_date'] <=> $right['next_due_date']);

        return $events;
    }
}
