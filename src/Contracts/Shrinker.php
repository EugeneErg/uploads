<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Contracts;

/** Makes images smaller. A stranger has sent them, so it must not take one that would eat all the memory. */
interface Shrinker
{
    /**
     * Whether it takes such a file. It must be told without unpacking the image.
     *
     * @param resource $file from its beginning
     */
    public function takes($file): bool;

    /**
     * Makes a copy that fits into a square, upright, and with nothing of what the camera has written into the file: the
     * place where the photo was taken is there too. An image that is smaller already stays of its size.
     *
     * @param resource     $file from its beginning
     * @param positive-int $side of the square, pixels
     *
     * @return null|string the content of the copy; null when it does not take such a file, or the file is broken
     */
    public function shrink($file, int $side): ?string;
}
