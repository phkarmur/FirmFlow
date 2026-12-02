<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use PDO;

/** Billing read models: overview, ageing, lists, documents and client statements. Firm-scoped. */
final class BillingReads
{
    /** Settled (paid + TDS) on an invoice, from allocations of active receipts. */
    public const SETTLED = '(SELECT COALESCE(SUM(a.amount), 0) FROM billing_allocations a WHERE a.invoice_id = i.id)';
    public const PAGE_SIZE = 50;

    private readonly string $firmId;

    public function __construct(private readonly PDO $db, private readonly array $firm, private readonly string $today)
    {
        $this->firmId = $firm['id'];
    }

    /** Payment state of an invoice row that carries total and settled. */
    public static function state(array $invoice, string $today): string
    {
        if ($invoice['status'] !== 'issued') {
            return $invoice['status'];
        }
        $total = BillingMoney::fromDb($invoice['total']);
        $settled = BillingMoney::fromDb($invoice['settled'] ?? 0);
        if ($settled >= $total) {
            return 'paid';
        }
        if ($invoice['due_date'] < $today) {
            return 'overdue';
        }

        return $settled > 0 ? 'partially_paid' : 'unpaid';
    }

    public const STATES = [
        'draft' => ['Draft', 'chip-outline', 'Pencil'], 'unpaid' => ['Issued', 'chip-blue', 'Send'],
        'partially_paid' => ['Partially paid', 'chip-amber', 'Hourglass'], 'overdue' => ['Overdue', 'chip-rose', 'AlertTriangle'],
        'paid' => ['Paid', 'chip-emerald', 'CheckCircle2'], 'cancelled' => ['Cancelled', 'chip', 'X'],
    ];

