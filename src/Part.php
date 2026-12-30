<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

use LogicException;
use Override;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Some bytes of a file as the body of an answer. They are read once and in their order, so a file of any size takes no
 * memory. It tells that it cannot be rewound: an emitter that looks for the bytes of Content-Range by itself takes them as
 * they are then.
 *
 * @internal
 */
final class Part implements StreamInterface
{
    private const string ONCE = 'A part of a file is read once.';

    private int $told = 0;

    /**
     * @param StreamInterface $file   from its beginning
     * @param int             $first  the number of the first byte
     * @param int             $length how many bytes there are, all of them in the file
     *
     * @throws RuntimeException
     */
    public function __construct(private readonly StreamInterface $file, int $first, private readonly int $length)
    {
        $file->seek($first);
    }

    /** @throws RuntimeException */
    #[Override]
    public function __toString(): string
    {
        return $this->getContents();
    }

    #[Override]
    public function close(): void
    {
        $this->file->close();
    }

    /** What is under it knows nothing of the bounds, so it is not given. */
    #[Override]
    public function detach()
    {
        $this->close();

        return null;
    }

    #[Override]
    public function getSize(): int
    {
        return $this->length;
    }

    #[Override]
    public function tell(): int
    {
        return $this->told;
    }

    #[Override]
    public function eof(): bool
    {
        return $this->told >= $this->length;
    }

    #[Override]
    public function isSeekable(): bool
    {
        return false;
    }

    /** @throws LogicException */
    #[Override]
    public function seek(int $offset, int $whence = SEEK_SET): never
    {
        throw new LogicException(self::ONCE);
    }

    /** @throws LogicException */
    #[Override]
    public function rewind(): never
    {
        throw new LogicException(self::ONCE);
    }

    #[Override]
    public function isWritable(): bool
    {
        return false;
    }

    /** @throws LogicException */
    #[Override]
    public function write(string $string): never
    {
        throw new LogicException('A file never changes.');
    }

    #[Override]
    public function isReadable(): bool
    {
        return true;
    }

    /** @throws RuntimeException */
    #[Override]
    public function read(int $length): string
    {
        if ($length < 1 || $this->eof()) {
            return '';
        }

        $read = $this->file->read(min($length, $this->length - $this->told));

        if ($read === '') {
            throw new RuntimeException('The file is shorter than it was.'); // or whoever reads to the end would never stop
        }

        $this->told += \strlen($read);

        return $read;
    }

    /** @throws RuntimeException */
    #[Override]
    public function getContents(): string
    {
        $contents = '';

        while (!$this->eof()) {
            $contents .= $this->read($this->length);
        }

        return $contents;
    }

    #[Override]
    public function getMetadata(?string $key = null): mixed
    {
        return $key === null ? [] : null;
    }
}
