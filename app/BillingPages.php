<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

/**
 * Billing & Outstanding pages and JSON API (admin only).
 *
 * Pages:  /billing, /billing/unbilled, /billing/invoices[/new|/{id}[/edit|/print]], /billing/receipts[/new|/{id}],
 *         /billing/clients/{id}[/print], /billing/settings
 * API:    /api/v1/billing/... (see api()).
 */
final class BillingPages
{
    private const ID = '[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}';

    public function __construct(private readonly PDO $db) {}

    public function handle(string $path, string $method, ?array $actor, ?array $firm, array $input, Http $http): never
    {
        $api = str_starts_with($path, '/api/');
        if (!$actor || !$firm || !Auth::isAdmin($actor)) {
            $api ? Http::json(['detail' => 'You do not have permission to perform this action.'], 403)
                : Http::fail(403, 'You do not have permission to perform this action.');
        }
        $billing = new Billing($this->db, $firm, $actor);
        $reads = new BillingReads($this->db, $firm, $billing->today());
        if ($api) {
            $this->api(substr($path, strlen('/api/v1/billing')), $method, $billing, $reads, $input, $firm);
        }
        if ($method !== 'GET') {
            Http::fail(405, 'Method not allowed.');
        }
        $this->render($path, $actor, $firm, $http, $billing, $reads);
    }

    private function api(string $route, string $method, Billing $billing, BillingReads $reads, array $input, array $firm): never
    {
        $id = self::ID;
        try {
            $result = match (true) {
                $route === '' || $route === '/overview' => $method === 'GET' ? self::overviewResource($reads->overview()) : null,
                $route === '/settings' => match ($method) {
                    'GET' => self::settingsResource($billing->settings()),
                    'PATCH', 'PUT', 'POST' => $billing->saveSettings($input),
                    default => null,
                },
                $route === '/invoices' => match ($method) {
                    'GET' => self::invoiceList($reads->invoices($_GET)),
                    'POST' => $billing->saveInvoice($input),
                    default => null,
                },
                $route === '/invoices/bulk_draft' => $method === 'POST' ? $billing->bulkDrafts($input) : null,
                (bool) preg_match("~\A/invoices/({$id})\z~", $route, $match) => match ($method) {
                    'GET' => BillingReads::invoiceResource($reads->invoice($match[1]) ?? throw new RequestProblem(404, ['detail' => 'Not found.'])),
                    'PUT', 'PATCH' => $billing->saveInvoice($input, $match[1]),
                    'DELETE' => $billing->deleteDraft($match[1]),
                    default => null,
                },
                (bool) preg_match("~\A/invoices/({$id})/(issue|cancel)\z~", $route, $match) => $method !== 'POST' ? null
                    : ($match[2] === 'issue' ? $billing->issue($match[1]) : $billing->cancelInvoice($match[1], $input)),
                $route === '/receipts' => match ($method) {
                    'GET' => self::receiptList($reads->receipts($_GET)),
                    'POST' => $billing->saveReceipt($input),
                    default => null,
                },
                (bool) preg_match("~\A/receipts/({$id})\z~", $route, $match) => $method === 'GET'
                    ? self::receiptResource($reads->receipt($match[1]) ?? throw new RequestProblem(404, ['detail' => 'Not found.'])) : null,
                (bool) preg_match("~\A/receipts/({$id})/(allocate|cancel)\z~", $route, $match) => $method !== 'POST' ? null
                    : ($match[2] === 'allocate' ? $billing->allocate($match[1], $input) : $billing->cancelReceipt($match[1], $input)),
                (bool) preg_match("~\A/clients/({$id})/(statement|open_invoices)\z~", $route, $match) => $method !== 'GET' ? null
                    : $this->clientApi($reads, $match[1], $match[2], $firm),
                $route === '/unbilled' => $method === 'GET' ? ['results' => $reads->unbilled(($_GET['state'] ?? '') === 'free' ? 'free' : 'unbilled')] : null,
                $route === '/tasks/billing_state' => $method === 'POST' ? $billing->setTaskBilling($input) : null,
                default => throw new RequestProblem(404, ['detail' => 'Not found.']),
            };
            if ($result === null) {
                Http::json(['detail' => 'Method not allowed.'], 405);
            }
            Http::json($result, $method === 'POST' && in_array($route, ['/invoices', '/receipts'], true) ? 201 : 200);
        } catch (RequestProblem $problem) {
            Http::json($problem->body, $problem->status);
        } catch (InvalidFields $error) {
            Http::json(array_map(static fn ($problem) => (array) $problem, $error->errors), 400);
        } catch (\PDOException $error) {
            // A concurrent writer won the unique key on a live task or number: ask the user to retry rather than failing with 500.
            if ($error->getCode() === '23000') {
                Http::json(['detail' => 'Another change touched the same tasks or numbers. Reload and try again.'], 409);
            }
            throw $error;
        }
    }