    public static function suggestedFee(PDO $db, string $firmId, string $clientId, ?string $taskTypeId): int
    {
        if ($taskTypeId === null) {
            return 0;
        }
        $amount = Database::query($db, "SELECT l.amount FROM billing_invoice_lines l JOIN billing_invoices i ON i.id = l.invoice_id
            WHERE l.firm_id = ? AND l.task_type_id = ? AND i.status = 'issued'
            ORDER BY (i.client_id = ?) DESC, i.invoice_date DESC, i.issued_at DESC LIMIT 1", [$firmId, $taskTypeId, $clientId])->fetchColumn();

        return $amount === false ? 0 : BillingMoney::fromDb($amount);
    }

    /** The invoice holding a task on a live line, for the task panel. */
    public static function taskInvoice(PDO $db, string $firmId, string $taskId): ?array
    {
        try {
            return Database::query($db, 'SELECT i.id, i.invoice_number, i.status FROM billing_invoice_lines l
                JOIN billing_invoices i ON i.id = l.invoice_id WHERE l.firm_id = ? AND l.task_id = ? AND l.live = 1 LIMIT 1',
                [$firmId, $taskId])->fetch() ?: null;
        } catch (\PDOException) {
            return null; // billing tables not migrated yet
        }
    }

    public function clients(): array
    {
        return Database::query($this->db, 'SELECT id, name, gstin, state_code, is_active FROM clients_client WHERE firm_id = ?
            ORDER BY is_active DESC, name', [$this->firmId])->fetchAll();
    }

    public function client(string $id): ?array
    {
        return Database::query($this->db, 'SELECT * FROM clients_client WHERE id = ? AND firm_id = ?', [$id, $this->firmId])->fetch() ?: null;
    }

    /* ------------------------------------------------------------------ overview */

    public function overview(): array
    {
        [$fyStart, $fyEnd] = BillingMoney::fyRange($this->today, (int) $this->firm['fy_start_month']);
        $monthStart = substr($this->today, 0, 8).'01';
        $open = $this->openInvoices();
        $outstanding = $overdue = 0;
        $clients = [];
        foreach ($open as $invoice) {
            $balance = $invoice['balance'];
            $outstanding += $balance;
            $late = (int) (new DateTimeImmutable($invoice['due_date']))->diff(new DateTimeImmutable($this->today))->format('%r%a');
            if ($late > 0) {
                $overdue += $balance;
            }
            $bucket = match (true) {
                $late <= 0 => 'current', $late <= 30 => 'd30', $late <= 60 => 'd60', $late <= 90 => 'd90', default => 'd90plus',
            };
            $clients[$invoice['client_id']] ??= ['client_id' => $invoice['client_id'], 'client_name' => $invoice['client_name'],
                'current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'd90plus' => 0, 'total' => 0, 'advance' => 0, 'invoices' => 0, 'oldest_due' => null];
            $clients[$invoice['client_id']][$bucket] += $balance;
            $clients[$invoice['client_id']]['total'] += $balance;
            $clients[$invoice['client_id']]['invoices']++;
            $clients[$invoice['client_id']]['oldest_due'] ??= $invoice['due_date'];
        }
        foreach ($this->advances() as $clientId => $advance) {
            if (isset($clients[$clientId])) {
                $clients[$clientId]['advance'] = $advance['amount'];
            }
        }
        $ageing = array_values($clients);
        usort($ageing, static fn (array $a, array $b): int => strcasecmp($a['client_name'], $b['client_name']));
        $debtors = array_values($clients);
        usort($debtors, static fn (array $a, array $b): int => $b['total'] <=> $a['total'] ?: strcasecmp($a['client_name'], $b['client_name']));
        $totals = ['current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'd90plus' => 0, 'total' => 0, 'advance' => 0];
        foreach ($ageing as $row) {
            foreach ($totals as $key => $value) {
                $totals[$key] += $row[$key];
            }
        }

        $unbilled = (int) Database::query($this->db, "SELECT COUNT(*) FROM tasks_task t WHERE t.firm_id = ? AND t.status = 'completed'
            AND t.billing_state = 'unbilled'", [$this->firmId])->fetchColumn();
        $collected = Database::query($this->db, "SELECT COALESCE(SUM(amount), 0) AS amount, COALESCE(SUM(tds_amount), 0) AS tds, COUNT(*) AS receipts
            FROM billing_receipts WHERE firm_id = ? AND status = 'active' AND receipt_date BETWEEN ? AND ?",
            [$this->firmId, $monthStart, $this->today])->fetch();
        $invoiced = Database::query($this->db, "SELECT COALESCE(SUM(total), 0) AS total, COUNT(*) AS invoices FROM billing_invoices
            WHERE firm_id = ? AND status = 'issued' AND invoice_date BETWEEN ? AND ?", [$this->firmId, $fyStart, $fyEnd])->fetch();
        $drafts = (int) Database::query($this->db, "SELECT COUNT(*) FROM billing_invoices WHERE firm_id = ? AND status = 'draft'", [$this->firmId])->fetchColumn();

        return [
            'outstanding' => $outstanding, 'overdue' => $overdue, 'open_invoices' => count($open), 'unbilled' => $unbilled, 'drafts' => $drafts,
            'collected' => BillingMoney::fromDb($collected['amount']), 'collected_tds' => BillingMoney::fromDb($collected['tds']),
            'receipts_this_month' => (int) $collected['receipts'], 'invoiced_fy' => BillingMoney::fromDb($invoiced['total']),
            'invoices_fy' => (int) $invoiced['invoices'], 'fy_label' => BillingMoney::fyLabel($this->today, (int) $this->firm['fy_start_month']),
            'ageing' => $ageing, 'ageing_totals' => $totals, 'debtors' => array_slice($debtors, 0, 10),
        ];
    }

    /** Issued invoices with a balance, oldest first, optionally for one client. Amounts in paise. */
    public function openInvoices(?string $clientId = null): array
    {
        $rows = Database::query($this->db, 'SELECT i.id, i.client_id, i.client_name, i.invoice_number, i.invoice_date, i.due_date, i.total, '
            .self::SETTLED.' AS settled FROM billing_invoices i WHERE i.firm_id = ? AND i.status = \'issued\''
            .($clientId ? ' AND i.client_id = ?' : '').' ORDER BY i.invoice_date, i.sequence_no, i.id',
            $clientId ? [$this->firmId, $clientId] : [$this->firmId])->fetchAll();
        $open = [];
        foreach ($rows as $row) {
            $row['total_paise'] = BillingMoney::fromDb($row['total']);
            $row['settled_paise'] = BillingMoney::fromDb($row['settled']);
            $row['balance'] = $row['total_paise'] - $row['settled_paise'];
            if ($row['balance'] > 0) {
                $open[] = $row;
            }
        }

        return $open;
    }

    /** Unallocated credit (amount + TDS − allocations) of active receipts, per client. */
    public function advances(?string $clientId = null): array
    {
        $rows = Database::query($this->db, 'SELECT r.client_id, r.id, r.receipt_number, r.receipt_date, r.amount + r.tds_amount
                - (SELECT COALESCE(SUM(a.amount), 0) FROM billing_allocations a WHERE a.receipt_id = r.id) AS unallocated
            FROM billing_receipts r WHERE r.firm_id = ? AND r.status = \'active\''.($clientId ? ' AND r.client_id = ?' : '')
            .' ORDER BY r.receipt_date, r.receipt_number', $clientId ? [$this->firmId, $clientId] : [$this->firmId])->fetchAll();
        $byClient = [];
        foreach ($rows as $row) {
            $left = BillingMoney::fromDb($row['unallocated']);
            if ($left <= 0) {
                continue;
            }
            $byClient[$row['client_id']] ??= ['amount' => 0, 'receipts' => []];
            $byClient[$row['client_id']]['amount'] += $left;
            $byClient[$row['client_id']]['receipts'][] = $row + ['unallocated_paise' => $left];
        }

        return $byClient;
    }

    /* ------------------------------------------------------------------ unbilled */

    public function unbilled(string $state = 'unbilled', ?string $clientId = null): array
    {
        $bind = [$this->firmId, $state];
        $where = '';
        if ($clientId) {
            $where = ' AND t.client_id = ?';
            $bind[] = $clientId;
        }
        $rows = Database::query($this->db, "SELECT t.id, t.task_number, t.title, t.client_id, t.task_type_id, t.completed_at, t.due_date,
                t.task_type_name_snapshot, c.name AS client_name, c.gstin, p.label AS period_label, f.label AS fy_label, k.is_billable_default,
                s.name AS service_name, li.invoice_id AS draft_invoice_id
            FROM tasks_task t JOIN clients_client c ON c.id = t.client_id
            JOIN services_tasktype k ON k.id = t.task_type_id JOIN services_service s ON s.id = k.service_id
            LEFT JOIN periods_period p ON p.id = t.period_id LEFT JOIN periods_financialyear f ON f.id = t.fy_id
            LEFT JOIN billing_invoice_lines li ON li.live_task_id = t.id
            WHERE t.firm_id = ? AND t.status = 'completed' AND t.billing_state = ?{$where}
            ORDER BY c.name, c.id, t.completed_at, t.task_number", $bind)->fetchAll();
        $today = new DateTimeImmutable($this->today);
        $groups = [];
        foreach ($rows as $row) {
            $row['age_days'] = $row['completed_at'] ? (int) (new DateTimeImmutable(substr($row['completed_at'], 0, 10)))->diff($today)->format('%a') : null;
            $row['suggested'] = BillingReads::suggestedFee($this->db, $this->firmId, $row['client_id'], $row['task_type_id']);
            $groups[$row['client_id']] ??= ['client_id' => $row['client_id'], 'client_name' => $row['client_name'], 'gstin' => $row['gstin'], 'tasks' => []];
            $groups[$row['client_id']]['tasks'][] = $row;
        }

        return array_values($groups);
    }

    /* ------------------------------------------------------------------ invoices */

    public function invoices(array $filters, bool $all = false): array
    {
        [$where, $bind] = $this->invoiceFilter($filters);
        $count = (int) Database::query($this->db, "SELECT COUNT(*) FROM billing_invoices i WHERE {$where}", $bind)->fetchColumn();
        $page = max(1, (int) (is_scalar($filters['page'] ?? null) ? $filters['page'] : 1));
        $pages = max(1, (int) ceil($count / self::PAGE_SIZE));
        $page = min($page, $pages);
        $limit = $all ? '' : ' LIMIT '.self::PAGE_SIZE.' OFFSET '.(($page - 1) * self::PAGE_SIZE);
        $rows = Database::query($this->db, 'SELECT i.*, '.self::SETTLED." AS settled FROM billing_invoices i WHERE {$where}
            ORDER BY (i.status = 'draft') DESC, i.invoice_date DESC, i.sequence_no DESC, i.created_at DESC{$limit}", $bind)->fetchAll();
        $sums = Database::query($this->db, 'SELECT COALESCE(SUM(i.total), 0) AS total, COALESCE(SUM('.self::SETTLED.'), 0) AS settled
            FROM billing_invoices i WHERE '.$where." AND i.status = 'issued'", $bind)->fetch();
        foreach ($rows as &$row) {
            $row['state'] = self::state($row, $this->today);
            $row['balance'] = $row['status'] === 'issued' ? BillingMoney::fromDb($row['total']) - BillingMoney::fromDb($row['settled']) : 0;
        }

        return ['rows' => $rows, 'count' => $count, 'page' => $page, 'pages' => $pages,
            'sum_total' => BillingMoney::fromDb($sums['total']), 'sum_balance' => BillingMoney::fromDb($sums['total']) - BillingMoney::fromDb($sums['settled'])];
    }

    private function invoiceFilter(array $filters): array
    {
        $where = 'i.firm_id = ?';
        $bind = [$this->firmId];
        $value = static fn (string $key): string => is_string($filters[$key] ?? null) ? trim($filters[$key]) : '';
        if ($client = $value('client')) {
            $where .= ' AND i.client_id = ?';
            $bind[] = $client;
        }
        if ($search = $value('search')) {
            $where .= ' AND (i.invoice_number LIKE ? OR i.client_name LIKE ?)';
            $like = '%'.addcslashes($search, '%_\\').'%';
            array_push($bind, $like, $like);
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value($key))) {
                $where .= " AND i.invoice_date {$operator} ?";
                $bind[] = $value($key);
            }
        }
        $settled = self::SETTLED;
        $where .= match ($value('status')) {
            'draft' => " AND i.status = 'draft'",
            'cancelled' => " AND i.status = 'cancelled'",
            'open' => " AND i.status = 'issued' AND {$settled} < i.total",
            'overdue' => " AND i.status = 'issued' AND {$settled} < i.total AND i.due_date < '".$this->today."'",
            'partially_paid' => " AND i.status = 'issued' AND {$settled} > 0 AND {$settled} < i.total",
            'paid' => " AND i.status = 'issued' AND {$settled} >= i.total",
            'issued' => " AND i.status = 'issued'",
            default => '',
        };

        return [$where, $bind];
    }

    public function invoice(string $id): ?array
    {
        $invoice = Database::query($this->db, 'SELECT i.*, '.self::SETTLED.' AS settled, ui.full_name AS issued_by_name, uc.full_name AS cancelled_by_name,
                c.name AS live_client_name, c.gstin AS live_gstin, c.state_code AS live_state_code, c.address AS live_address, c.email AS client_email
            FROM billing_invoices i JOIN clients_client c ON c.id = i.client_id
            LEFT JOIN accounts_user ui ON ui.id = i.issued_by_id LEFT JOIN accounts_user uc ON uc.id = i.cancelled_by_id
            WHERE i.id = ? AND i.firm_id = ?', [$id, $this->firmId])->fetch();
        if (!$invoice) {
            return null;
        }
        $invoice['lines'] = Database::query($this->db, 'SELECT l.*, t.task_number, t.completed_at FROM billing_invoice_lines l
            LEFT JOIN tasks_task t ON t.id = l.task_id AND t.firm_id = l.firm_id WHERE l.invoice_id = ? AND l.firm_id = ? ORDER BY l.position',
            [$id, $this->firmId])->fetchAll();
        $invoice['allocations'] = Database::query($this->db, 'SELECT a.amount, a.created_at, r.id AS receipt_id, r.receipt_number, r.receipt_date,
                r.mode, r.reference, r.amount AS receipt_amount, r.tds_amount
            FROM billing_allocations a JOIN billing_receipts r ON r.id = a.receipt_id WHERE a.invoice_id = ? AND a.firm_id = ?
            ORDER BY r.receipt_date, r.receipt_number', [$id, $this->firmId])->fetchAll();
        $invoice['state'] = self::state($invoice, $this->today);
        $invoice['balance'] = $invoice['status'] === 'issued' ? BillingMoney::fromDb($invoice['total']) - BillingMoney::fromDb($invoice['settled']) : 0;

        return $invoice;
    }

    public static function invoiceResource(array $invoice): array
    {
        $money = ['subtotal', 'discount', 'taxable_value', 'non_taxable', 'cgst', 'sgst', 'igst', 'total', 'settled'];
        $out = array_intersect_key($invoice, array_flip(['id', 'client_id', 'client_name', 'client_gstin', 'client_state_code', 'status', 'state',
            'invoice_number', 'fy_label', 'invoice_date', 'due_date', 'payment_terms_days', 'tax_mode', 'gst_rate', 'place_of_supply', 'notes',
            'cancel_reason', 'issued_at', 'cancelled_at', 'created_at', ...$money]));
        $out['balance'] = BillingMoney::toDb($invoice['balance'] ?? 0);
        if (isset($invoice['lines'])) {
            $out['lines'] = array_map(static fn (array $line): array => [
                'id' => $line['id'], 'position' => (int) $line['position'], 'task_id' => $line['task_id'], 'task_number' => $line['task_number'] ?? null,
                'service_id' => $line['service_id'], 'description' => $line['description'], 'sac' => $line['sac'],
                'is_taxable' => (bool) $line['is_taxable'], 'amount' => $line['amount'],
            ], $invoice['lines']);
        }
        if (isset($invoice['allocations'])) {
            $out['allocations'] = array_map(static fn (array $row): array => array_intersect_key($row,
                array_flip(['receipt_id', 'receipt_number', 'receipt_date', 'amount'])), $invoice['allocations']);
        }

        return $out;
    }

    /* ------------------------------------------------------------------ receipts */

    public function receipts(array $filters): array
    {
        $where = 'r.firm_id = ?';
        $bind = [$this->firmId];
        $value = static fn (string $key): string => is_string($filters[$key] ?? null) ? trim($filters[$key]) : '';
        if ($client = $value('client')) {
            $where .= ' AND r.client_id = ?';
            $bind[] = $client;
        }
        if ($search = $value('search')) {
            $where .= ' AND (r.receipt_number LIKE ? OR c.name LIKE ? OR r.reference LIKE ?)';
            $like = '%'.addcslashes($search, '%_\\').'%';
            array_push($bind, $like, $like, $like);
        }
        if (in_array($value('status'), ['active', 'cancelled'], true)) {
            $where .= ' AND r.status = ?';
            $bind[] = $value('status');
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value($key))) {
                $where .= " AND r.receipt_date {$operator} ?";
                $bind[] = $value($key);
            }
        }
        $from = "FROM billing_receipts r JOIN clients_client c ON c.id = r.client_id WHERE {$where}";
        $count = (int) Database::query($this->db, "SELECT COUNT(*) {$from}", $bind)->fetchColumn();
        $pages = max(1, (int) ceil($count / self::PAGE_SIZE));
        $page = min($pages, max(1, (int) (is_scalar($filters['page'] ?? null) ? $filters['page'] : 1)));
        $rows = Database::query($this->db, "SELECT r.*, c.name AS client_name,
                (SELECT COALESCE(SUM(a.amount), 0) FROM billing_allocations a WHERE a.receipt_id = r.id) AS allocated,
                (SELECT GROUP_CONCAT(i.invoice_number ORDER BY i.invoice_date SEPARATOR ', ') FROM billing_allocations a
                    JOIN billing_invoices i ON i.id = a.invoice_id WHERE a.receipt_id = r.id) AS invoice_numbers
            {$from} ORDER BY r.receipt_date DESC, r.created_at DESC LIMIT ".self::PAGE_SIZE.' OFFSET '.(($page - 1) * self::PAGE_SIZE), $bind)->fetchAll();
        $sums = Database::query($this->db, "SELECT COALESCE(SUM(r.amount), 0) AS amount, COALESCE(SUM(r.tds_amount), 0) AS tds {$from} AND r.status = 'active'",
            $bind)->fetch();

        return ['rows' => $rows, 'count' => $count, 'page' => $page, 'pages' => $pages,
            'sum_amount' => BillingMoney::fromDb($sums['amount']), 'sum_tds' => BillingMoney::fromDb($sums['tds'])];
    }

    public function receipt(string $id): ?array
    {
        $receipt = Database::query($this->db, 'SELECT r.*, c.name AS client_name, c.gstin AS client_gstin, uc.full_name AS cancelled_by_name,
                ub.full_name AS created_by_name
            FROM billing_receipts r JOIN clients_client c ON c.id = r.client_id
            LEFT JOIN accounts_user uc ON uc.id = r.cancelled_by_id LEFT JOIN accounts_user ub ON ub.id = r.created_by_id
            WHERE r.id = ? AND r.firm_id = ?', [$id, $this->firmId])->fetch();
        if (!$receipt) {
            return null;
        }
        $receipt['allocations'] = Database::query($this->db, 'SELECT a.amount, i.id AS invoice_id, i.invoice_number, i.invoice_date, i.due_date, i.total
            FROM billing_allocations a JOIN billing_invoices i ON i.id = a.invoice_id WHERE a.receipt_id = ? AND a.firm_id = ?
            ORDER BY i.invoice_date, i.sequence_no', [$id, $this->firmId])->fetchAll();
        $allocated = array_sum(array_map(static fn (array $row): int => BillingMoney::fromDb($row['amount']), $receipt['allocations']));
        $receipt['credit'] = BillingMoney::fromDb($receipt['amount']) + BillingMoney::fromDb($receipt['tds_amount']);
        $receipt['allocated_paise'] = $allocated;
        $receipt['unallocated'] = $receipt['status'] === 'active' ? $receipt['credit'] - $allocated : 0;

        return $receipt;
    }

    /* ------------------------------------------------------------------ statement */

    /**
     * Ledger of issued invoices (debit), receipts and TDS credits (credit) with a running balance.
     * Cancelled invoices and receipts are left out: they no longer move the balance.
     */
    public function statement(string $clientId, ?string $from, ?string $to): array
    {
        $entries = [];
        $invoices = Database::query($this->db, "SELECT id, invoice_number, invoice_date, due_date, total, created_at FROM billing_invoices
            WHERE firm_id = ? AND client_id = ? AND status = 'issued'", [$this->firmId, $clientId])->fetchAll();
        foreach ($invoices as $row) {
            $entries[] = ['date' => $row['invoice_date'], 'order' => 1, 'stamp' => $row['created_at'], 'type' => 'invoice', 'id' => $row['id'],
                'reference' => $row['invoice_number'], 'description' => 'Tax invoice', 'due_date' => $row['due_date'], 'debit' => BillingMoney::fromDb($row['total']), 'credit' => 0];
        }
        $receipts = Database::query($this->db, "SELECT id, receipt_number, receipt_date, amount, tds_amount, mode, reference, cheque_number, created_at
            FROM billing_receipts WHERE firm_id = ? AND client_id = ? AND status = 'active'", [$this->firmId, $clientId])->fetchAll();
        foreach ($receipts as $row) {
            $detail = (Billing::MODES[$row['mode']] ?? $row['mode']).($row['cheque_number'] !== '' ? ' #'.$row['cheque_number'] : '')
                .($row['reference'] !== '' ? ' · '.$row['reference'] : '');
            $entries[] = ['date' => $row['receipt_date'], 'order' => 2, 'stamp' => $row['created_at'], 'type' => 'receipt', 'id' => $row['id'],
                'reference' => $row['receipt_number'], 'description' => 'Payment received · '.$detail, 'debit' => 0, 'credit' => BillingMoney::fromDb($row['amount'])];
            if (BillingMoney::fromDb($row['tds_amount']) > 0) {
                $entries[] = ['date' => $row['receipt_date'], 'order' => 3, 'stamp' => $row['created_at'], 'type' => 'tds', 'id' => $row['id'],
                    'reference' => $row['receipt_number'], 'description' => 'TDS deducted by client (194J)', 'debit' => 0, 'credit' => BillingMoney::fromDb($row['tds_amount'])];
            }
        }
        // Invoices first on a day, then each receipt followed by its own TDS credit.
        usort($entries, static fn (array $a, array $b): int => [$a['date'], min($a['order'], 2), $a['stamp'], $a['order']]
            <=> [$b['date'], min($b['order'], 2), $b['stamp'], $b['order']]);
        $opening = 0;
        $rows = [];
        $debits = $credits = 0;
        foreach ($entries as $entry) {
            if ($from !== null && $entry['date'] < $from) {
                $opening += $entry['debit'] - $entry['credit'];
                continue;
            }
            if ($to !== null && $entry['date'] > $to) {
                continue;
            }
            $rows[] = $entry;
        }
        $balance = $opening;
        foreach ($rows as &$row) {
            $balance += $row['debit'] - $row['credit'];
            $debits += $row['debit'];
            $credits += $row['credit'];
            $row['balance'] = $balance;
        }

        return ['opening' => $opening, 'rows' => $rows, 'debits' => $debits, 'credits' => $credits, 'closing' => $balance,
            'open_invoices' => $this->openInvoices($clientId), 'advance' => $this->advances($clientId)[$clientId]['amount'] ?? 0];
    }
}
