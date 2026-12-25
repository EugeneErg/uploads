<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Testing;

use Closure;
use DateTimeImmutable;
use EugeneErg\Uploads\Contracts\Records;
use EugeneErg\Uploads\Upload;
use EugeneErg\Uploads\Waiting;
use Override;

/** For the tests: it knows no transactions, and lives as long as the process. */
final class MemoryRecords implements Records
{
    /** @var array<string, Upload> by the ids */
    private array $uploads = [];

    #[Override]
    public function add(Upload $upload): bool
    {
        if ($this->byName($upload->owner, $upload->name) !== null) {
            return false;
        }

        $this->uploads[$upload->id] = $upload;

        return true;
    }

    #[Override]
    public function byId(string $id): ?Upload
    {
        return $this->uploads[$id] ?? null;
    }

    #[Override]
    public function byName(string $owner, string $name): ?Upload
    {
        foreach ($this->uploads as $upload) {
            if ($upload->owner === $owner && $upload->name === $name) {
                return $upload;
            }
        }

        return null;
    }

    #[Override]
    public function change(string $id, Closure $change): ?Upload
    {
        $upload = $this->byId($id);
        $changed = $upload === null ? null : $change($upload);
        unset($this->uploads[$id]);

        if ($changed !== null) {
            $this->uploads[$id] = $changed;
        }

        return $changed;
    }

    #[Override]
    public function waiting(string $owner): Waiting
    {
        $waiting = array_filter($this->uploads, static fn(Upload $upload): bool => $upload->owner === $owner && !$upload->isKept());

        return new Waiting(\count($waiting), array_sum(array_map(static fn(Upload $upload): int => $upload->length, $waiting)));
    }

    #[Override]
    public function expired(DateTimeImmutable $at, int $limit): array
    {
        $expired = array_filter($this->uploads, static fn(Upload $upload): bool => $upload->expiresAt !== null && $upload->expiresAt <= $at);
        usort($expired, static fn(Upload $one, Upload $another): int => $one->expiresAt <=> $another->expiresAt);

        return \array_slice(array_column($expired, 'id'), 0, $limit);
    }
}
