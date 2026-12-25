<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

use DateTimeImmutable;

/** What is known of a file: how much of it has come, whose it is, and until when it waits for somebody to keep it. */
final readonly class Upload
{
    /**
     * @param string                 $id        given by the server, 32 hexadecimal digits; keep it in your data
     * @param string                 $name      given by the client, one of its owner; the id when he has given none
     * @param int                    $length    bytes there must be
     * @param non-negative-int       $offset    bytes there are
     * @param string                 $metadata  the header Upload-Metadata as it came; believe nothing of it
     * @param null|DateTimeImmutable $expiresAt null when the file is kept
     */
    public function __construct(
        public string $id,
        public string $owner,
        public string $name,
        public int $length,
        public int $offset,
        public string $metadata,
        public ?DateTimeImmutable $expiresAt,
    ) {}

    public function isWhole(): bool
    {
        return $this->offset === $this->length;
    }

    public function isKept(): bool
    {
        return $this->expiresAt === null;
    }

    /** @param non-negative-int $offset */
    public function grown(int $offset, DateTimeImmutable $expiresAt): self
    {
        return new self($this->id, $this->owner, $this->name, $this->length, $offset, $this->metadata, $expiresAt);
    }

    /** The name is free for another file. */
    public function kept(): self
    {
        return new self($this->id, $this->owner, $this->id, $this->length, $this->offset, $this->metadata, null);
    }

    public function dropped(DateTimeImmutable $now): self
    {
        return new self($this->id, $this->owner, $this->id, $this->length, $this->offset, $this->metadata, $now);
    }
}
