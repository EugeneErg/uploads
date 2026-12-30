<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

use DateTimeImmutable;
use EugeneErg\Uploads\Contracts\Bytes;
use EugeneErg\Uploads\Contracts\Records;
use finfo;
use Psr\Clock\ClockInterface;
use Random\RandomException;
use RuntimeException;

/** Takes files by pieces, and remembers each until your code keeps it or its time ends. */
final readonly class Uploads
{
    private const string NAME = '/^[\x21-\x7E]{1,100}$/D';

    /** Whoever has found the file a moment before its end may still read it. */
    private const string DELAY = '-1 hour';

    private const int AT_ONCE = 100;

    /** The type is told by the first bytes. */
    private const int BEGINNING = 65_536;

    public function __construct(
        private Records $records,
        private Bytes $bytes,
        private ClockInterface $clock,
        public Limits $limits = new Limits(),
    ) {}

    /**
     * The file that the owner has brought whole and nobody has kept yet.
     *
     * @param string $name given by the client, or the id of the file when he has given none
     */
    public function ready(string $owner, string $name): ?Upload
    {
        $upload = $this->records->byName($owner, $name);

        return $upload !== null && $upload->isWhole() && $this->waits($upload) ? $upload : null;
    }

    /**
     * The file stays. Call it in the transaction that writes its id into your data: they are there both, or none of them.
     *
     * @param string|Upload $upload or its id, when it is known already whose the file is
     *
     * @throws Refused when it is not here any more, or is kept already
     */
    public function keep(string|Upload $upload): void
    {
        $this->records->change($upload instanceof Upload ? $upload->id : $upload, fn(Upload $now): Upload => $now->isWhole() && $this->waits($now) ? $now->kept() : throw self::missing()) ?? throw self::missing();
    }

    /** Nobody needs a kept file any more. Call it in the transaction that removes its id from your data; the file goes later, by {@see forget()}. */
    public function drop(string $id): void
    {
        $this->records->change($id, fn(Upload $now): Upload => $now->isKept() ? $now->dropped($this->clock->now()) : $now);
    }

    /**
     * What the file is by its content, "image/jpeg" for example. What the client says of it is not to be believed.
     *
     * @throws RuntimeException when there is no file
     */
    public function type(string $id): string
    {
        $file = $this->bytes->read($id);
        $beginning = stream_get_contents($file, self::BEGINNING);
        fclose($file);
        $type = (new finfo(FILEINFO_MIME_TYPE))->buffer((string) $beginning);

        return $type === false ? 'application/octet-stream' : $type;
    }

    /**
     * @return resource
     *
     * @throws RuntimeException when there is no file
     */
    public function open(string $id)
    {
        return $this->bytes->read($id);
    }

    /**
     * Begins a file. The same name and length once more give the file that has been begun: the answer was lost.
     *
     * @param null|string $name     one of the owner, for the client to speak of the file before it has come
     * @param string      $metadata the header, as it is
     *
     * @throws RandomException
     * @throws Refused
     * @throws RuntimeException when an old file could not be deleted, or an empty one could not be written
     */
    public function create(string $owner, int $length, ?string $name = null, string $metadata = ''): Upload
    {
        if ($length < 0 || $length > $this->limits->size) {
            throw new Refused(Reason::TooLarge, "A file may have up to {$this->limits->size} bytes.");
        }

        if ($name !== null && preg_match(self::NAME, $name) !== 1) {
            throw new Refused(Reason::BadName, 'A name is 1 to 100 visible characters of ASCII.');
        }

        $id = bin2hex(random_bytes(16));
        $upload = new Upload($id, $owner, $name ?? $id, $length, 0, $metadata, $this->expiry());
        $begun = $name === null ? null : $this->records->byName($owner, $name);

        if ($begun !== null && !$this->waits($begun)) {
            $this->remove($begun->id, $this->clock->now()); // its time has ended, and the client brings it once more
            $begun = null;
        }

        if ($begun === null) {
            $waiting = $this->records->waiting($owner);

            if ($waiting->files >= $this->limits->waitingFiles || $waiting->size + $length > $this->limits->waitingSize) {
                throw new Refused(Reason::TooMany, 'Too many files wait already. Use them, or remove some.');
            }

            $this->records->add($upload); // or somebody has added the same one just now
            $begun = $this->records->byName($owner, $upload->name);
        }

        if ($begun === null || $begun->length !== $length || !$this->waits($begun)) {
            throw new Refused(Reason::NameTaken, 'There is another file with this name.');
        }

        if ($length === 0) {
            $this->bytes->write($begun->id, 0, self::nothing()); // no piece will come, and the file is to be there
        }

        return $begun;
    }

    /**
     * A file on its way.
     *
     * @throws Refused when there is none, or it is not of this owner
     */
    public function find(string $owner, string $id): Upload
    {
        return $this->own($this->records->byId($id), $owner);
    }

    /**
     * Adds a piece.
     *
     * @param resource $piece is read from its beginning; let it be here already, for nobody else may add to the file meanwhile
     *
     * @throws Refused
     * @throws RuntimeException when it could not be written
     */
    public function append(string $owner, string $id, int $offset, $piece): Upload
    {
        fseek($piece, 0, SEEK_END);

        /** @infection-ignore-all it is false only when there is no stream */
        $size = max(0, (int) ftell($piece));

        return $this->records->change($id, function (Upload $now) use ($owner, $offset, $piece, $size): Upload {
            $this->own($now, $owner);

            if ($now->offset !== $offset) {
                throw new Refused(Reason::WrongOffset, "The next piece begins at {$now->offset}.");
            }

            if ($now->offset + $size > $now->length) {
                throw new Refused(Reason::TooLarge, "The file has {$now->length} bytes, and the piece goes further.");
            }

            if ($size > 0) {
                rewind($piece);
                $this->bytes->write($now->id, $now->offset, $piece);
            }

            return $now->grown($now->offset + $size, $this->expiry());
        }) ?? throw self::missing();
    }

    /**
     * The owner does not want to bring it any more.
     *
     * @throws Refused
     * @throws RuntimeException when it could not be deleted
     */
    public function cancel(string $owner, string $id): void
    {
        $this->own($this->records->byId($id), $owner);
        $this->records->change($id, function (Upload $now) use ($owner): null {
            $this->bytes->delete($this->own($now, $owner)->id);

            return null;
        });
    }

    /**
     * Removes the files that nobody has kept in time, and those that were dropped. For every day.
     *
     * @return int how many
     *
     * @throws RuntimeException when one could not be deleted
     */
    public function forget(): int
    {
        $before = $this->clock->now()->modify(self::DELAY);
        $forgotten = 0;

        do {
            $ids = $this->records->expired($before, self::AT_ONCE);

            foreach ($ids as $id) {
                $forgotten += $this->remove($id, $before) ? 1 : 0;
            }
        } while (\count($ids) === self::AT_ONCE);

        return $forgotten;
    }

    /**
     * Removes a file whose time ended at the moment or before it. Somebody may have kept it since, and then it stays.
     *
     * @throws RuntimeException
     */
    private function remove(string $id, DateTimeImmutable $before): bool
    {
        return $this->records->change($id, function (Upload $now) use ($before): ?Upload {
            if ($now->expiresAt === null || $now->expiresAt > $before) {
                return $now;
            }

            $this->bytes->delete($now->id);

            return null;
        }) === null;
    }

    /**
     * @return resource
     *
     * @throws RuntimeException
     */
    private static function nothing()
    {
        $nothing = fopen('php://memory', 'r');

        // @infection-ignore-all memory is always there
        return $nothing === false ? throw new RuntimeException('There is no memory.') : $nothing;
    }

    private static function missing(): Refused
    {
        return new Refused(Reason::Missing, 'There is no such file.');
    }

    /** @throws Refused */
    private function own(?Upload $upload, string $owner): Upload
    {
        return $upload !== null && $upload->owner === $owner && $this->waits($upload) ? $upload : throw self::missing();
    }

    private function waits(Upload $upload): bool
    {
        return $upload->expiresAt !== null && $upload->expiresAt > $this->clock->now();
    }

    private function expiry(): DateTimeImmutable
    {
        $now = $this->clock->now();

        return $now->setTimestamp($now->getTimestamp() + $this->limits->days * 86_400);
    }
}
