<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;

final class TaskCreate
{
    public function __construct(private readonly PDO $db) {}

    public function options(array $firm): array
    {
        $bind = [$firm['id']];
        return [
            'clients' => Database::query($this->db, 'SELECT id, name FROM clients_client WHERE firm_id = ? AND is_active = 1
                AND is_blocked_for_new_tasks = 0 ORDER BY name, id', $bind)->fetchAll(),
            'types' => Database::query($this->db, 'SELECT t.id, t.name, t.period_kind, s.name AS service, c.name AS category
                FROM services_tasktype t JOIN services_service s ON s.id = t.service_id JOIN services_servicecategory c ON c.id = s.category_id
                WHERE c.firm_id = ? AND t.is_active = 1 ORDER BY t.name', $bind)->fetchAll(),
            'years' => Database::query($this->db, 'SELECT id, label FROM periods_financialyear WHERE firm_id = ? ORDER BY start_date DESC', $bind)->fetchAll(),
            'staff' => Database::query($this->db, 'SELECT id, full_name FROM accounts_user WHERE firm_id = ? AND is_active = 1 ORDER BY full_name', $bind)->fetchAll(),
            'branches' => Database::query($this->db, 'SELECT id, name FROM accounts_branch WHERE firm_id = ? AND is_active = 1 ORDER BY name', $bind)->fetchAll(),
        ];
    }

    public function create(array $actor, array $firm, array $input, ?string $batchRun = null, bool $import = false): array
    {
        $data = $this->validate($input);
        $firmId = $firm['id'];
        $today = new DateTimeImmutable('today', new DateTimeZone($firm['timezone']));
        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $locked = Database::query($this->db, 'SELECT * FROM accounts_firm WHERE id = ? FOR UPDATE', [$firmId])->fetch();
            $scheduled = $batchRun !== null && $actor['id'] === null;
            if (!$locked || (!$scheduled && !Auth::mayCreateTasks($actor, $locked))) {
                throw new InvalidFields(['error' => 'You are not allowed to create tasks.']);
            }
            $client = Database::query($this->db, 'SELECT * FROM clients_client WHERE firm_id = ? AND id = ? FOR UPDATE', [$firmId, $data['client']])->fetch();
            if (!$client || !$client['is_active'] || $client['is_blocked_for_new_tasks']) {
                throw new InvalidFields(['client' => match (true) {
                    !$client => 'Client does not belong to this firm.',
                    !$client['is_active'] => 'Cannot create task for an inactive client.',
                    default => 'Client is blocked for new tasks (e.g. pending fees).',
                }]);
            }
            $type = Database::query($this->db, 'SELECT t.* FROM services_tasktype t JOIN services_service s ON s.id = t.service_id
                JOIN services_servicecategory c ON c.id = s.category_id WHERE t.id = ? AND c.firm_id = ? AND t.is_active = 1',
                [$data['task_type'], $firmId])->fetch();
            if (!$type) {
                throw new InvalidFields(['task_type' => 'Task type is inactive or does not belong to this firm.']);
            }
            [$year, $period] = $this->period($data, $type, $firmId, $today);
            $branch = $this->branch($firmId, $actor['id'], $data['branch'] ?? null);
            $roles = [];
            foreach (['assigned', 'leader', 'manager'] as $role) {
                $key = $role.'_user';
                $userId = $data[$key] ?? null;
                if ($userId !== null) {
                    $user = Database::query($this->db, 'SELECT is_active FROM accounts_user WHERE id = ? AND firm_id = ?',
                        [$userId, $firmId])->fetch();
                    if (!$user || !$user['is_active']) {
                        throw new InvalidFields([$key => $user ? 'User is inactive and cannot be given a task role.' : 'User not found in this firm.']);
                    }
                }
                $roles[$key.'_id'] = $userId;
            }
            $calendarYear = (int) $today->format('Y');
            Database::query($this->db, 'INSERT INTO tasks_tasksequence (firm_id, year, last_number) VALUES (?, ?, 1)
                ON DUPLICATE KEY UPDATE last_number = last_number + 1', [$firmId, $calendarYear]);
            $next = Database::query($this->db, 'SELECT last_number FROM tasks_tasksequence WHERE firm_id = ? AND year = ?',
                [$firmId, $calendarYear])->fetchColumn();
            $number = sprintf('FF-%d-%06d', $calendarYear, $next);
            $label = $period['label'] ?? ($year ? 'FY '.$year['label'] : null);
            $title = ($data['title'] ?? '') !== '' ? $data['title'] : mb_substr(implode(' · ', array_filter([$type['name'], $label, $client['name']])), 0, 255);
            $manualDue = $data['due_date'] ?? null;
            $rule = json_decode($type['default_due_rule'], true, flags: JSON_THROW_ON_ERROR);
            $due = $manualDue ?? TaskDueDate::calculate($rule, $today, $period, $year);
            $stamp = Database::timestamp();
            $task = [
                'id' => Database::uuid(), 'created_at' => $stamp, 'updated_at' => $stamp,
                'firm_id' => $firmId, 'branch_id' => $branch, 'task_number' => $number,
                'client_id' => $client['id'], 'task_type_id' => $type['id'], 'task_type_name_snapshot' => $type['name'],
                'fy_id' => $year['id'] ?? null, 'period_id' => $period['id'] ?? null,
                'title' => $title, 'description' => $data['description'] ?? '', 'status' => 'not_started',
                'priority' => $data['priority'] ?? 'normal', 'due_date' => $due, 'due_date_source' => $manualDue ? 'manual' : 'rule',
                'created_by_id' => $actor['id'], 'source' => $batchRun !== null ? 'bulk' : ($import ? 'import' : 'manual'),
                'bulk_batch_run_id' => $batchRun, 'on_hold_reason' => '', 'delete_reason' => '', 'custom_fields' => '{}',
            ] + $roles;
            try {
                Database::insert($this->db, 'tasks_task', $task);
            } catch (PDOException $error) {
                if (($error->errorInfo[1] ?? null) === 1062 && str_contains($error->getMessage(), 'unique_client_task_period')) {
                    $duplicate = implode(' / ', [$client['name'], $type['name'], $period['label'] ?? 'this period']);
                    throw new InvalidFields(['duplicate' => "A task for {$duplicate} already exists."]);
                }
                throw $error;
            }
            foreach (Database::query($this->db, 'SELECT text, sort_order, is_mandatory
                FROM services_tasktypetodotemplate WHERE task_type_id = ? ORDER BY sort_order', [$type['id']])->fetchAll() as $todo) {
                $this->add('tasks_tasktodo', $stamp, ['task_id' => $task['id'], 'source' => 'template'] + $todo);
            }
            foreach (Database::query($this->db, 'SELECT id FROM services_milestone WHERE task_type_id = ? ORDER BY sort_order',
                [$type['id']])->fetchAll(PDO::FETCH_COLUMN) as $milestone) {
                $this->add('tasks_taskmilestoneprogress', $stamp, ['task_id' => $task['id'], 'milestone_id' => $milestone, 'note' => '']);
            }
            foreach (['assigned', 'leader', 'manager'] as $role) {
                if ($recipient = $roles[$role.'_user_id']) {
                    $this->recordAssignment($actor, $task, $role, $recipient);
                }
            }
            (new TaskEvents($this->db))->audit($task, $actor, 'task.create', after: [
                'task_number' => $number, 'title' => $title, 'client' => $client['name'],
            ]);
            if ($ownsTransaction) {
                $this->db->commit();
            }

            return $task;
        } finally {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function recordAssignment(array $actor, array $task, string $role, string $recipient): void
    {
        $events = new TaskEvents($this->db);
        $events->assignment($task, $actor, $role, null, $recipient, trigger: $task['source']);
        $assigned = $role === 'assigned';
        $name = $actor['full_name'] ?? 'System';
        $events->notify($task, $actor, $assigned ? 'task_assigned' : 'role_granted', [$recipient],
            $assigned ? "{$name} assigned you {$task['task_number']}" : "You are the {$role} on {$task['task_number']}");
    }

    private function add(string $table, string $stamp, array $data): void
    {
        Database::insert($this->db, $table, ['id' => Database::uuid(), 'created_at' => $stamp, 'updated_at' => $stamp] + $data);
    }

    private function period(array $data, array $type, string $firm, DateTimeImmutable $today): array
    {
        $period = isset($data['period']) ? Database::query($this->db, 'SELECT p.* FROM periods_period p
            JOIN periods_financialyear y ON y.id = p.fy_id WHERE y.firm_id = ? AND p.id = ?',
            [$firm, $data['period']])->fetch() : null;
        if ($period === false) {
            throw new InvalidFields(['period' => 'Period does not belong to this firm.']);
        }
        $yearId = $data['fy'] ?? $period['fy_id'] ?? null;
        $year = $yearId ? Database::query($this->db, 'SELECT * FROM periods_financialyear WHERE firm_id = ? AND id = ?',
            [$firm, $yearId])->fetch() : null;
        if ($year === false) {
            throw new InvalidFields(['fy' => 'Financial year does not belong to this firm.']);
        }
        if ($period && $period['fy_id'] !== $year['id']) {
            throw new InvalidFields(['period' => 'Period does not belong to the selected financial year.']);
        }
        if (!$year && $type['requires_fy']) {
            $day = $today->format('Y-m-d');
            $year = Database::query($this->db, 'SELECT * FROM periods_financialyear WHERE firm_id = ?
                AND start_date <= ? AND end_date >= ? ORDER BY start_date DESC LIMIT 1', [$firm, $day, $day])->fetch();
            if (!$year) {
                throw new InvalidFields(['fy' => 'No financial year exists for today. Ask an admin to run FY generation.']);
            }
        }

        return [$year, $period];
    }

    private function branch(string $firm, ?string $actor, ?string $id): string
    {
        $branch = $id ? Database::query($this->db, 'SELECT id FROM accounts_branch WHERE firm_id = ? AND id = ?', [$firm, $id])->fetchColumn()
            : Database::query($this->db, 'SELECT b.id FROM accounts_branch b LEFT JOIN accounts_userbranch ub ON ub.branch_id = b.id AND ub.user_id = ?
                WHERE b.firm_id = ? ORDER BY ub.is_default DESC, b.is_default DESC, b.id LIMIT 1', [$actor, $firm])->fetchColumn();
        if (!$branch) {
            throw new InvalidFields(['branch' => 'A branch belonging to this firm is required.']);
        }

        return $branch;
    }

    private function validate(array $input): array
    {
        $fields = [];
        $errors = [];
        foreach (['client', 'task_type', 'fy', 'period', 'branch', 'assigned_user', 'leader_user', 'manager_user'] as $field) {
            $value = $input[$field] ?? null;
            if (($value === null || $value === '') && !in_array($field, ['client', 'task_type'], true)) {
                continue;
            }
            if (!is_string($value) || !preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i', $value)) {
                $errors[$field] = 'Enter a valid selection.';
            } else {
                $fields[$field] = strtolower($value);
            }
        }
        foreach (['title' => 255, 'description' => 65535] as $field => $limit) {
            $value = $input[$field] ?? '';
            if (!is_string($value) || ($field === 'description' ? strlen($value) : mb_strlen($value)) > $limit) {
                $errors[$field] = 'Enter valid '.$field.'.';
            } else {
                $fields[$field] = trim($value);
            }
        }
        $priority = $input['priority'] ?? 'normal';
        if (!in_array($priority, ['normal', 'high'], true)) {
            $errors['priority'] = 'Choose Normal or High.';
        } else {
            $fields['priority'] = $priority;
        }
        $date = $input['due_date'] ?? '';
        if ($date !== '') {
            if (!is_string($date) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $match)
                || !checkdate((int) $match[2], (int) $match[3], (int) $match[1]) || $date < '1000-01-01') {
                $errors['due_date'] = 'Date must be in YYYY-MM-DD format.';
            } else {
                $fields['due_date'] = $date;
            }
        }
        if ($errors) {
            throw new InvalidFields($errors);
        }

        return $fields;
    }
}
