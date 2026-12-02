<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class ClientImport
{
    private const TEMPLATE = [
        ['Client Name', 'Client Type', 'PAN', 'GSTIN', 'Email', 'Phone', 'Contact Person', 'State Code'],
        ['Apex Tech Pvt Ltd', 'company', 'AABCA1234F', '27AABCA1234F1Z9', 'accounts@apex.com', '9820012345', 'Ramesh Mehra', '27'],
        ['Rajesh Gupta HUF', 'huf', 'AABHR9999M', '', 'rajesh@gupta.com', '9988776655', 'Rajesh Gupta', '07'],
    ];

    public function __construct(private readonly PDO $db, private readonly Clients $clients, private readonly PanEncryption $pan) {}

    public function template(): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="clients_import_template.csv"');
        $stream = fopen('php://output', 'wb');
        foreach (self::TEMPLATE as $row) {
            fputcsv($stream, $row, escape: '', eol: "\r\n");
        }
        fclose($stream);
        exit;
    }

    public function import(array $actor, array $firm, array $upload): array
    {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_uploaded_file($upload['tmp_name'] ?? '')) {
            throw new InvalidFields(['file' => 'Please upload a spreadsheet file.']);
        }
        if ($upload['size'] > $firm['max_upload_mb'] * 1024 * 1024) {
            throw new InvalidFields(['file' => 'This spreadsheet exceeds the practice upload limit.']);
        }

        $reader = new SpreadsheetRows();
        $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
        $clients = $errors = [];
        $number = 1;
        foreach ($reader->read($upload['tmp_name'], $extension) as $row) {
            $number++;
            $row += array_fill_keys([...self::TEMPLATE[0], 'Name', 'name', 'pan', 'gstin', 'type', 'email', 'phone', 'Contact Name'], '');
            $name = $row['Client Name'] ?: ($row['Name'] ?: $row['name']);
            if ($name === '') {
                $errors[] = ['row' => $number, 'error' => 'Missing client name.'];
                continue;
            }
            try {
                $clients[] = $this->persist($actor, $this->read($row, $name));
            } catch (InvalidFields $error) {
                $errors[] = ['row' => $number, 'client' => $name, 'error' => array_values($error->errors)[0]];
            }
        }
        $this->clients->audit($actor, $actor['firm_id'], 'client.bulk_import', [
            'imported_count' => count($clients), 'error_count' => count($errors),
        ]);

        return ['imported_count' => count($clients), 'errors' => $errors, 'clients' => $clients];
    }

    private function read(array $row, string $name): array
    {
        $identifiers = new ClientIdentifiers();
        $pan = $identifiers->pan($row['PAN'] ?: $row['pan']);
        $gstin = $identifiers->gstin($row['GSTIN'] ?: $row['gstin'], $pan);
        $type = strtolower($row['Client Type'] ?: $row['type']);
        $email = $row['Email'] ?: $row['email'];
        $phone = $row['Phone'] ?: $row['phone'];
        $contact = $row['Contact Person'] ?: $row['Contact Name'];
        $state = $gstin !== '' ? substr($gstin, 0, 2) : $row['State Code'];
        foreach (['name' => [$name, 255], 'email' => [$email, 254], 'phone' => [$phone, 25],
            'contact' => [$contact, 150], 'state_code' => [$state, 2]] as $field => [$value, $limit]) {
            if (mb_strlen($value) > $limit) {
                throw new InvalidFields([$field => "The {$field} cannot exceed {$limit} characters."]);
            }
        }

        return [
            'name' => $name, 'pan' => $pan, 'gstin' => $gstin,
            'client_type' => isset(Clients::TYPES[$type]) ? $type : 'company',
            'email' => $email, 'phone' => $phone, 'state_code' => $state, 'contact' => $contact,
        ];
    }

    private function persist(array $actor, array $data): string
    {
        $this->db->beginTransaction();
        try {
            $firm = $actor['firm_id'];
            Database::query($this->db, 'SELECT id FROM accounts_firm WHERE id = ? FOR UPDATE', [$firm]);
            $pan = $data['pan'];
            $contact = $data['contact'];
            unset($data['pan'], $data['contact']);
            $hash = $this->pan->blindIndex($pan);
            if ($pan !== '') {
                $duplicate = Database::query($this->db, 'SELECT name FROM clients_client WHERE firm_id = ?
                    AND pan_hash = ? AND name <> ? ORDER BY name LIMIT 1', [$firm, $hash, $data['name']])->fetchColumn();
                if ($duplicate !== false) {
                    throw new InvalidFields(['pan' => "PAN already belongs to existing client \"{$duplicate}\"."]);
                }
            }

            $id = Database::query($this->db, 'SELECT id FROM clients_client WHERE firm_id = ? AND name = ? ORDER BY id LIMIT 1',
                [$firm, $data['name']])->fetchColumn();
            $stamp = gmdate('Y-m-d H:i:s');
            if (!$id) {
                $id = Database::uuid();
                Database::insert($this->db, 'clients_client', [
                    'id' => $id, 'firm_id' => $firm, 'pan_encrypted' => '', 'address' => '', 'notes' => '',
                    'created_at' => $stamp, 'updated_at' => $stamp,
                ] + $data);
            }
            if ($pan !== '') {
                Database::query($this->db, 'UPDATE clients_client SET pan_encrypted = ?, pan_masked = ?, pan_hash = ?, updated_at = ?
                    WHERE id = ? AND firm_id = ?', [$this->pan->encrypt($pan), $this->pan->mask($pan), $hash, $stamp, $id, $firm]);
            }
            if ($contact !== '' && !Database::query($this->db, 'SELECT id FROM clients_clientcontact
                WHERE client_id = ? AND name = ? LIMIT 1', [$id, $contact])->fetchColumn()) {
                Database::insert($this->db, 'clients_clientcontact', [
                    'id' => Database::uuid(), 'client_id' => $id, 'name' => $contact,
                    'email' => $data['email'], 'phone' => $data['phone'], 'is_primary' => 1,
                    'created_at' => $stamp, 'updated_at' => $stamp,
                ]);
            }
            $this->db->commit();

            return $data['name'];
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }
}