    private function clientApi(BillingReads $reads, string $clientId, string $what, array $firm): array
    {
        $client = $reads->client($clientId) ?? throw new RequestProblem(404, ['detail' => 'Not found.']);
        if ($what === 'open_invoices') {
            return ['client_id' => $clientId, 'results' => array_map(static fn (array $row): array => [
                'id' => $row['id'], 'invoice_number' => $row['invoice_number'], 'invoice_date' => $row['invoice_date'], 'due_date' => $row['due_date'],
                'total' => $row['total'], 'settled' => BillingMoney::toDb($row['settled_paise']), 'balance' => BillingMoney::toDb($row['balance']),
            ], $reads->openInvoices($clientId)), 'on_account' => BillingMoney::toDb($reads->advances($clientId)[$clientId]['amount'] ?? 0)];
        }
        [$from, $to] = self::range($_GET);
        $statement = $reads->statement($clientId, $from, $to);
        if (($_GET['export'] ?? null) === 'csv') {
            $this->statementCsv($client, $statement, $firm);
        }

        return ['client' => ['id' => $client['id'], 'name' => $client['name'], 'gstin' => $client['gstin']], 'from' => $from, 'to' => $to,
            'opening' => BillingMoney::toDb($statement['opening']), 'closing' => BillingMoney::toDb($statement['closing']),
            'entries' => array_map(static fn (array $row): array => ['date' => $row['date'], 'type' => $row['type'], 'reference' => $row['reference'],
                'description' => $row['description'], 'debit' => BillingMoney::toDb($row['debit']), 'credit' => BillingMoney::toDb($row['credit']),
                'balance' => BillingMoney::toDb($row['balance'])], $statement['rows'])];
    }

    private function statementCsv(array $client, array $statement, array $firm): never
    {
        $name = 'statement_'.preg_replace('/[^A-Za-z0-9]+/', '_', $client['name']).'.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.trim($name, '_').'"');
        $output = fopen('php://output', 'wb');
        $write = static function (array $cells) use ($output): void {
            // Same formula-injection guard as ReportPages: text that a spreadsheet would run gets a leading quote.
            fputcsv($output, array_map(static fn ($value): string => preg_match('/\A[=+\-@\t\r]/', (string) $value) ? "'".$value : (string) $value, $cells),
                escape: '', eol: "\r\n");
        };
        $write(['Date', 'Type', 'Reference', 'Description', 'Debit', 'Credit', 'Balance']);
        $write([$_GET['from'] ?? '', 'opening', '', 'Opening balance', '', '', BillingMoney::toDb($statement['opening'])]);
        foreach ($statement['rows'] as $row) {
            $write([$row['date'], $row['type'], $row['reference'], $row['description'].(isset($row['due_date']) ? ' (due '.$row['due_date'].')' : ''), $row['debit'] ? BillingMoney::toDb($row['debit']) : '',
                $row['credit'] ? BillingMoney::toDb($row['credit']) : '', BillingMoney::toDb($row['balance'])]);
        }
        $write(['', 'closing', '', 'Closing balance', BillingMoney::toDb($statement['debits']), BillingMoney::toDb($statement['credits']),
            BillingMoney::toDb($statement['closing'])]);
        fclose($output);
        exit;
    }

