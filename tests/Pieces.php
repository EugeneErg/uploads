<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use RuntimeException;

final readonly class Pieces
{
    /** @return resource a stream that stands at its end, as one just written */
    public static function of(string $content)
    {
        $piece = fopen('php://temp', 'w+');

        if ($piece === false) {
            throw new RuntimeException('no memory');
        }

        fwrite($piece, $content);

        return $piece;
    }
}
