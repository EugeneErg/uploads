<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Contracts;

use Psr\Http\Message\ServerRequestInterface;

/** Who brings a file. */
interface Owners
{
    /** @return null|string null is a guest, and he brings nothing */
    public function of(ServerRequestInterface $request): ?string;
}
