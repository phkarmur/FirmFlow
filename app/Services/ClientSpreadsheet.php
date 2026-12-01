<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ClientSpreadsheet
{
    public const TEMPLATE = [
        ['Client Name', 'Client Type', 'PAN', 'GSTIN', 'Email', 'Phone', 'Contact Person', 'State Code'],
        ['Apex Tech Pvt Ltd', 'company', 'AABCA1234F', '27AABCA1234F1Z9', 'accounts@apex.com', '9820012345', 'Ramesh Mehra', '27'],
        ['Rajesh Gupta HUF', 'huf', 'AABHR9999M', '', 'rajesh@gupta.com', '9988776655', 'Rajesh Gupta', '07'],
    ];

    public function __construct(
        private readonly ClientIdentifiers $identifiers,
        private readonly PanEncryption $pan,
        private readonly AuditTrail $audit,
        private readonly SpreadsheetRows $reader,
    ) {}

    public function import(User $actor, UploadedFile $file): array
    {
        $errors = [];
        $clients = [];
        $number = 1;
        foreach ($this->reader->rows($file) as $row) {
            $row = $this->defaults($row);
            $number++;
            $name = $row['Client Name'] ?: ($row['Name'] ?: $row['name']);
            if ($name === '') {
                $errors[] = ['row' => $number, 'error' => 'Missing client name.'];

                continue;
            }

            try {
                $data = $this->readClient($row, $name);
                $clients[] = $this->persist($actor, $data);
            } catch (ValidationException $exception) {
                $errors[] = ['row' => $number, 'client' => $name, 'error' => $exception->getMessage()];
            }
        }

        $this->audit->record($actor->firm_id, 'client.bulk_import', 'Client', $actor->firm_id, actorId: $actor->id,
            newValue: ['imported_count' => count($clients), 'error_count' => count($errors)]);

        return ['imported_count' => count($clients), 'errors' => $errors, 'clients' => $clients];
    }

    private function readClient(array $row, string $name): array
    {
        $pan = $this->identifiers->pan($row['PAN'] ?: $row['pan']);
        $gstin = $this->identifiers->gstin($row['GSTIN'] ?: $row['gstin'], $pan);
        $type = strtolower($row['Client Type'] ?: $row['type']);
        $email = $row['Email'] ?: $row['email'];
        $phone = $row['Phone'] ?: $row['phone'];
        $contact = $row['Contact Person'] ?: $row['Contact Name'];
        $state = $gstin !== '' ? substr($gstin, 0, 2) : $row['State Code'];

        foreach (['name' => [$name, 255], 'email' => [$email, 254], 'phone' => [$phone, 25], 'contact' => [$contact, 150], 'state_code' => [$state, 2]] as $field => [$value, $limit]) {
            if (mb_strlen($value) > $limit) {
                throw ValidationException::withMessages([$field => "The {$field} cannot exceed {$limit} characters."]);
            }
        }

        return [
            'name' => $name,
            'pan' => $pan,
            'gstin' => $gstin,
            'client_type' => array_key_exists($type, Client::TYPES) ? $type : 'company',
            'email' => $email,
            'phone' => $phone,
            'state_code' => $state,
            'contact' => $contact,
        ];
    }

    private function persist(User $actor, array $data): string
    {
        return DB::transaction(function () use ($actor, $data): string {
            Firm::whereKey($actor->firm_id)->lockForUpdate()->firstOrFail();
            $pan = $data['pan'];
            $contact = $data['contact'];
            unset($data['pan'], $data['contact']);

            if ($pan !== '') {
                $existing = Client::where('firm_id', $actor->firm_id)->where('pan_hash', $this->pan->blindIndex($pan))
                    ->where('name', '<>', $data['name'])->orderBy('name')->first();
                if ($existing) {
                    throw ValidationException::withMessages(['pan' => "PAN already belongs to existing client \"{$existing->name}\"."]);
                }
            }

            $client = Client::orderBy('id')->firstOrCreate(['firm_id' => $actor->firm_id, 'name' => $data['name']], $data);
            if ($pan !== '') {
                $client->setPan($pan, $this->pan);
                $client->save();
            }
            if ($contact !== '') {
                $client->contacts()->firstOrCreate(['name' => $contact], [
                    'email' => $data['email'], 'phone' => $data['phone'], 'is_primary' => true,
                ]);
            }

            return $client->name;
        });
    }

    private function defaults(array $row): array
    {
        return $row + array_fill_keys([
            ...self::TEMPLATE[0], 'Name', 'name', 'pan', 'gstin', 'type', 'email', 'phone', 'Contact Name',
        ], '');
    }
}
