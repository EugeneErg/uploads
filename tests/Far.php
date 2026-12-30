<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use EugeneErg\Uploads\Contracts\Bytes;
use Override;
use RuntimeException;

/** A storage whose files come as from the net: nobody knows the size, and there is no way back. */
final readonly class Far implements Bytes
{
    public function __construct(private string $content) {}

    #[Override]
    public function write(string $id, int $offset, $piece): void {}

    #[Override]
    public function read(string $id)
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);

        if ($pair === false || !isset($pair[0], $pair[1])) {
            throw new RuntimeException('There are no sockets.');
        }

        fwrite($pair[1], $this->content);
        fclose($pair[1]);

        return $pair[0];
    }

    #[Override]
    public function delete(string $id): void {}
}