    private function render(string $path, array $actor, array $firm, Http $http, Billing $billing, BillingReads $reads): never
    {
        $id = self::ID;
        $viewDir = dirname(__DIR__).'/views';
        $settings = $billing->settings();
        $today = $billing->today();
        $view = 'billing';
        $title = 'Billing';
        $breadcrumbs = [];
        $section = 'overview';
        $billingApi = static fn (string $suffix = ''): string => $http->url('/api/v1/billing'.$suffix);

        if ($path === '/billing') {
            $title = 'Billing & Outstanding';
            $part = 'billing-overview';
            $overview = $reads->overview();
        } elseif ($path === '/billing/unbilled') {
            $section = 'unbilled';
            $title = 'Unbilled tasks';
            $part = 'billing-unbilled';
            $showFree = ($_GET['show'] ?? '') === 'free';
            $groups = $reads->unbilled($showFree ? 'free' : 'unbilled');
        } elseif ($path === '/billing/invoices') {
            $section = 'invoices';
            $title = 'Invoices';
            $part = 'billing-invoices';
            $listing = $reads->invoices($_GET);
            $clients = $reads->clients();
        } elseif ($path === '/billing/invoices/new' || preg_match("~\A/billing/invoices/({$id})/edit\z~", $path, $match)) {
            $section = 'invoices';
            $part = 'billing-invoice-form';
            $clients = $reads->clients();
            if (isset($match[1])) {
                $invoice = $reads->invoice($match[1]) ?? Http::fail(404, 'Not found.');
                if ($invoice['status'] !== 'draft') {
                    $http->redirect('/billing/invoices/'.$invoice['id']);
                }
                $clientId = $invoice['client_id'];
                $title = 'Edit draft invoice';
            } else {
                $invoice = null;
                $clientId = is_string($_GET['client'] ?? null) && preg_match("~\A{$id}\z~", $_GET['client']) ? $_GET['client'] : null;
                $title = 'New invoice';
            }
            $client = $clientId ? $reads->client($clientId) : null;
            if ($clientId && !$client) {
                Http::fail(404, 'Not found.');
            }
            $available = $client ? ($reads->unbilled('unbilled', $client['id'])[0]['tasks'] ?? []) : [];
            $preselect = array_filter(explode(',', is_string($_GET['tasks'] ?? null) ? $_GET['tasks'] : ''));
            $taxPreview = $client ? Billing::taxMode($settings, $client, true) : null;
            $breadcrumbs = ['Billing' => $http->url('/billing'), 'Invoices' => $http->url('/billing/invoices'), $title => null];
        } elseif (preg_match("~\A/billing/invoices/({$id})(/print)?\z~", $path, $match)) {
            $invoice = $reads->invoice($match[1]) ?? Http::fail(404, 'Not found.');
            if (isset($match[2])) {
                header('Cache-Control: private, no-store');
                require $viewDir.'/billing-invoice-print.php';
                exit;
            }
            $section = 'invoices';
            $part = 'billing-invoice';
            $title = $invoice['invoice_number'] ?? 'Draft invoice';
            $breadcrumbs = ['Billing' => $http->url('/billing'), 'Invoices' => $http->url('/billing/invoices'), $title => null];
        } elseif ($path === '/billing/receipts') {
            $section = 'receipts';
            $title = 'Receipts';
            $part = 'billing-receipts';
            $listing = $reads->receipts($_GET);
            $clients = $reads->clients();
        } elseif ($path === '/billing/receipts/new') {
            $section = 'receipts';
            $title = 'Record receipt';
            $part = 'billing-receipt-form';
            $clients = $reads->clients();
            $clientId = is_string($_GET['client'] ?? null) && preg_match("~\A{$id}\z~", $_GET['client']) ? $_GET['client'] : null;
            $client = $clientId ? ($reads->client($clientId) ?? Http::fail(404, 'Not found.')) : null;
            $open = $client ? $reads->openInvoices($client['id']) : [];
            $focusInvoice = is_string($_GET['invoice'] ?? null) ? $_GET['invoice'] : null;
            $breadcrumbs = ['Billing' => $http->url('/billing'), 'Receipts' => $http->url('/billing/receipts'), $title => null];
        } elseif (preg_match("~\A/billing/receipts/({$id})\z~", $path, $match)) {
            $section = 'receipts';
            $receipt = $reads->receipt($match[1]) ?? Http::fail(404, 'Not found.');
            $part = 'billing-receipt';
            $title = $receipt['receipt_number'];
            $allocated = array_column($receipt['allocations'], 'amount', 'invoice_id');
            $open = $receipt['status'] === 'active' ? $reads->openInvoices($receipt['client_id']) : [];
            $breadcrumbs = ['Billing' => $http->url('/billing'), 'Receipts' => $http->url('/billing/receipts'), $title => null];
        } elseif (preg_match("~\A/billing/clients/({$id})(/print)?\z~", $path, $match)) {
            $client = $reads->client($match[1]) ?? Http::fail(404, 'Not found.');
            [$from, $to] = self::range($_GET);
            $statement = $reads->statement($client['id'], $from, $to);
            if (isset($match[2])) {
                header('Cache-Control: private, no-store');
                require $viewDir.'/billing-statement-print.php';
                exit;
            }
            $part = 'billing-statement';
            $title = 'Statement · '.$client['name'];
            $breadcrumbs = ['Billing' => $http->url('/billing'), $client['name'] => null];
        } elseif ($path === '/billing/settings') {
            $section = 'settings';
            $title = 'Billing settings';
            $part = 'billing-settings';
        } else {
            Http::fail(404, 'Not found.');
        }
        require $viewDir.'/workspace.php';
        exit;
    }

