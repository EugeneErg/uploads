<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Contracts;

use Closure;
use DateTimeImmutable;
use EugeneErg\Uploads\Upload;
use EugeneErg\Uploads\Waiting;

/**
 * Where it is written what files there are. The one in the database of the project gives the main thing: a file is kept
 * only if the transaction with the data about it is.
 */
interface Records
{
    /** @return bool false when the owner has a file with this name */
    public function add(Upload $upload): bool;

    public function byId(string $id): ?Upload;

    public function byName(string $owner, string $name): ?Upload;

    /**
     * Gives the record to the closure and writes what it returns; null removes the record. From the reading to the
     * writing, and to the end of the transaction if there is one, nobody else may change this record: he waits.
     * When the closure throws, nothing is changed.
     *
     * @param Closure(Upload): ?Upload $change may be called again from the beginning
     *
     * @return null|Upload what is written; null when there is none, or none any more
     */
    public function change(string $id, Closure $change): ?Upload;

    /** The files of the owner that are not kept. */
    public function waiting(string $owner): Waiting;

    /**
     * Those that are not kept, and whose time ended at the moment or before it, the oldest first.
     *
     * @param positive-int $limit
     *
     * @return list<string> their ids
     */
    public function expired(DateTimeImmutable $at, int $limit): array;
}
