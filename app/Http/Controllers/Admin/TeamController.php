<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\ApiPagination;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\AccountPasswords;
use App\Services\TeamManagement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class TeamController
{
    public function __construct(private readonly TeamManagement $team, private readonly UserPolicy $policy) {}

    public function index(Request $request, ApiPagination $pages): JsonResponse
    {
        $users = $this->query($request)->orderBy('id');

        return response()->json($pages->paginate($request, $users, fn (User $user) => new UserResource($user)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(new UserResource($this->query($request)->findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $firm = $request->user()->firm;
        $data = $this->validate($request);
        abort_unless($this->policy->manage($request->user(), role: isset($data['system_role']) ? UserRole::from($data['system_role']) : null), 403,
            'Only a Superadmin can create, edit or promote a Superadmin.');

        $user = $this->team->create($firm, $data, $request);

        return response()->json($user->only(['id', 'email', 'full_name', 'phone', 'designation', 'system_role', 'hourly_cost', 'can_create_tasks'])
            + ['joined_on' => $user->joined_on?->toDateString()], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $target = $this->query($request)->findOrFail($id);
        $data = $this->validate($request, $target);
        abort_unless($this->policy->manage($request->user(), $target, isset($data['system_role']) ? UserRole::from($data['system_role']) : null), 403,
            'Only a Superadmin can create, edit or promote a Superadmin.');

        return response()->json(new UserResource($this->team->update($target, $data, $request)));
    }

    public function temporaryPassword(Request $request, string $id): JsonResponse
    {
        $target = $this->query($request)->findOrFail($id);

        return response()->json([
            'temporary_password' => $this->team->setTemporaryPassword($target, $request),
            'message' => "Give this password to {$target->full_name}. They must change it when they sign in.",
        ])->header('Cache-Control', 'no-store');
    }

    public function mentionable(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->firm_id || $actor->is_superuser, 403);

        return response()->json($actor->firm?->users()->where('is_active', true)
            ->get(['id', 'full_name', 'email', 'designation', 'system_role']) ?? []);
    }

    private function query(Request $request): Builder
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin(), 403);

        return User::query()->where('firm_id', $actor->firm_id)
            ->when(! $actor->firm_id, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->with(['branches', 'firm']);
    }

    private function validate(Request $request, ?User $target = null): array
    {
        $input = $request->all();
        if (isset($input['email']) && is_string($input['email'])) {
            $input['email'] = mb_strtolower($input['email']);
        }
        $rules = [
            'email' => [$target ? 'sometimes' : 'required', 'email', 'max:254', function ($attribute, $value, $fail) use ($target): void {
                if (User::withEmail($value)->when($target, fn (Builder $query) => $query->whereKeyNot($target->id))->exists()) {
                    $fail($target ? 'A user with this email already exists.' : 'user with this email already exists.');
                }
            }],
            'full_name' => [$target ? 'sometimes' : 'required', 'required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'designation' => ['sometimes', 'nullable', 'string', 'max:100'],
            'system_role' => ['sometimes', Rule::enum(UserRole::class)],
            'hourly_cost' => ['nullable', 'numeric', 'decimal:0,2', 'between:-99999999.99,99999999.99'],
            'joined_on' => ['nullable', 'date_format:Y-m-d'],
            'can_create_tasks' => ['nullable', 'boolean'],
        ];

        $rules += $target
            ? ['is_active' => ['boolean'], 'left_on' => ['nullable', 'date_format:Y-m-d']]
            : ['password' => ['nullable', 'string', 'min:10', 'max:4096'], 'branch_ids' => ['array'], 'branch_ids.*' => ['uuid']];

        $data = Validator::make($input, $rules)->validate();
        foreach (['phone', 'designation'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] ??= '';
            }
        }
        if (! empty($data['password']) && ($errors = app(AccountPasswords::class)->errors($data['password'], $data['email']))) {
            throw ValidationException::withMessages(['password' => $errors]);
        }

        return $data;
    }
}