    private static function range(array $query): array
    {
        $pick = static fn (string $key): ?string => is_string($query[$key] ?? null) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $query[$key])
            && checkdate((int) substr($query[$key], 5, 2), (int) substr($query[$key], 8, 2), (int) substr($query[$key], 0, 4)) ? $query[$key] : null;

        return [$pick('from'), $pick('to')];
    }

    private static function overviewResource(array $overview): array
    {
        $money = static fn (array $row): array => array_map(static fn ($value) => is_int($value) ? BillingMoney::toDb($value) : $value, $row);
        $out = $money(array_diff_key($overview, array_flip(['ageing', 'ageing_totals', 'debtors'])));
        foreach (['unbilled', 'drafts', 'open_invoices', 'receipts_this_month', 'invoices_fy'] as $count) {
            $out[$count] = $overview[$count];
        }
        $out['ageing'] = array_map(static fn (array $row): array => $money(array_diff_key($row, ['invoices' => 1])) + ['invoices' => $row['invoices']], $overview['ageing']);
        $out['ageing_totals'] = $money($overview['ageing_totals']);
        $out['top_debtors'] = array_map(static fn (array $row): array => ['client_id' => $row['client_id'], 'client_name' => $row['client_name'],
            'total' => BillingMoney::toDb($row['total'])], $overview['debtors']);

        return $out;
    }

    private static function settingsResource(array $settings): array
    {
        unset($settings['firm_id']);
        $settings['gst_registered'] = (bool) $settings['gst_registered'];
        $settings['payment_terms_days'] = (int) $settings['payment_terms_days'];

        return $settings;
    }

    private static function invoiceList(array $listing): array
    {
        return ['count' => $listing['count'], 'total_pages' => $listing['pages'], 'current_page' => $listing['page'],
            'total' => BillingMoney::toDb($listing['sum_total']), 'balance' => BillingMoney::toDb($listing['sum_balance']),
            'results' => array_map([BillingReads::class, 'invoiceResource'], $listing['rows'])];
    }

    private static function receiptList(array $listing): array
    {
        return ['count' => $listing['count'], 'total_pages' => $listing['pages'], 'current_page' => $listing['page'],
            'amount' => BillingMoney::toDb($listing['sum_amount']), 'tds' => BillingMoney::toDb($listing['sum_tds']),
            'results' => array_map(static fn (array $row): array => array_intersect_key($row, array_flip(['id', 'client_id', 'client_name',
                'receipt_number', 'status', 'receipt_date', 'amount', 'tds_amount', 'mode', 'cheque_number', 'cheque_date', 'reference', 'allocated',
                'invoice_numbers', 'cancel_reason'])), $listing['rows'])];
    }

    private static function receiptResource(array $receipt): array
    {
        return array_intersect_key($receipt, array_flip(['id', 'client_id', 'client_name', 'receipt_number', 'status', 'receipt_date', 'amount',
            'tds_amount', 'mode', 'cheque_number', 'cheque_date', 'reference', 'notes', 'cancel_reason', 'cancelled_at', 'created_at']))
            + ['allocations' => array_map(static fn (array $row): array => array_intersect_key($row, array_flip(['invoice_id', 'invoice_number', 'amount'])),
                $receipt['allocations']), 'unallocated' => BillingMoney::toDb($receipt['unallocated'])];
    }
}
