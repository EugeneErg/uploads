<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/** A folder of one test. */
final readonly class Folder
{
    public string $path;

    public function __construct()
    {
        $this->path = sys_get_temp_dir() . '/uploads-' . bin2hex(random_bytes(8));
    }

    /** @return list<string> the names of the files in it */
    public function files(): array
    {
        $files = [];

        foreach ($this->all() as $file) {
            if (!$file->isDir()) {
                $files[] = $file->getFilename();
            }
        }

        sort($files);

        return $files;
    }

    public function remove(): void
    {
        foreach ($this->all() as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        if (is_dir($this->path)) {
            rmdir($this->path);
        }
    }

    /** @return iterable<SplFileInfo> */
    private function all(): iterable
    {
        if (!is_dir($this->path)) {
            return;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            if ($file instanceof SplFileInfo) {
                yield $file;
            }
        }
    }
}
