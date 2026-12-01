<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ApiPagination;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificationsController
{
    public function index(Request $request, ApiPagination $pages): JsonResponse
    {
        return response()->json($pages->paginate($request, $this->query($request)->with(['task.firm', 'task.members']), fn ($row) => new NotificationResource($row)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(new NotificationResource($this->query($request)->with(['task.firm', 'task.members'])->findOrFail($id)));
    }

    public function unread(Request $request): JsonResponse
    {
        return response()->json(['unread_count' => $this->query($request)->where('is_read', false)->count()]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $this->query($request)->findOrFail($id)->update(['is_read' => true, 'read_at' => now()]);

        return response()->json(['message' => 'Marked as read']);
    }

    public function readAll(Request $request): JsonResponse
    {
        Notification::where('user_id', $request->user()->id)->where('is_read', false)->update(['is_read' => true, 'read_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read']);
    }

    private function query(Request $request): Builder
    {
        return Notification::where('user_id', $request->user()->id)->orderByDesc('created_at')->orderByDesc('id');
    }
}
