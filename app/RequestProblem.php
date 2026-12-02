<?php

declare(strict_types=1);

namespace FirmFlow;

final class RequestProblem extends \RuntimeException
{
    public function __construct(public readonly int $status, public readonly array $body)
    {
        parent::__construct((string) ($body['detail'] ?? $body['error'] ?? 'Request failed.'));
    }
}
