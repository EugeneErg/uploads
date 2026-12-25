<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

final class Clock implements ClockInterface
{
    public int $seconds = 1_767_268_800;

    #[Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . $this->seconds);
    }
}
