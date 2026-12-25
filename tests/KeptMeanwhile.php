<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use Closure;
use DateTimeImmutable;
use EugeneErg\Uploads\Contracts\Records;
use EugeneErg\Uploads\Upload;
use EugeneErg\Uploads\Waiting;
use Override;

/** Another process keeps the files right after they are found. */
final readonly class KeptMeanwhile implements Records
{
    public function __construct(private Records $records) {}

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
        $ids = $this->records->expired($at, $limit);

        foreach ($ids as $id) {
            $this->records->change($id, static fn(Upload $upload): Upload => $upload->kept());
        }

        return $ids;
    }
}
