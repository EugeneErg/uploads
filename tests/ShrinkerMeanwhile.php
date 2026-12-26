<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use Closure;
use EugeneErg\Uploads\Contracts\Shrinker;
use Override;

/** Something happens while the copy is being made. */
final readonly class ShrinkerMeanwhile implements Shrinker
{
    /** @param Closure(): mixed $meanwhile */
    public function __construct(private Closure $meanwhile) {}

    #[Override]
    public function takes($file): bool
    {
        return true;
    }

    #[Override]
    public function shrink($file, int $side): string
    {
        ($this->meanwhile)();

        return 'copy';
    }
}
