<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Billing writes: settings, invoices (draft → issued → cancelled), receipts and allocations.
 * Every query is scoped by firm. Number assignment and allocation run in a transaction with
 * the sequence, invoice, receipt and task rows locked FOR UPDATE.
 */
final class Billing
{
    public const MODES = ['bank_transfer' => 'Bank transfer', 'upi' => 'UPI', 'cheque' => 'Cheque', 'cash' => 'Cash'];
    public const TAX_MODES = ['intra' => 'CGST + SGST', 'inter' => 'IGST', 'none' => 'No GST'];
    private const MAX_LINES = 100;

    private readonly string $firmId;

    public function __construct(private readonly PDO $db, private readonly array $firm, private readonly array $actor)
    {
        $this->firmId = $firm['id'];
    }

    public function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone($this->firm['timezone'])))->format('Y-m-d');
    }

    /* ------------------------------------------------------------------ settings */

    public const SETTING_DEFAULTS = [
        'invoice_prefix' => 'INV', 'receipt_prefix' => 'RCT', 'gst_registered' => 1, 'firm_gstin' => '', 'firm_pan' => '',
        'state_code' => '', 'address' => '', 'phone' => '', 'email' => '', 'bank_name' => '', 'bank_account_name' => '',
        'bank_account_number' => '', 'bank_ifsc' => '', 'bank_branch' => '', 'upi_id' => '', 'default_gst_rate' => '18.00',
        'default_sac' => '998221', 'payment_terms_days' => 15, 'terms' => '', 'signatory' => '',
    ];

    public function settings(): array
    {
        $row = Database::query($this->db, 'SELECT * FROM billing_settings WHERE firm_id = ?', [$this->firmId])->fetch();
        $settings = ($row ?: []) + self::SETTING_DEFAULTS;
        $settings['effective_state'] = $settings['state_code'] !== '' ? $settings['state_code'] : self::gstinState($settings['firm_gstin']);
        $fy = BillingMoney::fyLabel($this->today(), (int) $this->firm['fy_start_month']);
        $settings['current_fy'] = $fy;
        $settings['next_invoice_number'] = $this->peekSequence('invoice', $fy);

        return $settings;
    }

    public function saveSettings(array $input): array
    {
        $data = [];
        $text = ['invoice_prefix' => 20, 'receipt_prefix' => 20, 'firm_gstin' => 15, 'firm_pan' => 10, 'state_code' => 2, 'address' => 1000,
            'phone' => 25, 'email' => 254, 'bank_name' => 100, 'bank_account_name' => 150, 'bank_account_number' => 34, 'bank_ifsc' => 11,
            'bank_branch' => 100, 'upi_id' => 100, 'default_sac' => 8, 'terms' => 2000, 'signatory' => 150];
        $errors = [];
        foreach ($text as $field => $max) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $value = $input[$field] ?? '';
            if (!is_string($value) || mb_strlen(trim($value)) > $max) {
                $errors[$field] = 'Enter at most '.$max.' characters.';
                continue;
            }
            $data[$field] = trim($value);
        }
        foreach (['firm_gstin', 'firm_pan', 'bank_ifsc', 'invoice_prefix', 'receipt_prefix'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = strtoupper($data[$field]);
            }
        }
        foreach (['invoice_prefix', 'receipt_prefix'] as $field) {
            if (isset($data[$field]) && !preg_match('~\A[A-Z0-9][A-Z0-9\-]{0,19}\z~', $data[$field])) {
                $errors[$field] = 'Use letters, digits and hyphens (the FY and number are added after a slash).';
            }
        }
        if (($data['firm_gstin'] ?? '') !== '' && !self::validGstin($data['firm_gstin'])) {
            $errors['firm_gstin'] = 'Enter a valid 15-character GSTIN.';
        }
        if (($data['firm_pan'] ?? '') !== '' && !preg_match('/\A[A-Z]{5}\d{4}[A-Z]\z/', $data['firm_pan'])) {
            $errors['firm_pan'] = 'Enter a valid PAN.';
        }
        if (($data['state_code'] ?? '') !== '' && !isset(BillingMoney::STATES[$data['state_code']])) {
            $errors['state_code'] = 'Choose a valid GST state.';
        }
        if (($data['default_sac'] ?? '') !== '' && !preg_match('/\A\d{4,8}\z/', $data['default_sac'])) {
            $errors['default_sac'] = 'SAC is 4 to 8 digits, e.g. 998221.';
        }
        if (($data['bank_ifsc'] ?? '') !== '' && !preg_match('/\A[A-Z]{4}0[A-Z0-9]{6}\z/', $data['bank_ifsc'])) {
            $errors['bank_ifsc'] = 'Enter a valid 11-character IFSC.';
        }
        if (($data['email'] ?? '') !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if (array_key_exists('default_gst_rate', $input)) {
            $rate = BillingMoney::parse($input['default_gst_rate']);
            if ($rate === null || $rate > 10000) {
                $errors['default_gst_rate'] = 'Enter a GST rate between 0 and 100.';
            } else {
                $data['default_gst_rate'] = BillingMoney::toDb($rate);
            }
        }
        if (array_key_exists('payment_terms_days', $input)) {
            $days = filter_var($input['payment_terms_days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 365]]);
            $days === false ? $errors['payment_terms_days'] = 'Enter 0 to 365 days.' : $data['payment_terms_days'] = $days;
        }
        if (array_key_exists('gst_registered', $input)) {
            $data['gst_registered'] = (int) TaskInput::boolean($input, 'gst_registered');
        }
        $next = null;
        if (array_key_exists('next_invoice_number', $input) && $input['next_invoice_number'] !== '' && $input['next_invoice_number'] !== null) {
            $next = filter_var($input['next_invoice_number'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 9_999_999]]);
            if ($next === false) {
                $errors['next_invoice_number'] = 'Enter a whole number from 1.';
            }
        }
        if ($errors) {
            throw new InvalidFields($errors);
        }
        if (($data['firm_gstin'] ?? '') !== '' && ($data['state_code'] ?? $this->settings()['state_code']) === '') {
            $data['state_code'] = self::gstinState($data['firm_gstin']);
        }

        return $this->transaction(function () use ($data, $next): array {
            $before = Database::query($this->db, 'SELECT * FROM billing_settings WHERE firm_id = ? FOR UPDATE', [$this->firmId])->fetch() ?: null;
            $now = Database::timestamp();
            if ($before === null) {
                Database::insert($this->db, 'billing_settings', array_merge(
                    self::SETTING_DEFAULTS, $data, ['firm_id' => $this->firmId, 'created_at' => $now, 'updated_at' => $now]));
            } elseif ($data) {
                $sets = implode(', ', array_map(static fn (string $column): string => '`'.$column.'` = ?', array_keys($data)));
                Database::query($this->db, "UPDATE billing_settings SET {$sets}, updated_at = ? WHERE firm_id = ?",
                    [...array_values($data), $now, $this->firmId]);
            }
            if ($next !== null) {
                $fy = BillingMoney::fyLabel($this->today(), (int) $this->firm['fy_start_month']);
                $this->lockSequence('invoice', $fy);
                $used = (int) Database::query($this->db, 'SELECT COALESCE(MAX(sequence_no), 0) FROM billing_invoices
                    WHERE firm_id = ? AND fy_label = ? AND sequence_no IS NOT NULL', [$this->firmId, $fy])->fetchColumn();
                if ($next <= $used) {
                    throw new InvalidFields(['next_invoice_number' => "Number {$used} is already used in FY {$fy}. Choose ".($used + 1).' or higher.']);
                }
                Database::query($this->db, 'UPDATE billing_sequences SET next_number = ?, updated_at = ? WHERE firm_id = ? AND kind = ? AND fy_label = ?',
                    [$next, $now, $this->firmId, 'invoice', $fy]);
                $data['next_invoice_number'] = $next;
            }
            $this->audit('billing.settings.update', 'BillingSettings', $this->firmId, $before ? array_intersect_key($before, $data) : null, $data);

            return ['message' => 'Billing settings saved.'];
        });
    }

    /* ------------------------------------------------------------------ invoices */

    /** Create (no id) or update a draft. With then_issue the draft is issued in the same transaction. */
    public function saveInvoice(array $input, ?string $id = null): array
    {
        $settings = $this->settings();
        $issueNow = filter_var($input['then_issue'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return $this->transaction(function () use ($input, $id, $settings, $issueNow): array {
            $now = Database::timestamp();
            if ($id !== null) {
                $invoice = $this->lockInvoice($id);
                if ($invoice['status'] !== 'draft') {
                    throw new RequestProblem(409, ['detail' => 'Only draft invoices can be edited.']);
                }
                $clientId = $invoice['client_id'];
                if (isset($input['client_id']) && $input['client_id'] !== $clientId) {
                    throw new InvalidFields(['client_id' => 'The client of a saved draft cannot change. Delete the draft and start again.']);
                }
            } else {
                $clientId = TaskInput::id($input, 'client_id');
            }
            $client = $this->client($clientId);
            $header = $this->invoiceHeader($input, $settings, $client);
            $lines = $this->invoiceLines($input['lines'] ?? null, $clientId, $id, $settings);
            $totals = self::totals($lines, $header['discount'], $header['rate'], $header['tax_mode']);
            $record = [
                'invoice_date' => $header['invoice_date'], 'due_date' => $header['due_date'], 'payment_terms_days' => $header['terms'],
                'tax_mode' => $header['tax_mode'], 'gst_rate' => BillingMoney::toDb($header['tax_mode'] === 'none' ? 0 : $header['rate']),
                'place_of_supply' => $header['place_of_supply'], 'client_name' => $client['name'], 'client_gstin' => $client['gstin'],
                'client_state_code' => $client['state_code'] !== '' ? $client['state_code'] : self::gstinState($client['gstin']),
                'client_address' => $client['address'], 'notes' => $header['notes'], 'updated_at' => $now,
            ] + array_map([BillingMoney::class, 'toDb'], $totals);
            if ($id === null) {
                $id = Database::uuid();
                Database::insert($this->db, 'billing_invoices', $record + [
                    'id' => $id, 'firm_id' => $this->firmId, 'client_id' => $clientId, 'status' => 'draft', 'cancel_reason' => '',
                    'created_by_id' => $this->actor['id'], 'created_at' => $now,
                ]);
                $action = 'billing.invoice.create';
            } else {
                $sets = implode(', ', array_map(static fn (string $column): string => '`'.$column.'` = ?', array_keys($record)));
                Database::query($this->db, "UPDATE billing_invoices SET {$sets} WHERE id = ? AND firm_id = ?", [...array_values($record), $id, $this->firmId]);
                Database::query($this->db, 'DELETE FROM billing_invoice_lines WHERE invoice_id = ? AND firm_id = ?', [$id, $this->firmId]);
                $action = 'billing.invoice.update';
            }
            $this->insertLines($id, $lines, $now);
            $this->audit($action, 'Invoice', $id, null, ['client_id' => $clientId, 'lines' => count($lines), 'total' => BillingMoney::toDb($totals['total'])]);
            $result = ['id' => $id, 'status' => 'draft', 'invoice_number' => null, 'total' => BillingMoney::toDb($totals['total']),
                'message' => 'Draft saved.'];
            if ($issueNow) {
                $result = $this->issueLocked($id) + $result;
                $result['message'] = 'Invoice '.$result['invoice_number'].' issued.';
            }

            return $result;
        });
    }

    public function issue(string $id): array
    {
        return $this->transaction(fn (): array => $this->issueLocked($id) + ['message' => 'Invoice issued.']);
    }

    /** Runs inside a transaction: re-checks the draft and its tasks, then takes the next number. */
    private function issueLocked(string $id): array
    {
        $invoice = $this->lockInvoice($id);
        if ($invoice['status'] !== 'draft') {
            throw new RequestProblem(409, ['detail' => 'Only a draft invoice can be issued.']);
        }
        $lines = Database::query($this->db, 'SELECT * FROM billing_invoice_lines WHERE invoice_id = ? AND firm_id = ? ORDER BY position',
            [$id, $this->firmId])->fetchAll();
        if (!$lines) {
            throw new InvalidFields(['lines' => 'Add at least one line before issuing.']);
        }
        foreach ($lines as $line) {
            if (BillingMoney::fromDb($line['amount']) <= 0) {
                throw new InvalidFields(['lines' => 'Every line needs an amount above zero before issuing ("'.$line['description'].'").']);
            }
        }
        $taskIds = array_values(array_filter(array_column($lines, 'task_id')));
        if ($taskIds) {
            $tasks = $this->lockTasks($taskIds);
            foreach ($taskIds as $taskId) {
                $task = $tasks[$taskId] ?? null;
                if (!$task || $task['client_id'] !== $invoice['client_id'] || $task['status'] !== 'completed' || $task['billing_state'] !== 'unbilled') {
                    throw new InvalidFields(['lines' => 'Task '.($task['task_number'] ?? $taskId).' is no longer a completed, unbilled task of this client.']);
                }
            }
        }
        // Re-take the client snapshot and recompute tax, in case the client or settings changed since the draft was saved.
        $client = $this->client($invoice['client_id']);
        $settings = $this->settings();
        $mode = $invoice['tax_mode'] === 'none' ? 'none' : self::taxMode($settings, $client, true)[0];
        $state = self::taxMode($settings, $client, $mode !== 'none')[1];
        $typed = array_map(static fn (array $line): array => ['amount' => BillingMoney::fromDb($line['amount']), 'is_taxable' => (bool) $line['is_taxable']], $lines);
        $totals = self::totals($typed, BillingMoney::fromDb($invoice['discount']), BillingMoney::rateHundredths($invoice['gst_rate']), $mode);
        if ($totals['total'] <= 0) {
            throw new InvalidFields(['lines' => 'The invoice total must be above zero.']);
        }

        $fy = BillingMoney::fyLabel($invoice['invoice_date'], (int) $this->firm['fy_start_month']);
        $prefix = $settings['invoice_prefix'] ?: 'INV';
        [$sequence, $number] = $this->takeNumber('invoice', $fy, $prefix, 'billing_invoices', 'invoice_number');
        $now = Database::timestamp();
        Database::query($this->db, 'UPDATE billing_invoices SET status = ?, invoice_number = ?, fy_label = ?, sequence_no = ?, tax_mode = ?,
            place_of_supply = ?, client_name = ?, client_gstin = ?, client_state_code = ?, client_address = ?, subtotal = ?, discount = ?,
            taxable_value = ?, non_taxable = ?, cgst = ?, sgst = ?, igst = ?, total = ?, issued_at = ?, issued_by_id = ?, updated_at = ?
            WHERE id = ? AND firm_id = ?', [
            'issued', $number, $fy, $sequence, $mode, $state, $client['name'], $client['gstin'],
            $client['state_code'] !== '' ? $client['state_code'] : self::gstinState($client['gstin']), $client['address'],
            ...array_map([BillingMoney::class, 'toDb'], array_values($totals)), $now, $this->actor['id'], $now, $id, $this->firmId,
        ]);
        if ($taskIds) {
            $marks = implode(',', array_fill(0, count($taskIds), '?'));
            Database::query($this->db, "UPDATE tasks_task SET billing_state = 'billed', version = version + 1, updated_at = ?
                WHERE firm_id = ? AND id IN ({$marks})", [$now, $this->firmId, ...$taskIds]);
            foreach ($taskIds as $taskId) {
                $this->audit('billing.task.billed', 'Task', $taskId, ['billing_state' => 'unbilled'], ['billing_state' => 'billed', 'invoice' => $number]);
            }
        }
        $this->audit('billing.invoice.issue', 'Invoice', $id, ['status' => 'draft'], ['status' => 'issued', 'invoice_number' => $number,
            'total' => BillingMoney::toDb($totals['total'])]);

        return ['id' => $id, 'status' => 'issued', 'invoice_number' => $number, 'total' => BillingMoney::toDb($totals['total'])];
    }

    public function cancelInvoice(string $id, array $input): array
    {
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 1000) {
            throw new InvalidFields(['reason' => 'Give a reason for cancelling (3 to 1000 characters).']);
        }

        return $this->transaction(function () use ($id, $reason): array {
            $invoice = $this->lockInvoice($id);
            if ($invoice['status'] !== 'issued') {
                throw new RequestProblem(409, ['detail' => $invoice['status'] === 'draft'
                    ? 'A draft has no number to cancel. Delete the draft instead.' : 'This invoice is already cancelled.']);
            }
            $now = Database::timestamp();
            $released = Database::query($this->db, 'SELECT a.receipt_id, a.amount, r.receipt_number FROM billing_allocations a
                JOIN billing_receipts r ON r.id = a.receipt_id WHERE a.invoice_id = ? AND a.firm_id = ?'.Database::lockRows($this->db, 'a'), [$id, $this->firmId])->fetchAll();
            Database::query($this->db, 'DELETE FROM billing_allocations WHERE invoice_id = ? AND firm_id = ?', [$id, $this->firmId]);
            $taskIds = Database::query($this->db, 'SELECT task_id FROM billing_invoice_lines WHERE invoice_id = ? AND firm_id = ? AND task_id IS NOT NULL',
                [$id, $this->firmId])->fetchAll(PDO::FETCH_COLUMN);
            Database::query($this->db, 'UPDATE billing_invoice_lines SET live = 0, updated_at = ? WHERE invoice_id = ? AND firm_id = ?', [$now, $id, $this->firmId]);
            if ($taskIds) {
                $this->lockTasks($taskIds);
                $marks = implode(',', array_fill(0, count($taskIds), '?'));
                Database::query($this->db, "UPDATE tasks_task SET billing_state = 'unbilled', version = version + 1, updated_at = ?
                    WHERE firm_id = ? AND billing_state = 'billed' AND id IN ({$marks})", [$now, $this->firmId, ...$taskIds]);
                foreach ($taskIds as $taskId) {
                    $this->audit('billing.task.unbilled', 'Task', $taskId, ['billing_state' => 'billed'], ['billing_state' => 'unbilled',
                        'reason' => 'Invoice '.$invoice['invoice_number'].' cancelled']);
                }
            }
            Database::query($this->db, "UPDATE billing_invoices SET status = 'cancelled', cancel_reason = ?, cancelled_at = ?, cancelled_by_id = ?,
                updated_at = ? WHERE id = ? AND firm_id = ?", [$reason, $now, $this->actor['id'], $now, $id, $this->firmId]);
            $this->audit('billing.invoice.cancel', 'Invoice', $id, ['status' => 'issued'], ['status' => 'cancelled', 'reason' => $reason,
                'invoice_number' => $invoice['invoice_number'], 'released_allocations' => $released]);
            $message = 'Invoice '.$invoice['invoice_number'].' cancelled. Its tasks are unbilled again.';
            if ($released) {
                $message .= ' Payments already applied ('.count($released).') are now on-account advances.';
            }

            return ['id' => $id, 'status' => 'cancelled', 'message' => $message];
        });
    }

    public function deleteDraft(string $id): array
    {
        return $this->transaction(function () use ($id): array {
            $invoice = $this->lockInvoice($id);
            if ($invoice['status'] !== 'draft') {
                throw new RequestProblem(409, ['detail' => 'Only drafts can be deleted. Cancel an issued invoice instead.']);
            }
            Database::query($this->db, 'DELETE FROM billing_invoices WHERE id = ? AND firm_id = ?', [$id, $this->firmId]);
            $this->audit('billing.invoice.delete_draft', 'Invoice', $id, ['client_id' => $invoice['client_id'], 'total' => $invoice['total']]);

            return ['message' => 'Draft deleted.'];
        });
    }

    /** One draft per client from completed, unbilled tasks picked across clients. */
    public function bulkDrafts(array $input): array
    {
        $taskIds = self::idList($input, 'task_ids');
        $settings = $this->settings();

        return $this->transaction(function () use ($taskIds, $settings): array {
            $tasks = $this->lockTasks($taskIds);
            $byClient = [];
            foreach ($taskIds as $taskId) {
                $task = $tasks[$taskId] ?? null;
                if (!$task) {
                    throw new InvalidFields(['task_ids' => 'One of the selected tasks was not found.']);
                }
                $this->assertBillable($task, null);
                $byClient[$task['client_id']][] = $task;
            }
            $created = [];
            $now = Database::timestamp();
            foreach ($byClient as $clientId => $clientTasks) {
                $client = $this->client($clientId);
                [$mode, $state] = self::taxMode($settings, $client, true);
                $lines = array_map(fn (array $task): array => $this->taskLine($task, $settings, null), $clientTasks);
                $rate = BillingMoney::rateHundredths($settings['default_gst_rate']);
                $totals = self::totals($lines, 0, $rate, $mode);
                $id = Database::uuid();
                $date = $this->today();
                $terms = (int) $settings['payment_terms_days'];
                Database::insert($this->db, 'billing_invoices', [
                    'id' => $id, 'firm_id' => $this->firmId, 'client_id' => $clientId, 'status' => 'draft', 'invoice_date' => $date,
                    'due_date' => (new DateTimeImmutable($date))->modify("+{$terms} days")->format('Y-m-d'), 'payment_terms_days' => $terms,
                    'tax_mode' => $mode, 'gst_rate' => BillingMoney::toDb($mode === 'none' ? 0 : $rate), 'place_of_supply' => $state,
                    'client_name' => $client['name'], 'client_gstin' => $client['gstin'],
                    'client_state_code' => $client['state_code'] !== '' ? $client['state_code'] : self::gstinState($client['gstin']),
                    'client_address' => $client['address'], 'notes' => '', 'cancel_reason' => '', 'created_by_id' => $this->actor['id'],
                    'created_at' => $now, 'updated_at' => $now,
                ] + array_map([BillingMoney::class, 'toDb'], $totals));
                $this->insertLines($id, $lines, $now);
                $this->audit('billing.invoice.create', 'Invoice', $id, null, ['client_id' => $clientId, 'lines' => count($lines), 'bulk' => true]);
                $created[] = ['id' => $id, 'client_id' => $clientId, 'client_name' => $client['name'], 'lines' => count($lines),
                    'total' => BillingMoney::toDb($totals['total'])];
            }
            $count = count($created);

            return ['created' => $created, 'message' => $count.' draft invoice'.($count === 1 ? '' : 's').' created. Review the amounts, then issue.'];
        });
    }

    /** Mark completed, unbilled tasks as free (non-billable), or put free tasks back to unbilled. */
    public function setTaskBilling(array $input): array
    {
        $taskIds = self::idList($input, 'task_ids');
        $target = $input['billing_state'] ?? null;
        if (!in_array($target, ['free', 'unbilled'], true)) {
            throw new InvalidFields(['billing_state' => 'Choose free or unbilled.']);
        }

        return $this->transaction(function () use ($taskIds, $target): array {
            $tasks = $this->lockTasks($taskIds);
            $now = Database::timestamp();
            foreach ($taskIds as $taskId) {
                $task = $tasks[$taskId] ?? null;
                if (!$task) {
                    throw new InvalidFields(['task_ids' => 'One of the selected tasks was not found.']);
                }
                if ($target === 'free') {
                    $this->assertBillable($task, null);
                } elseif ($task['billing_state'] !== 'free') {
                    throw new InvalidFields(['task_ids' => 'Task '.$task['task_number'].' is not marked non-billable.']);
                }
            }
            $marks = implode(',', array_fill(0, count($taskIds), '?'));
            Database::query($this->db, "UPDATE tasks_task SET billing_state = ?, version = version + 1, updated_at = ? WHERE firm_id = ? AND id IN ({$marks})",
                [$target, $now, $this->firmId, ...$taskIds]);
            foreach ($taskIds as $taskId) {
                $this->audit('billing.task.'.$target, 'Task', $taskId, ['billing_state' => $tasks[$taskId]['billing_state']], ['billing_state' => $target]);
            }
            $count = count($taskIds);

            return ['updated' => $count, 'message' => $count.' task'.($count === 1 ? '' : 's').($target === 'free' ? ' marked non-billable.' : ' back on the unbilled list.')];
        });
    }

    /* ------------------------------------------------------------------ receipts */

    public function saveReceipt(array $input): array
    {
        $settings = $this->settings();
        $errors = [];
        try {
            $clientId = TaskInput::id($input, 'client_id');
        } catch (InvalidFields $error) {
            $errors += $error->errors;
            $clientId = null;
        }
        try {
            $date = TaskInput::date($input, 'receipt_date');
        } catch (InvalidFields $error) {
            $errors += $error->errors;
            $date = null;
        }
        $amount = BillingMoney::parse($input['amount'] ?? null);
        if ($amount === null || $amount <= 0) {
            $errors['amount'] = 'Enter the amount received (above zero).';
        }
        $tds = BillingMoney::parse($input['tds_amount'] ?? '0');
        if ($tds === null) {
            $errors['tds_amount'] = 'Enter a valid TDS amount (zero or more).';
        }
        $mode = $input['mode'] ?? null;
        if (!is_string($mode) || !isset(self::MODES[$mode])) {
            $errors['mode'] = 'Choose a payment mode.';
        }
        $chequeNumber = is_string($input['cheque_number'] ?? null) ? trim($input['cheque_number']) : '';
        $chequeDate = null;
        if ($mode === 'cheque') {
            if (!preg_match('/\A[0-9A-Za-z\-]{3,20}\z/', $chequeNumber)) {
                $errors['cheque_number'] = 'Enter the cheque number.';
            }
            try {
                $chequeDate = TaskInput::date($input, 'cheque_date', false);
            } catch (InvalidFields $error) {
                $errors += $error->errors;
            }
        } else {
            $chequeNumber = '';
        }
        $reference = is_string($input['reference'] ?? null) ? trim($input['reference']) : '';
        $notes = is_string($input['notes'] ?? null) ? trim($input['notes']) : '';
        if (mb_strlen($reference) > 100) {
            $errors['reference'] = 'Keep the reference under 100 characters.';
        }
        if (mb_strlen($notes) > 2000) {
            $errors['notes'] = 'Keep notes under 2000 characters.';
        }
        if ($date !== null && $date > (new DateTimeImmutable($this->today()))->modify('+1 day')->format('Y-m-d')) {
            $errors['receipt_date'] = 'A receipt cannot be dated in the future.';
        }
        if ($errors) {
            throw new InvalidFields($errors);
        }

        return $this->transaction(function () use ($input, $clientId, $date, $amount, $tds, $mode, $chequeNumber, $chequeDate, $reference, $notes, $settings): array {
            $client = $this->client($clientId);
            $fy = BillingMoney::fyLabel($date, (int) $this->firm['fy_start_month']);
            [, $number] = $this->takeNumber('receipt', $fy, $settings['receipt_prefix'] ?: 'RCT', 'billing_receipts', 'receipt_number');
            $id = Database::uuid();
            $now = Database::timestamp();
            Database::insert($this->db, 'billing_receipts', [
                'id' => $id, 'firm_id' => $this->firmId, 'client_id' => $client['id'], 'receipt_number' => $number, 'status' => 'active',
                'receipt_date' => $date, 'amount' => BillingMoney::toDb($amount), 'tds_amount' => BillingMoney::toDb($tds), 'mode' => $mode,
                'cheque_number' => $chequeNumber, 'cheque_date' => $chequeDate, 'reference' => $reference, 'notes' => $notes,
                'cancel_reason' => '', 'created_by_id' => $this->actor['id'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            $receipt = $this->lockReceipt($id);
            $applied = $this->applyAllocations($receipt, $input['allocations'] ?? null);
            $this->audit('billing.receipt.create', 'Receipt', $id, null, ['receipt_number' => $number, 'client_id' => $client['id'],
                'amount' => BillingMoney::toDb($amount), 'tds' => BillingMoney::toDb($tds), 'mode' => $mode, 'allocations' => $applied['allocations']]);

            return ['id' => $id, 'receipt_number' => $number, 'message' => 'Receipt '.$number.' recorded.'] + $applied;
        });
    }

    /** Replace the allocations of an active receipt (missing allocations → oldest-first auto allocation). */
    public function allocate(string $receiptId, array $input): array
    {
        return $this->transaction(function () use ($receiptId, $input): array {
            $receipt = $this->lockReceipt($receiptId);
            if ($receipt['status'] !== 'active') {
                throw new RequestProblem(409, ['detail' => 'A cancelled receipt cannot be allocated.']);
            }
            $before = Database::query($this->db, 'SELECT invoice_id, amount FROM billing_allocations WHERE receipt_id = ? AND firm_id = ?',
                [$receiptId, $this->firmId])->fetchAll();
            $applied = $this->applyAllocations($receipt, $input['allocations'] ?? null);
            $this->audit('billing.receipt.allocate', 'Receipt', $receiptId, ['allocations' => $before], ['allocations' => $applied['allocations']]);

            return ['id' => $receiptId, 'message' => 'Allocation saved.'] + $applied;
        });
    }

    public function cancelReceipt(string $id, array $input): array
    {
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 1000) {
            throw new InvalidFields(['reason' => 'Give a reason for cancelling (3 to 1000 characters).']);
        }

        return $this->transaction(function () use ($id, $reason): array {
            $receipt = $this->lockReceipt($id);
            if ($receipt['status'] !== 'active') {
                throw new RequestProblem(409, ['detail' => 'This receipt is already cancelled.']);
            }
            $allocations = Database::query($this->db, 'SELECT a.invoice_id, a.amount, i.invoice_number FROM billing_allocations a
                JOIN billing_invoices i ON i.id = a.invoice_id WHERE a.receipt_id = ? AND a.firm_id = ?', [$id, $this->firmId])->fetchAll();
            $now = Database::timestamp();
            Database::query($this->db, 'DELETE FROM billing_allocations WHERE receipt_id = ? AND firm_id = ?', [$id, $this->firmId]);
            Database::query($this->db, "UPDATE billing_receipts SET status = 'cancelled', cancel_reason = ?, cancelled_at = ?, cancelled_by_id = ?,
                updated_at = ? WHERE id = ? AND firm_id = ?", [$reason, $now, $this->actor['id'], $now, $id, $this->firmId]);
            $this->audit('billing.receipt.cancel', 'Receipt', $id, ['status' => 'active', 'allocations' => $allocations],
                ['status' => 'cancelled', 'reason' => $reason]);

            return ['id' => $id, 'status' => 'cancelled', 'message' => 'Receipt '.$receipt['receipt_number'].' cancelled; '
                .count($allocations).' allocation'.(count($allocations) === 1 ? '' : 's').' reversed.'];
        });
    }

    /**
     * Within a transaction with the receipt locked: validate and write the full allocation set.
     * $requested is a list of {invoice_id, amount}; null means "auto, oldest first".
     */
    private function applyAllocations(array $receipt, mixed $requested): array
    {
        $credit = BillingMoney::fromDb($receipt['amount']) + BillingMoney::fromDb($receipt['tds_amount']);
        // Lock this client's issued invoices (stable order) so balances cannot move under us.
        $invoices = Database::query($this->db, "SELECT i.id, i.invoice_number, i.total, i.invoice_date, i.due_date,
                (SELECT COALESCE(SUM(a.amount), 0) FROM billing_allocations a WHERE a.invoice_id = i.id AND a.receipt_id <> ?) AS settled_elsewhere
            FROM billing_invoices i WHERE i.firm_id = ? AND i.client_id = ? AND i.status = 'issued'
            ORDER BY i.invoice_date, i.sequence_no, i.id FOR UPDATE", [$receipt['id'], $this->firmId, $receipt['client_id']])->fetchAll();
        $open = [];
        foreach ($invoices as $invoice) {
            $open[$invoice['id']] = $invoice + ['balance' => BillingMoney::fromDb($invoice['total']) - BillingMoney::fromDb($invoice['settled_elsewhere'])];
        }
        $wanted = [];
        if ($requested === null || $requested === 'auto') {
            $left = $credit;
            foreach ($open as $invoiceId => $invoice) {
                if ($left <= 0) {
                    break;
                }
                $take = min($left, $invoice['balance']);
                if ($take > 0) {
                    $wanted[$invoiceId] = $take;
                    $left -= $take;
                }
            }
        } else {
            if (!is_array($requested) || !array_is_list($requested) || count($requested) > 200) {
                throw new InvalidFields(['allocations' => 'Send allocations as a list of {invoice_id, amount}.']);
            }
            foreach ($requested as $row) {
                $invoiceId = is_array($row) ? TaskInput::id($row, 'invoice_id') : null;
                $value = is_array($row) ? BillingMoney::parse($row['amount'] ?? null) : null;
                if ($invoiceId === null || $value === null) {
                    throw new InvalidFields(['allocations' => 'Each allocation needs an invoice and a valid amount.']);
                }
                if ($value === 0) {
                    continue;
                }
                if (!isset($open[$invoiceId])) {
                    throw new InvalidFields(['allocations' => 'Allocate only to issued invoices of this client.']);
                }
                if (isset($wanted[$invoiceId])) {
                    throw new InvalidFields(['allocations' => 'Invoice '.$open[$invoiceId]['invoice_number'].' is listed twice.']);
                }
                if ($value > $open[$invoiceId]['balance']) {
                    throw new InvalidFields(['allocations' => 'Allocation to '.$open[$invoiceId]['invoice_number'].' exceeds its balance of '
                        .BillingMoney::format(max(0, $open[$invoiceId]['balance'])).'.']);
                }
                $wanted[$invoiceId] = $value;
            }
        }
        $total = array_sum($wanted);
        if ($total > $credit) {
            throw new InvalidFields(['allocations' => 'Allocations of '.BillingMoney::format($total).' exceed the receipt amount plus TDS of '
                .BillingMoney::format($credit).'.']);
        }
        Database::query($this->db, 'DELETE FROM billing_allocations WHERE receipt_id = ? AND firm_id = ?', [$receipt['id'], $this->firmId]);
        $now = Database::timestamp();
        $written = [];
        foreach ($wanted as $invoiceId => $value) {
            Database::insert($this->db, 'billing_allocations', [
                'id' => Database::uuid(), 'firm_id' => $this->firmId, 'receipt_id' => $receipt['id'], 'invoice_id' => $invoiceId,
                'amount' => BillingMoney::toDb($value), 'created_by_id' => $this->actor['id'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            $written[] = ['invoice_id' => $invoiceId, 'invoice_number' => $open[$invoiceId]['invoice_number'], 'amount' => BillingMoney::toDb($value)];
        }

        return ['allocations' => $written, 'allocated' => BillingMoney::toDb($total), 'on_account' => BillingMoney::toDb($credit - $total)];
    }

    /* ------------------------------------------------------------------ rules */

    /** [tax_mode, place_of_supply] for a client under the firm's billing settings. */
    public static function taxMode(array $settings, array $client, bool $applyGst): array
    {
        $firmState = $settings['state_code'] !== '' ? $settings['state_code'] : self::gstinState($settings['firm_gstin']);
        $clientState = ($client['state_code'] ?? '') !== '' ? $client['state_code'] : self::gstinState($client['gstin'] ?? '');
        if (!$applyGst || !(int) $settings['gst_registered']) {
            return ['none', $clientState !== '' ? $clientState : $firmState];
        }
        // Unregistered clients (no GSTIN) and unknown states are treated as intra-state supplies.
        if (($client['gstin'] ?? '') === '' || $clientState === '' || $firmState === '' || $clientState === $firmState) {
            return ['intra', $firmState !== '' ? $firmState : $clientState];
        }

        return ['inter', $clientState];
    }

    /** Totals in paise from typed lines [{amount, is_taxable}]. */
    public static function totals(array $lines, int $discount, int $rate, string $mode): array
    {
        $taxable = $nonTaxable = 0;
        foreach ($lines as $line) {
            $line['is_taxable'] ? $taxable += $line['amount'] : $nonTaxable += $line['amount'];
        }
        if ($discount > $taxable) {
            throw new InvalidFields(['discount' => 'The discount cannot exceed the taxable fees of '.BillingMoney::format($taxable).'.']);
        }
        $value = $taxable - $discount;
        [$cgst, $sgst, $igst] = BillingMoney::tax($value, $rate, $mode);

        return ['subtotal' => $taxable + $nonTaxable, 'discount' => $discount, 'taxable_value' => $value, 'non_taxable' => $nonTaxable,
            'cgst' => $cgst, 'sgst' => $sgst, 'igst' => $igst, 'total' => $value + $cgst + $sgst + $igst + $nonTaxable];
    }

    public static function gstinState(string $gstin): string
    {
        return preg_match('/\A(\d{2})/', $gstin, $match) && isset(BillingMoney::STATES[$match[1]]) ? $match[1] : '';
    }

    public static function validGstin(string $gstin): bool
    {
        return (bool) preg_match('/\A\d{2}[A-Z]{5}\d{4}[A-Z][0-9A-Z]Z[0-9A-Z]\z/', $gstin);
    }

    private function invoiceHeader(array $input, array $settings, array $client): array
    {
        $errors = [];
        $date = $due = null;
        try {
            $date = TaskInput::date($input, 'invoice_date');
        } catch (InvalidFields $error) {
            $errors += $error->errors;
        }
        $terms = filter_var($input['payment_terms_days'] ?? $settings['payment_terms_days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 365]]);
        if ($terms === false) {
            $errors['payment_terms_days'] = 'Enter payment terms of 0 to 365 days.';
        }
        try {
            $due = TaskInput::date($input, 'due_date', false);
        } catch (InvalidFields $error) {
            $errors += $error->errors;
        }
        if ($date !== null && $due === null && $terms !== false) {
            $due = (new DateTimeImmutable($date))->modify("+{$terms} days")->format('Y-m-d');
        }
        if ($date !== null && $due !== null && $due < $date) {
            $errors['due_date'] = 'The due date cannot be before the invoice date.';
        }
        $rate = BillingMoney::parse($input['gst_rate'] ?? $settings['default_gst_rate']);
        if ($rate === null || $rate > 10000) {
            $errors['gst_rate'] = 'Enter a GST rate between 0 and 100.';
        }
        $discount = BillingMoney::parse($input['discount'] ?? '0');
        if ($discount === null) {
            $errors['discount'] = 'Enter a valid discount (zero or more).';
        }
        $notes = $input['notes'] ?? '';
        if (!is_string($notes) || mb_strlen($notes) > 2000) {
            $errors['notes'] = 'Keep notes under 2000 characters.';
        }
        if ($errors) {
            throw new InvalidFields($errors);
        }
        $applyGst = !in_array($input['gst'] ?? 'auto', ['none', false, '0', 0], true);
        [$mode, $state] = self::taxMode($settings, $client, $applyGst);

        return ['invoice_date' => $date, 'due_date' => $due, 'terms' => $terms, 'rate' => $rate, 'discount' => $discount,
            'notes' => trim($notes), 'tax_mode' => $mode, 'place_of_supply' => $state];
    }

    /** Validate submitted lines; task lines are locked and checked against the client and billing rules. */
    private function invoiceLines(mixed $lines, string $clientId, ?string $invoiceId, array $settings): array
    {
        if (!is_array($lines) || !array_is_list($lines) || count($lines) === 0) {
            throw new InvalidFields(['lines' => 'Add at least one line.']);
        }
        if (count($lines) > self::MAX_LINES) {
            throw new InvalidFields(['lines' => 'An invoice can hold at most '.self::MAX_LINES.' lines.']);
        }
        $taskIds = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                throw new InvalidFields(['lines' => 'Each line must be an object.']);
            }
            if (($line['task_id'] ?? null) !== null && $line['task_id'] !== '') {
                $taskIds[] = TaskInput::id($line, 'task_id');
            }
        }
        if (count($taskIds) !== count(array_unique($taskIds))) {
            throw new InvalidFields(['lines' => 'A task can appear on an invoice only once.']);
        }
        $tasks = $taskIds ? $this->lockTasks($taskIds) : [];
        $typed = [];
        foreach ($lines as $index => $line) {
            $label = 'Line '.($index + 1);
            $taskId = ($line['task_id'] ?? '') !== '' && ($line['task_id'] ?? null) !== null ? strtolower($line['task_id']) : null;
            $task = null;
            if ($taskId !== null) {
                $task = $tasks[$taskId] ?? null;
                if (!$task) {
                    throw new InvalidFields(['lines' => $label.': task not found.']);
                }
                if ($task['client_id'] !== $clientId) {
                    throw new InvalidFields(['lines' => $label.': task '.$task['task_number'].' belongs to another client.']);
                }
                $this->assertBillable($task, $invoiceId);
            }
            $description = is_string($line['description'] ?? null) ? trim(preg_replace('/\s+/u', ' ', $line['description'])) : '';
            if ($description === '' && $task) {
                $description = self::taskDescription($task);
            }
            if ($description === '' || mb_strlen($description) > 500) {
                throw new InvalidFields(['lines' => $label.': enter a description (up to 500 characters).']);
            }
            $sac = is_string($line['sac'] ?? null) ? trim($line['sac']) : '';
            if ($sac !== '' && !preg_match('/\A\d{4,8}\z/', $sac)) {
                throw new InvalidFields(['lines' => $label.': SAC is 4 to 8 digits.']);
            }
            $amount = BillingMoney::parse($line['amount'] ?? null);
            if ($amount === null) {
                throw new InvalidFields(['lines' => $label.': enter a valid amount (zero or more).']);
            }
            $taxable = array_key_exists('is_taxable', $line) ? filter_var($line['is_taxable'], FILTER_VALIDATE_BOOLEAN) : $task !== null;
            $typed[] = ['task_id' => $taskId, 'task_type_id' => $task['task_type_id'] ?? null, 'service_id' => $task['service_id'] ?? null,
                'description' => $description, 'sac' => $sac !== '' ? $sac : ($taxable ? (string) $settings['default_sac'] : ''),
                'amount' => $amount, 'is_taxable' => $taxable];
        }

        return $typed;
    }

    private function insertLines(string $invoiceId, array $lines, string $now): void
    {
        foreach (array_values($lines) as $position => $line) {
            Database::insert($this->db, 'billing_invoice_lines', [
                'id' => Database::uuid(), 'invoice_id' => $invoiceId, 'firm_id' => $this->firmId, 'position' => $position + 1,
                'task_id' => $line['task_id'], 'task_type_id' => $line['task_type_id'], 'service_id' => $line['service_id'],
                'description' => $line['description'], 'sac' => $line['sac'], 'is_taxable' => (int) $line['is_taxable'],
                'amount' => BillingMoney::toDb($line['amount']), 'live' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    /** Task line with a suggested amount: the last fee billed for this client and task type, else for the task type. */
    private function taskLine(array $task, array $settings, ?string $invoiceId): array
    {
        return ['task_id' => $task['id'], 'task_type_id' => $task['task_type_id'], 'service_id' => $task['service_id'],
            'description' => self::taskDescription($task), 'sac' => (string) $settings['default_sac'],
            'amount' => BillingReads::suggestedFee($this->db, $this->firmId, $task['client_id'], $task['task_type_id']), 'is_taxable' => true];
    }

    public static function taskDescription(array $task): string
    {
        $period = ($task['period_label'] ?? '') ?: ($task['fy_label'] ?? '');

        return mb_substr(trim($task['title'].($period !== '' && !str_contains($task['title'], $period) ? ' — '.$period : '')), 0, 500);
    }

    private function assertBillable(array $task, ?string $invoiceId): void
    {
        if ($task['status'] !== 'completed') {
            throw new InvalidFields(['task_ids' => 'Task '.$task['task_number'].' is not completed yet.']);
        }
        if ($task['billing_state'] !== 'unbilled') {
            throw new InvalidFields(['task_ids' => 'Task '.$task['task_number'].' is already '.($task['billing_state'] === 'free' ? 'marked non-billable' : 'billed').'.']);
        }
        if ($task['live_invoice_id'] !== null && $task['live_invoice_id'] !== $invoiceId) {
            throw new InvalidFields(['task_ids' => 'Task '.$task['task_number'].' is already on '
                .($task['live_invoice_number'] !== null ? 'invoice '.$task['live_invoice_number'] : 'another draft invoice').'.']);
        }
    }

    /** Lock tasks of this firm (FOR UPDATE) with their service and any live invoice line. Keyed by id. */
    private function lockTasks(array $taskIds): array
    {
        $taskIds = array_values(array_unique($taskIds));
        sort($taskIds);
        $marks = implode(',', array_fill(0, count($taskIds), '?'));
        $rows = Database::query($this->db, "SELECT t.id, t.task_number, t.title, t.client_id, t.status, t.billing_state, t.task_type_id,
                t.completed_at, k.service_id, p.label AS period_label, f.label AS fy_label
            FROM tasks_task t JOIN services_tasktype k ON k.id = t.task_type_id
            LEFT JOIN periods_period p ON p.id = t.period_id LEFT JOIN periods_financialyear f ON f.id = t.fy_id
            WHERE t.firm_id = ? AND t.id IN ({$marks}) ORDER BY t.id".Database::lockRows($this->db, 't'), [$this->firmId, ...$taskIds])->fetchAll();
        $live = Database::query($this->db, "SELECT l.task_id, i.id, i.invoice_number AS number FROM billing_invoice_lines l
            JOIN billing_invoices i ON i.id = l.invoice_id WHERE l.firm_id = ? AND l.live = 1 AND l.task_id IN ({$marks})",
            [$this->firmId, ...$taskIds])->fetchAll();
        $byTask = array_column($live, null, 'task_id');
        $tasks = [];
        foreach ($rows as $row) {
            $row['live_invoice_id'] = $byTask[$row['id']]['id'] ?? null;
            $row['live_invoice_number'] = $byTask[$row['id']]['number'] ?? null;
            $tasks[$row['id']] = $row;
        }

        return $tasks;
    }

    private function lockInvoice(string $id): array
    {
        $invoice = Database::query($this->db, 'SELECT * FROM billing_invoices WHERE id = ? AND firm_id = ? FOR UPDATE', [$id, $this->firmId])->fetch();
        if (!$invoice) {
            throw new RequestProblem(404, ['detail' => 'Not found.']);
        }

        return $invoice;
    }

    private function lockReceipt(string $id): array
    {
        $receipt = Database::query($this->db, 'SELECT * FROM billing_receipts WHERE id = ? AND firm_id = ? FOR UPDATE', [$id, $this->firmId])->fetch();
        if (!$receipt) {
            throw new RequestProblem(404, ['detail' => 'Not found.']);
        }

        return $receipt;
    }

    private function client(?string $clientId): array
    {
        $client = $clientId === null ? false : Database::query($this->db, 'SELECT id, name, gstin, state_code, address, is_active FROM clients_client
            WHERE id = ? AND firm_id = ?', [$clientId, $this->firmId])->fetch();
        if (!$client) {
            throw new InvalidFields(['client_id' => 'Choose a client of this practice.']);
        }

        return $client;
    }

    private static function idList(array $input, string $key): array
    {
        $ids = $input[$key] ?? null;
        if (!is_array($ids) || !$ids || count($ids) > 500) {
            throw new InvalidFields([$key => 'Select at least one task (up to 500).']);
        }
        $clean = [];
        foreach (array_values($ids) as $index => $id) {
            $clean[] = TaskInput::id([$key => $id], $key);
        }

        return array_values(array_unique($clean));
    }

    private function peekSequence(string $kind, string $fy): int
    {
        $next = Database::query($this->db, 'SELECT next_number FROM billing_sequences WHERE firm_id = ? AND kind = ? AND fy_label = ?',
            [$this->firmId, $kind, $fy])->fetchColumn();

        return $next === false ? 1 : (int) $next;
    }

    private function lockSequence(string $kind, string $fy): int
    {
        Database::query($this->db, 'INSERT IGNORE INTO billing_sequences (firm_id, kind, fy_label, next_number, updated_at) VALUES (?, ?, ?, 1, ?)',
            [$this->firmId, $kind, $fy, Database::timestamp()]);

        return (int) Database::query($this->db, 'SELECT next_number FROM billing_sequences WHERE firm_id = ? AND kind = ? AND fy_label = ? FOR UPDATE',
            [$this->firmId, $kind, $fy])->fetchColumn();
    }

    /** Take the next free number for the FY with the sequence row locked: [sequence, "PREFIX/2026-27/0001"]. */
    private function takeNumber(string $kind, string $fy, string $prefix, string $table, string $column): array
    {
        $next = $this->lockSequence($kind, $fy);
        do {
            $number = $prefix.'/'.$fy.'/'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $taken = Database::query($this->db, "SELECT 1 FROM `{$table}` WHERE firm_id = ? AND `{$column}` = ?", [$this->firmId, $number])->fetchColumn();
            $sequence = $next++;
        } while ($taken);
        Database::query($this->db, 'UPDATE billing_sequences SET next_number = ?, updated_at = ? WHERE firm_id = ? AND kind = ? AND fy_label = ?',
            [$next, Database::timestamp(), $this->firmId, $kind, $fy]);

        return [$sequence, $number];
    }

    private function audit(string $action, string $type, string $id, ?array $before = null, ?array $after = null): void
    {
        Database::insert($this->db, 'common_auditlog', [
            'id' => Database::uuid(), 'firm_id' => $this->firmId, 'actor_user_id' => $this->actor['id'],
            'action' => $action, 'entity_type' => $type, 'entity_id' => $id,
            'old_value' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'new_value' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'user_agent' => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            'created_at' => Database::timestamp(),
        ]);
    }

    /** @template T @param callable(): T $work @return T */
    private function transaction(callable $work): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();

            return $result;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }
}
