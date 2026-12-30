<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use EugeneErg\Uploads\Part;
use LogicException;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Uploads')]
final class PartTest extends TestCase
{
    public function testItIsReadToItsEndAndNoFurther(): void
    {
        $part = new Part(Stream::create('0123456789'), 2, 5);
        self::assertSame([5, 0, false], [$part->getSize(), $part->tell(), $part->eof()]);
        self::assertSame(['23', 2, false], [$part->read(2), $part->tell(), $part->eof()]);
        self::assertSame('', $part->read(0));
        self::assertSame(['456', 5, true], [$part->read(100), $part->tell(), $part->eof()]);
        self::assertSame(['', ''], [$part->read(1), $part->getContents()]);
    }

    public function testTheRestIsGiven(): void
    {
        $part = new Part(Stream::create('0123456789'), 2, 5);
        $part->read(1);

        self::assertSame('3456', $part->getContents());
    }

    public function testItTellsWhatItCan(): void
    {
        $part = new Part(Stream::create('0123456789'), 2, 5);

        self::assertSame([true, false, false], [$part->isReadable(), $part->isWritable(), $part->isSeekable()]);
        self::assertSame([[], null], [$part->getMetadata(), $part->getMetadata('uri')]);
    }

    public function testItIsReadOnce(): void
    {
        $this->expectException(LogicException::class);
        (new Part(Stream::create('0123456789'), 2, 5))->rewind();
    }

    public function testItIsNotSought(): void
    {
        $this->expectException(LogicException::class);
        (new Part(Stream::create('0123456789'), 2, 5))->seek(1);
    }

    public function testAFileMayComeByLessThanIsAskedFor(): void
    {
        $file = self::createStub(StreamInterface::class);
        $file->method('read')->willReturn('ab', 'c', 'de');

        self::assertSame('abcde', (string) new Part($file, 0, 5));
    }

    public function testItIsNotWritten(): void
    {
        $this->expectException(LogicException::class);
        (new Part(Stream::create('0123456789'), 2, 5))->write('a');
    }

    public function testTheFileIsClosedWithIt(): void
    {
        $file = Stream::create('0123456789');
        self::assertNull((new Part($file, 2, 5))->detach());

        self::assertFalse($file->isReadable());
    }

    public function testAFileThatHasBecomeShorterDoesNotHoldTheReaderForEver(): void
    {
        $part = new Part(Stream::create('0123'), 2, 5);

        $this->expectException(RuntimeException::class);
        $part->getContents();
    }
}
