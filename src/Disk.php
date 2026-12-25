<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

use EugeneErg\Uploads\Contracts\Bytes;
use InvalidArgumentException;
use Override;
use RuntimeException;

/** The files in a folder. Let it be one that the web server does not give out: what is inside was sent by strangers. */
final readonly class Disk implements Bytes
{
    private const int BUFFER = 65_536;

    public function __construct(private string $folder) {}

    #[Override]
    public function write(string $id, int $offset, $piece): void
    {
        $path = $this->path($id);
        $folder = \dirname($path);

        @mkdir($folder, 0o770, true);

        if (!is_dir($folder)) {
            throw new RuntimeException("The folder {$folder} cannot be made.");
        }

        $file = @fopen($path, 'c');

        if ($file === false) {
            throw new RuntimeException("The file {$path} cannot be written.");
        }

        fseek($file, 0, SEEK_END);

        if (ftell($file) < $offset) {
            throw new RuntimeException("The file {$path} is shorter than it is written of it.");
        }

        // a piece whose record was not written may be longer than the one that stands instead of it
        ftruncate($file, $offset);
        fseek($file, $offset);

        while (\is_string($part = fread($piece, self::BUFFER)) && $part !== '') {
            if (@fwrite($file, $part) !== \strlen($part)) {
                throw new RuntimeException("Not all of the piece is written to {$path}.");
            }
        }

        if (!fclose($file)) {
            throw new RuntimeException("Not all of the piece is written to {$path}.");
        }
    }

    #[Override]
    public function read(string $id)
    {
        $path = $this->path($id);
        $file = @fopen($path, 'r');

        return $file === false ? throw new RuntimeException("There is no file {$path}.") : $file;
    }

    #[Override]
    public function delete(string $id): void
    {
        $path = $this->path($id);

        if (!@unlink($path) && file_exists($path)) {
            throw new RuntimeException("The file {$path} cannot be deleted.");
        }
    }

    private function path(string $id): string
    {
        if (preg_match('/^[0-9a-f]{32}$/D', $id) !== 1) {
            throw new InvalidArgumentException('It is not an id of a file.');
        }

        return $this->folder . '/' . substr($id, 0, 2) . '/' . $id; // by 256 folders: one with all of them would be slow
    }
}
