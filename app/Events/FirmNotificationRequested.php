<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final class FirmNotificationRequested implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly string $firmId,
        public readonly string $kind,
        public readonly array $recipientIds,
        public readonly string $title,
        public readonly string $body,
        public readonly string $link = '',
        public readonly ?string $actorId = null,
    ) {}
}
