<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use LogicException;
use Override;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/** The connection breaks after what is given. */
final class BrokenBody implements StreamInterface
{
    public function __construct(private string $content) {}

    #[Override]
    public function __toString(): string
    {
        throw new LogicException('It is read by parts.');
    }

    #[Override]
    public function read(int $length): string
    {
        $part = $this->content === '' ? throw new RuntimeException('The connection is broken.') : $this->content;
        $this->content = '';

        return $part;
    }

    #[Override]
    public function eof(): bool
    {
        return false;
    }

    #[Override]
    public function close(): void {}

    #[Override]
    public function detach()
    {
        return null;
    }

    #[Override]
    public function getSize(): ?int
    {
        return null;
    }

    #[Override]
    public function tell(): int
    {
        return 0;
    }

    #[Override]
    public function isSeekable(): bool
    {
        return false;
    }

    #[Override]
    public function seek(int $offset, int $whence = SEEK_SET): void {}

    #[Override]
    public function rewind(): void {}

    #[Override]
    public function isWritable(): bool
    {
        return false;
    }

    #[Override]
    public function write(string $string): int
    {
        return 0;
    }

    #[Override]
    public function isReadable(): bool
    {
        return true;
    }

    #[Override]
    public function getContents(): string
    {
        return '';
    }

    #[Override]
    public function getMetadata(?string $key = null)
    {
        return null;
    }
}
