<?php

namespace App\Http\Controllers\Api;

use App\Enums\CatalogSection;
use App\Helpers\FirmDate;
use App\Http\Controllers\ApiPagination;
use App\Http\Resources\FinancialYearResource;
use App\Http\Resources\PeriodResource;
use App\Models\FinancialYear;
use App\Models\Firm;
use App\Services\FinancialCalendar;
use App\Services\ServiceCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class PeriodsController
{
    public function __construct(private readonly FinancialCalendar $calendar, private readonly ApiPagination $pages) {}

    public function years(Request $request): JsonResponse
    {
        return response()->json($this->pages->paginate($request, $this->yearQuery($request), fn ($year) => new FinancialYearResource($year)));
    }

    public function year(Request $request, string $id): JsonResponse
    {
        return response()->json(new FinancialYearResource($this->yearQuery($request)->findOrFail($id)));
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->pages->paginate($request, $this->periodQuery($request), fn ($period) => new PeriodResource($period)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(new PeriodResource($this->periodQuery($request)->findOrFail($id)));
    }

    public function suggest(Request $request, ServiceCatalog $catalog): JsonResponse
    {
        $firm = $this->firm($request);
        $id = $request->string('task_type')->toString();
        $type = Str::isUuid($id) ? $catalog->query(CatalogSection::TaskTypes, $request->user())->find($id) : null;
        if (! $firm || ! $type) {
            return response()->json(['task_type' => 'Task type not found.'], 400);
        }
        $offset = filter_var($request->query('offset', -1), FILTER_VALIDATE_INT);
        if ($offset === false) {
            return response()->json(['offset' => 'Offset must be a number.'], 400);
        }
        $today = FirmDate::today($firm->timezone);
        $period = $type->period_kind === 'none' ? null : $this->calendar->findPeriod($firm, $type->period_kind, $today, $offset);
        $fy = $period?->financialYear ?? $this->calendar->findPeriod($firm, 'year', $today)?->financialYear;

        return response()->json([
            'period' => $period ? new PeriodResource($period) : null,
            'fy' => $fy?->only(['id', 'label']),
            'period_kind' => $type->period_kind,
            'offset' => $offset,
        ]);
    }

    private function yearQuery(Request $request): Builder
    {
        return FinancialYear::where('firm_id', $this->firm($request)?->id)->with('periods')->orderByDesc('start_date');
    }

    private function periodQuery(Request $request): Builder
    {
        $query = $this->calendar->periods($this->firm($request)?->id);
        foreach (['fy_id', 'kind'] as $field) {
            $value = $request->query($field);
            if (is_string($value) && $value !== '') {
                $query->where($field, $value);
            }
        }

        return $query->orderBy('start_date', $request->query('order') === 'asc' ? 'asc' : 'desc')->orderBy('sequence')->orderBy('id');
    }

    private function firm(Request $request): ?Firm
    {
        $actor = $request->user();
        abort_unless($actor->firm_id || $actor->is_superuser, 403);

        return $actor->firm;
    }
}
