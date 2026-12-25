<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use Closure;
use DateTimeImmutable;
use EugeneErg\Uploads\Contracts\Records;
use EugeneErg\Uploads\Upload;
use EugeneErg\Uploads\Waiting;
use Override;

/** Another process has added a file, and the first look has not seen it. */
final class SeenLate implements Records
{
    private bool $isSeen = false;

    public function __construct(private readonly Records $records) {}

    #[Override]
    public function add(Upload $upload): bool
    {
        return $this->records->add($upload);
    }

    #[Override]
    public function byId(string $id): ?Upload
    {
        return $this->records->byId($id);
    }

    #[Override]
    public function byName(string $owner, string $name): ?Upload
    {
        if (!$this->isSeen) {
            $this->isSeen = true;

            return null;
        }

        return $this->records->byName($owner, $name);
    }

    #[Override]
    public function change(string $id, Closure $change): ?Upload
    {
        return $this->records->change($id, $change);
    }

    #[Override]
    public function waiting(string $owner): Waiting
    {
        return $this->records->waiting($owner);
    }

    #[Override]
    public function expired(DateTimeImmutable $at, int $limit): array
    {
        return $this->records->expired($at, $limit);
    }
}
