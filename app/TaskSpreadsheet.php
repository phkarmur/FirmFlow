<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use PDO;

final class TaskSpreadsheet
{
    public const TEMPLATE = [
        ['Client Name', 'Client PAN', 'Task Type Code', 'Period', 'Due Date', 'Priority', 'Assignee Email'],
        ['Apex Technologies Private Limited', 'AABCA1234F', 'GSTR3B', 'Apr 2026', '2026-05-20', 'normal', ''],
        ['Ananya Sharma', '', 'ITR-IND', 'FY 2025-26', '2026-07-31', 'high', ''],
    ];

    public function __construct(private readonly PDO $db, private readonly string $panKey, private readonly TaskCreate $creator) {}

    public function import(array $actor, array $firm, array $upload): array
    {
        if (!$upload || ($upload['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
            throw new RequestProblem(400, ['error' => 'Please upload a spreadsheet file.']);
        }
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || $upload['size'] > 50 * 1024 * 1024 || !is_uploaded_file($upload['tmp_name'])) {
            throw new InvalidFields(['file' => 'The spreadsheet could not be uploaded or exceeds the 50 MB limit.']);
        }
        $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
        $created = $errors = [];
        $number = 1;
        foreach ((new SpreadsheetRows())->read($upload['tmp_name'], $extension) as $row) {
            $number++;
            try {
                $created[] = $this->creator->create($actor, $firm, $this->resolve($firm['id'], $row), import: true)['task_number'];
            } catch (InvalidFields $error) {
                $errors[] = ['row' => $number, 'error' => array_values($error->errors)[0]];
            }
        }
        (new TaskEvents($this->db))->audit($firm, $actor, 'task.bulk_import',
            after: ['imported_count' => count($created), 'error_count' => count($errors)]);

        return ['imported_count' => count($created), 'tasks' => $created, 'errors' => $errors];
    }

    public static function export(array $tasks, bool $xlsx): never
    {
        $rows = [['Task No', 'Client', 'Task type', 'FY', 'Period', 'Title', 'Status', 'Priority', 'Due date',
            'Assigned to', 'Leader', 'Manager', 'Billing', 'Blocked', 'Created']];
        foreach ($tasks as $task) {
            $rows[] = [
                $task['task_number'], $task['client_name'], $task['task_type_name'], $task['fy_label'], $task['period_label'],
                $task['title'], $task['status'], $task['priority'], $task['due_date'], $task['assigned_user'] ? $task['assigned_user_name'] : '',
                $task['leader_user_name'], $task['manager_user_name'], $task['billing_state'], $task['is_blocked'] ? 'yes' : '', substr($task['created_at'], 0, 10),
            ];
        }
        if ($xlsx) {
            SpreadsheetDownload::xlsx('tasks.xlsx', $rows);
        }

        SpreadsheetDownload::csv('tasks.csv', $rows);
    }

    private function resolve(string $firm, array $row): array
    {
        $clientName = $this->first($row, 'Client PAN', 'Client Name', 'Client');
        $typeName = $this->first($row, 'Task Type Code', 'Task Type', 'Service');
        $periodName = $this->first($row, 'Period', 'Period Label');
        $email = $this->first($row, 'Assignee Email', 'Assignee');
        $date = $this->first($row, 'Due Date', 'Due');
        $client = false;
        if ((new ClientIdentifiers())->isPan($clientName)) {
            $client = Database::query($this->db, 'SELECT id FROM clients_client WHERE firm_id=? AND pan_hash=? ORDER BY name LIMIT 1',
                [$firm, (new PanEncryption($this->panKey))->blindIndex($clientName)])->fetchColumn();
        }
        $client = $client ?: Database::query($this->db, "SELECT id FROM clients_client WHERE firm_id=? AND
            ((pan_masked<>'' AND LOWER(pan_masked)=?) OR LOWER(name)=?) ORDER BY LOWER(pan_masked)=? DESC, name LIMIT 1",
            [$firm, ...array_fill(0, 3, mb_strtolower($clientName))])->fetchColumn();
        if (!$client) {
            throw new InvalidFields(['client' => $clientName === '' ? 'Missing Client PAN or Name.' : 'Client not found.']);
        }
        $type = Database::query($this->db, "SELECT t.id FROM services_tasktype t JOIN services_service s ON s.id=t.service_id
            JOIN services_servicecategory c ON c.id=s.category_id WHERE c.firm_id=? AND ((t.code<>'' AND LOWER(t.code)=?) OR LOWER(t.name)=?)
            ORDER BY LOWER(t.code)=? DESC, t.name LIMIT 1", [$firm, ...array_fill(0, 3, mb_strtolower($typeName))])->fetchColumn();
        if (!$type) {
            throw new InvalidFields(['task_type' => $typeName === '' ? 'Missing Task Type code or name.' : "Task Type not found for '{$typeName}'."]);
        }
        $period = $periodName === '' ? null : Database::query($this->db, 'SELECT p.id, p.fy_id FROM periods_period p
            JOIN periods_financialyear y ON y.id=p.fy_id WHERE y.firm_id=? AND LOWER(p.label)=? ORDER BY p.start_date LIMIT 1',
            [$firm, mb_strtolower($periodName)])->fetch();
        $fy = $period['fy_id'] ?? Database::query($this->db, 'SELECT id FROM periods_financialyear WHERE firm_id=?
            ORDER BY start_date DESC LIMIT 1', [$firm])->fetchColumn();
        $assigned = $email === '' ? null : Database::query($this->db, 'SELECT id FROM accounts_user WHERE firm_id=? AND LOWER(email)=?',
            [$firm, mb_strtolower($email)])->fetchColumn();
        $branch = Database::query($this->db, 'SELECT id FROM accounts_branch WHERE firm_id=? ORDER BY is_default DESC, id LIMIT 1', [$firm])->fetchColumn();
        $due = null;
        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y'] as $format) {
            $parsed = $date === '' ? false : DateTimeImmutable::createFromFormat('!'.$format, $date);
            if ($parsed && $parsed->format($format) === $date) {
                $due = $parsed->format('Y-m-d');
                break;
            }
        }

        return [
            'client' => $client, 'task_type' => $type, 'period' => $period['id'] ?? null, 'fy' => $fy ?: null,
            'priority' => strtolower($this->first($row, 'Priority')) === 'high' ? 'high' : 'normal',
            'due_date' => $due, 'assigned_user' => $assigned ?: null, 'branch' => $branch ?: null,
        ];
    }

    private function first(array $row, string ...$fields): string
    {
        foreach ($fields as $field) {
            if (!empty($row[$field])) {
                return $row[$field];
            }
        }

        return '';
    }
}
