<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

use InvalidArgumentException;

/** What one owner may bring. */
final readonly class Limits
{
    /**
     * @param int $size         of one file, bytes
     * @param int $waitingSize  of all the files of an owner that nobody has kept yet, bytes
     * @param int $waitingFiles how many of them there may be
     * @param int $days         how long a file waits after its last piece
     */
    public function __construct(
        public int $size = 20 * 1024 * 1024,
        public int $waitingSize = 200 * 1024 * 1024,
        public int $waitingFiles = 100,
        public int $days = 7,
    ) {
        if (min($size, $waitingSize, $waitingFiles, $days) < 1) {
            throw new InvalidArgumentException('A limit must be positive.');
        }
    }
}
