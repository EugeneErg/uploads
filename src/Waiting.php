<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

/** The files of one owner that nobody has kept yet. */
final readonly class Waiting
{
    /** @param int $size the sum of the lengths, whether all of it has come or not */
    public function __construct(public int $files, public int $size) {}
}
