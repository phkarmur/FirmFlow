<?php

namespace App\Services;

use App\Enums\CatalogSection;
use App\Models\BaseModel;
use App\Models\Milestone;
use App\Models\PendingIssueLabel;
use App\Models\TaskType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ServiceCatalog
{
    public function query(CatalogSection $section, User $actor): Builder
    {
        $query = $section->model()::query();
        $parent = $section->parent();
        if ($parent) {
            $query->whereIn($section->parentField().'_id', $this->query($parent, $actor)->select('id'));
        } else {
            $query->where('firm_id', $actor->firm_id);
        }

        return $query;
    }

    public function listing(CatalogSection $section, Request $request): Builder
    {
        $actor = $request->user();
        $query = $this->query($section, $actor);
        $with = match ($section) {
            CatalogSection::Categories => ['services.taskTypes.milestones', 'services.taskTypes.todoTemplates'],
            CatalogSection::Services => ['category', 'taskTypes.milestones', 'taskTypes.todoTemplates'],
            CatalogSection::TaskTypes => ['service.category', 'milestones', 'todoTemplates'],
            CatalogSection::Calendar => ['firm'],
            default => [],
        };
        $query->with($with);

        if ($section === CatalogSection::IssueLabels && $request->query('include_inactive') !== 'true') {
            $query->where('is_active', true);
        }
        if ($section === CatalogSection::Calendar && $request->query('active') === 'true') {
            $query->where('is_active', true);
        }

        $order = match ($section) {
            CatalogSection::Categories, CatalogSection::Services => ['sort_order', 'name'],
            CatalogSection::Milestones, CatalogSection::Checklists => ['sort_order'],
            CatalogSection::Calendar => ['sort_order', 'title'],
            default => ['name'],
        };
        foreach ($order as $column) {
            $query->orderBy($column);
        }

        return $query->orderBy('id');
    }

    public function attributes(CatalogSection $section, Request $request, ?BaseModel $record = null): array
    {
        $actor = $request->user();
        $input = $request->all();
        $required = $request->isMethod('PATCH') ? 'sometimes' : 'required';
        $sort = ['sort_order' => ['integer', 'between:0,4294967295']];
        $active = ['is_active' => ['boolean']];
        $name = ['name' => [$required, 'required', 'string', 'max:150']];
        $flags = ['boolean'];
        $rules = match ($section) {
            CatalogSection::Categories, CatalogSection::Services => $name + $sort + $active,
            CatalogSection::TaskTypes => $name + $active + [
                'code' => ['nullable', 'string', 'max:50'],
                'default_due_rule' => ['nullable', 'array'],
                'recurrence' => [Rule::in(TaskType::RECURRENCES)],
                'default_priority' => [Rule::in(['normal', 'high'])],
                'period_kind' => [Rule::in(TaskType::PERIOD_KINDS)],
                'uses_assessment_year' => $flags,
                'requires_fy' => $flags,
                'requires_period' => $flags,
                'is_billable_default' => $flags,
                'allow_out_of_order_milestones' => $flags,
            ],
            CatalogSection::Checklists => $sort + [
                'text' => [$required, 'required', 'string', 'max:255'],
                'is_mandatory' => $flags,
            ],
            CatalogSection::Milestones => $name + $sort + [
                'is_terminal' => $flags,
                'can_be_completed_by' => ['array', 'list'],
                'can_be_completed_by.*' => [Rule::in(Milestone::ROLES)],
                'auto_resolve_issue_labels' => ['array', 'list'],
                'auto_resolve_issue_labels.*' => ['string', Rule::exists((new PendingIssueLabel)->getTable(), 'name')->where('firm_id', $actor->firm_id)],
            ],
            CatalogSection::IssueLabels => $active + [
                'name' => [$required, 'required', 'string', 'max:100'],
                'is_client_side' => $flags,
                'blocks_completion' => $flags,
            ],
            CatalogSection::Calendar => $active + $sort + [
                'code' => [$required, 'required', 'string', 'max:30'],
                'title' => [$required, 'required', 'string', 'max:150'],
                'scope' => ['nullable', 'string', 'max:150'],
                'description' => ['nullable', 'string', 'max:255'],
                'due_day' => [$required, 'required', 'integer', 'between:1,31'],
                'due_months' => ['array', 'list'],
                'due_months.*' => ['integer', 'between:1,12'],
                'warn_days' => ['integer', 'between:0,15'],
            ],
        };

        $parentField = $section->parentField();
        if ($parentField) {
            $rules[$parentField] = [$required, 'required', 'uuid', function ($field, $id, $fail) use ($actor, $section): void {
                if (! $this->query($section->parent(), $actor)->whereKey($id)->exists()) {
                    $fail('Not found in this firm.');
                }
            }];
        }
        $data = Validator::make($input, $rules)->validate();

        if ($parentField && isset($data[$parentField])) {
            $data[$parentField.'_id'] = $data[$parentField];
            unset($data[$parentField]);
        }
        if (! $parentField && ! $record) {
            $data['firm_id'] = $actor->firm_id;
        }
        foreach (['code', 'scope', 'description'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] ??= '';
            }
        }

        if ($section === CatalogSection::TaskTypes) {
            if (array_key_exists('default_due_rule', $data)) {
                $data['default_due_rule'] = app(DueDateRules::class)->normalize($data['default_due_rule']) ?: (object) [];
            }
            if (($data['period_kind'] ?? $record?->period_kind) === 'none') {
                $data['requires_period'] = false;
            }
            if ($record?->is_active && array_key_exists('is_active', $data) && ! (bool) $data['is_active']
                && Schema::hasTable('bulk_bulkbatch') && DB::table('bulk_bulkbatch')->where('task_type_id', $record->id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['is_active' => 'An active recurring batch uses this task type. Deactivate the batch first.']);
            }
        }
        if ($section === CatalogSection::Calendar) {
            if (isset($data['code'])) {
                $data['code'] = mb_strtoupper($data['code']);
            }
            if (isset($data['due_months'])) {
                $months = array_values(array_unique(array_map('intval', $data['due_months'])));
                sort($months);
                $data['due_months'] = count($months) === 12 ? [] : $months;
            }
        }

        $this->assertUnique($section, $actor, $data, $record);

        return $data;
    }

    public function reorder(TaskType $type, string $relation, array $ids): TaskType
    {
        return DB::transaction(function () use ($type, $relation, $ids): TaskType {
            $locked = TaskType::whereKey($type->id)->lockForUpdate()->firstOrFail();
            $byId = $locked->{$relation}()->lockForUpdate()->get()->keyBy('id');
            if (count($ids) !== $byId->count() || count(array_unique($ids)) !== count($ids) || array_diff($ids, $byId->keys()->all()) !== []) {
                $noun = $relation === 'milestones' ? 'milestone of this task type' : 'checklist item';
                throw ValidationException::withMessages(['error' => "Send every {$noun} exactly once."]);
            }

            foreach ($ids as $index => $id) {
                $item = $byId[$id];
                if ($item->sort_order !== $index + 1) {
                    $item->update(['sort_order' => $index + 1]);
                }
            }

            return $locked->load(['service.category', 'milestones', 'todoTemplates']);
        });
    }

    private function assertUnique(CatalogSection $section, User $actor, array $data, ?BaseModel $record): void
    {
        if (in_array($section, [CatalogSection::Checklists, CatalogSection::Milestones], true)) {
            return;
        }

        $field = $section === CatalogSection::Calendar ? 'code' : 'name';
        $value = $data[$field] ?? $record?->{$field};
        if ($value === null) {
            return;
        }
        $query = $this->query($section, $actor)->when($record, fn (Builder $query) => $query->whereKeyNot($record->id));
        $parent = $section->parentField();
        if ($parent) {
            $fk = $parent.'_id';
            $query->where($fk, $data[$fk] ?? $record?->{$fk});
        }
        if ($section === CatalogSection::Calendar) {
            $query->whereRaw('lower(code) = ?', [mb_strtolower($value)]);
        } else {
            $query->where('name', $value);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                $field => $section === CatalogSection::Calendar
                    ? 'Another calendar item already uses this code.'
                    : 'A record with this name already exists here.',
            ]);
        }
    }
}
