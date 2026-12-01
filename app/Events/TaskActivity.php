<?php

namespace App\Events;

use App\Models\Task;

final class TaskActivity
{
    public function __construct(
        public readonly string $kind,
        public readonly Task $task,
        public readonly array $recipientIds,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $actorId,
    ) {}
}
