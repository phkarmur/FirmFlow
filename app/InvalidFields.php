<?php

declare(strict_types=1);

namespace FirmFlow;

final class InvalidFields extends \InvalidArgumentException
{
    public function __construct(public readonly array $errors)
    {
        parent::__construct('One or more fields are invalid.');
    }
}
