<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use EugeneErg\Uploads\Contracts\Owners;
use Override;
use Psr\Http\Message\ServerRequestInterface;

final readonly class ByHeader implements Owners
{
    #[Override]
    public function of(ServerRequestInterface $request): ?string
    {
        $owner = $request->getHeaderLine('Owner');

        return $owner === '' ? null : $owner;
    }
}
