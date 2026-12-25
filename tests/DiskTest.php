<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use EugeneErg\Uploads\Contracts\Bytes;
use EugeneErg\Uploads\Disk;
use EugeneErg\Uploads\Testing\BytesPromises;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Uploads')]
final class DiskTest extends TestCase
{
    use BytesPromises;

    private const string ID = 'ab000000000000000000000000000001';

    private Folder $folder;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = new Folder();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->folder->remove();
    }

    public function testTheFilesAreByFoldersAndNotForEveryone(): void
    {
        $this->bytes()->write(self::ID, 0, self::piece('one'));
        $folder = $this->folder->path . '/ab';

        self::assertStringEqualsFile($folder . '/' . self::ID, 'one');
        self::assertSame(0, (int) fileperms($folder) & 0o007);
    }

    #[DataProvider('provideAnIdIsNoPathCases')]
    public function testAnIdIsNoPath(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->bytes()->read($id);
    }

    /** @return iterable<string, array{string}> */
    public static function provideAnIdIsNoPathCases(): iterable
    {
        yield 'a way out' => ['../../etc/passwd'];

        yield 'one more line' => [self::ID . "\n"];

        yield 'something before' => ['/' . self::ID];
    }

    public function testAFileThatHasLostItsEndIsNotFilledWithNothing(): void
    {
        $this->bytes()->write(self::ID, 0, self::piece('one'));

        $this->expectExceptionMessage('is shorter than it is written of it');
        $this->bytes()->write(self::ID, 4, self::piece('two'));
    }

    public function testAFolderThatCannotBeMadeIsToldOf(): void
    {
        touch($this->folder->path);

        try {
            $this->bytes()->write(self::ID, 0, self::piece('one'));
            self::fail('It is written nowhere.');
        } catch (RuntimeException $failure) {
            self::assertStringContainsString('cannot be made', $failure->getMessage());
        } finally {
            unlink($this->folder->path);
        }
    }

    public function testAPlaceThatIsTakenIsToldOf(): void
    {
        mkdir($this->folder->path . '/ab/' . self::ID, recursive: true);

        try {
            $this->bytes()->write(self::ID, 0, self::piece('one'));
            self::fail('It is written nowhere.');
        } catch (RuntimeException $failure) {
            self::assertStringContainsString('cannot be written', $failure->getMessage());
        }

        $this->expectExceptionMessage('cannot be deleted');
        $this->bytes()->delete(self::ID);
    }

    public function testAFullDiskIsToldOf(): void
    {
        mkdir($this->folder->path . '/ab', recursive: true);
        symlink('/dev/full', $this->folder->path . '/ab/' . self::ID);

        $this->expectExceptionMessage('Not all of the piece is written');
        @$this->bytes()->write(self::ID, 0, self::piece('one'));
    }

    #[Override]
    protected function bytes(): Bytes
    {
        return new Disk($this->folder->path);
    }
}
