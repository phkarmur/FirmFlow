<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ApiPagination;
use App\Models\BaseModel;
use App\Models\PersonalTodo;
use App\Models\StickyNote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PersonalWorkspaceController
{
    public function index(Request $request, string $section, ApiPagination $pages): JsonResponse
    {
        return response()->json($pages->paginate($request, $this->query($request, $section), $this->serialize(...)));
    }

    public function show(Request $request, string $section, string $id): JsonResponse
    {
        return response()->json($this->serialize($this->query($request, $section)->findOrFail($id)));
    }

    public function store(Request $request, string $section): JsonResponse
    {
        $record = $this->query($request, $section)->create(['user_id' => $request->user()->id, ...$this->attributes($request, $section)]);

        return response()->json($this->serialize($record->refresh()), 201);
    }

    public function update(Request $request, string $section, string $id): JsonResponse
    {
        $record = $this->query($request, $section)->findOrFail($id);
        $record->update($this->attributes($request, $section));

        return response()->json($this->serialize($record));
    }

    public function destroy(Request $request, string $section, string $id): Response
    {
        $this->query($request, $section)->findOrFail($id)->delete();

        return response()->noContent();
    }

    private function query(Request $request, string $section): Builder
    {
        $userId = $request->user()->id;

        return $section === 'personal-todos'
            ? PersonalTodo::where('user_id', $userId)->orderBy('is_done')->orderByRaw('due_date is null')->orderBy('due_date')->orderByDesc('created_at')
            : StickyNote::where('user_id', $userId)->orderByDesc('created_at');
    }

    private function attributes(Request $request, string $section): array
    {
        $rules = $section === 'personal-todos' ? [
            'text' => [$request->isMethod('PATCH') ? 'sometimes' : 'required', 'required', 'string', 'max:255'],
            'is_done' => ['boolean'], 'due_date' => ['nullable', 'date_format:Y-m-d'],
        ] : [
            'title' => ['nullable', 'string', 'max:100'], 'content' => ['nullable', 'string'], 'color' => ['string', 'max:20'],
        ];
        $data = $request->validate($rules);
        foreach (['title', 'content'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] ??= '';
            }
        }

        return $data;
    }

    private function serialize(BaseModel $record): array
    {
        $fields = $record instanceof PersonalTodo ? [
            'text' => $record->text, 'is_done' => $record->is_done, 'due_date' => $record->due_date?->toDateString(),
        ] : $record->only(['title', 'content', 'color']) + ['updated_at' => $record->updated_at->toISOString()];

        return ['id' => $record->id, 'created_at' => $record->created_at->toISOString(), ...$fields];
    }
}
