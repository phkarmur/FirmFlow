<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\ApiPagination;
use App\Http\Resources\FirmResource;
use App\Models\Branch;
use App\Models\Firm;
use App\Services\AuditTrail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

final class FirmController
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(new FirmResource($this->firm($request)));
    }

    public function update(Request $request): JsonResponse
    {
        $firm = $this->firm($request);
        if (! $request->user()->isSuperadmin()) {
            return response()->json(['error' => 'Only the Superadmin can change firm settings.'], 403);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'timezone' => ['timezone:all', 'max:50'],
            'date_format' => [Rule::in(['DD-MM-YYYY', 'DD/MM/YYYY', 'YYYY-MM-DD'])],
            'fy_start_month' => ['integer', 'between:1,12'],
            'long_due_days' => ['integer', 'between:1,365'],
            'max_upload_mb' => ['integer', 'between:1,50'],
            'staff_can_create_task' => ['boolean'],
            'staff_can_complete' => ['boolean'],
            'allow_pickup' => ['boolean'],
        ]);
        if (array_key_exists('legal_name', $data)) {
            $data['legal_name'] ??= '';
        }

        return DB::transaction(function () use ($firm, $data, $request): JsonResponse {
            $firm = Firm::whereKey($firm->id)->lockForUpdate()->firstOrFail();
            if (isset($data['fy_start_month']) && (int) $data['fy_start_month'] !== $firm->fy_start_month && $firm->hasTasks()) {
                return response()->json(['fy_start_month' => 'Financial year start month cannot change after tasks exist.'], 400);
            }

            $previous = (new FirmResource($firm))->resolve($request);
            $firm->update($data);
            $updated = (new FirmResource($firm->refresh()))->resolve($request);
            $this->audit->record($firm->id, 'firm.settings_update', 'Firm', $firm->id, oldValue: $previous, newValue: $updated, request: $request);

            return response()->json($updated);
        });
    }

    public function uploadLogo(Request $request): JsonResponse
    {
        $firm = $this->firm($request);
        abort_unless($request->user()->isSuperadmin(), 403);

        $uploaded = $request->file('logo');
        if (! $uploaded || ! $uploaded->isValid()) {
            return response()->json(['logo' => 'Choose an image file.'], 400);
        }
        if ($uploaded->getSize() > 1024 * 1024) {
            return response()->json(['logo' => 'The logo must be 1 MB or smaller.'], 400);
        }

        $image = @getimagesize($uploaded->getPathname());
        $type = match ($image[2] ?? null) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        if (! $type) {
            return response()->json(['logo' => 'Use a PNG, JPEG or WEBP image.'], 400);
        }
        if ($image[0] > 2000 || $image[1] > 2000) {
            return response()->json(['logo' => 'The logo must be at most 2000 x 2000 pixels.'], 400);
        }

        $bytes = $uploaded->getContent();
        if (! @imagecreatefromstring($bytes)) {
            return response()->json(['logo' => 'Use a PNG, JPEG or WEBP image.'], 400);
        }
        $disk = Storage::disk('public');
        $path = Str::replace('-', '', (string) Str::uuid()).'.'.$type;
        abort_unless($disk->put('firm_logos/'.$path, $bytes), 500, 'Could not save firm logo.');
        try {
            return $this->saveLogo($request, $firm, 'firm_logos/'.$path, ['format' => $type, 'size' => strlen($bytes)]);
        } catch (Throwable $exception) {
            $disk->delete('firm_logos/'.$path);

            throw $exception;
        }
    }

    public function deleteLogo(Request $request): JsonResponse
    {
        $firm = $this->firm($request);
        abort_unless($request->user()->isSuperadmin(), 403);

        return $this->saveLogo($request, $firm, null, null);
    }

    public function branches(Request $request, ApiPagination $pages): JsonResponse
    {
        return response()->json($pages->paginate($request, $this->activeBranches($request), $this->branch(...)));
    }

    public function showBranch(Request $request, string $id): JsonResponse
    {
        return response()->json($this->branch($this->activeBranches($request)->findOrFail($id)));
    }

    private function saveLogo(Request $request, Firm $firm, ?string $path, ?array $details): JsonResponse
    {
        [$firm, $previous] = DB::transaction(function () use ($firm, $path, $details, $request): array {
            $firm = Firm::whereKey($firm->id)->lockForUpdate()->firstOrFail();
            $old = $firm->logo;
            if ($old !== $path) {
                $firm->update(['logo' => $path]);
                $this->audit->record($firm->id, $path ? 'firm.logo_update' : 'firm.logo_remove', 'Firm', $firm->id,
                    newValue: $details, request: $request);
            }

            return [$firm, $old];
        });

        if ($previous && $previous !== $path) {
            Storage::disk('public')->delete($previous);
        }

        return response()->json(new FirmResource($firm));
    }

    private function firm(Request $request): Firm
    {
        abort_unless($request->user()->isAdmin(), 403);
        abort_unless($request->user()->firm, 404, 'No firm associated with current user.');

        return $request->user()->firm;
    }

    private function activeBranches(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor->firm_id || $actor->is_superuser, 403);

        return Branch::where('firm_id', $actor->firm_id)->where('is_active', true)->orderBy('id');
    }

    private function branch(Branch $branch): array
    {
        return $branch->only(['id', 'name', 'code', 'is_default', 'is_active'])
            + ['firm' => $branch->firm_id, 'created_at' => $branch->created_at->toISOString()];
    }
}
