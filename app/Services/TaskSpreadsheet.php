<?php

namespace App\Services;

use App\Enums\CatalogSection;
use App\Models\Client;
use App\Models\FinancialYear;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class TaskSpreadsheet
{
    public const TEMPLATE = [
        ['Client Name', 'Client PAN', 'Task Type Code', 'Period', 'Due Date', 'Priority', 'Assignee Email'],
        ['Apex Technologies Private Limited', 'AABCA1234F', 'GSTR3B', 'Apr 2026', '2026-05-20', 'normal', ''],
        ['Ananya Sharma', '', 'ITR-IND', 'FY 2025-26', '2026-07-31', 'high', ''],
    ];

    public function __construct(
        private readonly SpreadsheetRows $rows,
        private readonly TaskWorkflow $workflow,
        private readonly FinancialCalendar $calendar,
        private readonly ServiceCatalog $catalog,
        private readonly ClientIdentifiers $identifiers,
        private readonly PanEncryption $pan,
        private readonly AuditTrail $audit,
    ) {}

    public function import(User $actor, UploadedFile $file): array
    {
        $created = [];
        $errors = [];
        $number = 1;
        foreach ($this->rows->rows($file) as $row) {
            $number++;
            try {
                $data = $this->resolve($actor, $row);
                $created[] = $this->workflow->create($actor->firm, $data, $actor)->task_number;
            } catch (ValidationException $exception) {
                $errors[] = ['row' => $number, 'error' => $exception->getMessage()];
            }
        }

        $this->audit->record($actor->firm_id, 'task.bulk_import', 'Task', $actor->firm_id, actorId: $actor->id,
            newValue: ['imported_count' => count($created), 'error_count' => count($errors)]);

        return ['imported_count' => count($created), 'tasks' => $created, 'errors' => $errors];
    }

    private function resolve(User $actor, array $row): array
    {
        $clientName = $this->first($row, ['Client PAN', 'Client Name', 'Client']);
        $typeName = $this->first($row, ['Task Type Code', 'Task Type', 'Service']);
        $periodName = $this->first($row, ['Period', 'Period Label']);
        $roleEmail = $this->first($row, ['Assignee Email', 'Assignee']);
        $priority = strtolower($this->first($row, ['Priority']));
        $date = $this->first($row, ['Due Date', 'Due']);

        $clients = Client::where('firm_id', $actor->firm_id)->orderBy('name');
        $client = $this->identifiers->isPan($clientName) ? (clone $clients)->where('pan_hash', $this->pan->blindIndex($clientName))->first() : null;
        $client ??= (clone $clients)->whereRaw('lower(pan_masked) = ?', [mb_strtolower($clientName)])->where('pan_masked', '<>', '')->first()
            ?? $clients->whereRaw('lower(name) = ?', [mb_strtolower($clientName)])->first();
        if (! $client) {
            throw ValidationException::withMessages(['client' => $clientName === '' ? 'Missing Client PAN or Name.' : 'Client not found.']);
        }

        $types = $this->catalog->query(CatalogSection::TaskTypes, $actor)->orderBy('name');
        $type = (clone $types)->whereRaw('lower(code) = ?', [mb_strtolower($typeName)])->where('code', '<>', '')->first()
            ?? $types->whereRaw('lower(name) = ?', [mb_strtolower($typeName)])->first();
        if (! $type) {
            throw ValidationException::withMessages(['task_type' => $typeName === '' ? 'Missing Task Type code or name.' : "Task Type not found for '{$typeName}'."]);
        }

        $period = $periodName !== '' ? $this->calendar->periods($actor->firm_id)->whereRaw('lower(label) = ?', [mb_strtolower($periodName)])->orderBy('start_date')->first() : null;
        $fy = $period?->fy_id ?? FinancialYear::where('firm_id', $actor->firm_id)->orderByDesc('start_date')->value('id');
        $assigned = $roleEmail !== '' ? User::withEmail($roleEmail)->where('firm_id', $actor->firm_id)->first() : null;
        $due = null;
        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y'] as $format) {
            $parsed = $date === '' ? false : DateTimeImmutable::createFromFormat('!'.$format, $date);
            if ($parsed && $parsed->format($format) === $date) {
                $due = $parsed->format('Y-m-d');
                break;
            }
        }

        return [
            'client' => $client->id, 'task_type' => $type->id, 'period' => $period?->id, 'fy' => $fy,
            'priority' => $priority === 'high' ? 'high' : 'normal', 'due_date' => $due, 'assigned_user' => $assigned?->id,
            'branch' => $actor->firm->branches()->orderByDesc('is_default')->orderBy('id')->value('id'), 'source' => 'import',
        ];
    }

    private function first(array $row, array $names): string
    {
        foreach ($names as $name) {
            if (! empty($row[$name])) {
                return $row[$name];
            }
        }

        return '';
    }
}
