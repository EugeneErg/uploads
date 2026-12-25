<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

use RuntimeException;

final class Refused extends RuntimeException
{
    public function __construct(public readonly Reason $reason, string $message)
    {
        parent::__construct($message);
    }
}
