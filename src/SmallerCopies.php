<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

use EugeneErg\Uploads\Contracts\Shrinker;
use Random\RandomException;
use RuntimeException;

/**
 * Smaller copies of images, made when they are asked for. A copy is a file like others that nobody keeps: when its time
 * ends it is forgotten, and is made again if somebody asks.
 */
final readonly class SmallerCopies
{
    public function __construct(private Uploads $uploads, private Shrinker $shrinker) {}

    /**
     * Whether a copy of the file can be made. Ask before you keep it.
     *
     * @throws RuntimeException when there is no file
     */
    public function canBeOf(string $id): bool
    {
        return $this->shrinker->takes($this->uploads->open($id));
    }

    /**
     * The copy that fits into a square. It is upright, and does not tell where the photo was taken.
     *
     * @param string       $id   of the file
     * @param positive-int $side of the square, pixels: one of a few that you have chosen. Let nobody ask for any he likes,
     *                           for each is a work and a file
     *
     * @return null|string the id of the copy, to give or to open as any file; null when there can be none
     *
     * @throws RandomException
     * @throws RuntimeException when there is no file, or the copy could not be written
     */
    public function of(string $id, int $side): ?string
    {
        $owner = "copies of {$id}";
        $ready = $this->uploads->ready($owner, (string) $side);

        if ($ready !== null) {
            return $ready->id;
        }

        $content = $this->shrinker->shrink($this->uploads->open($id), $side);

        return $content === null ? null : $this->written($owner, (string) $side, $content);
    }

    /**
     * @throws RandomException
     * @throws RuntimeException
     */
    private function written(string $owner, string $name, string $content): string
    {
        $copy = $this->uploads->create($owner, \strlen($content), $name);
        $piece = fopen('php://temp', 'w+');

        if ($piece === false) {
            throw new RuntimeException('There is no memory for the copy.'); // @codeCoverageIgnore
        }

        fwrite($piece, $content);

        try {
            return $this->uploads->append($owner, $copy->id, 0, $piece)->id;
        } catch (Refused $refused) {
            // somebody has made the same one meanwhile
            return $this->uploads->ready($owner, $name)->id ?? throw $refused;
        }
    }
}
