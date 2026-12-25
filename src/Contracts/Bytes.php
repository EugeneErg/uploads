<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Contracts;

use RuntimeException;

/** Where the files themselves are. What is written of them is known by {@see Records}, and that is the truth. */
interface Bytes
{
    /**
     * Writes a piece. The pieces of a file come one after another. When the record of a piece was not written, another one
     * comes at the same place, maybe shorter, and stands instead of it.
     *
     * @param non-negative-int $offset
     * @param resource         $piece  is read from where it stands to its end
     *
     * @throws RuntimeException when not all of it is written
     */
    public function write(string $id, int $offset, $piece): void;

    /**
     * @return resource the whole file, from its beginning
     *
     * @throws RuntimeException when there is none
     */
    public function read(string $id);

    /**
     * There may be none already, and that is no error.
     *
     * @throws RuntimeException when it is still there
     */
    public function delete(string $id): void;
}
