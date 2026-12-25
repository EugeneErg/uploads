<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Testing;

use EugeneErg\Uploads\Contracts\Bytes;
use RuntimeException;

/** The promises of Bytes, for a PHPUnit test of any implementation. */
trait BytesPromises
{
    public function testTheFileIsMadeOfItsPieces(): void
    {
        [$id, $another] = [bin2hex(random_bytes(16)), bin2hex(random_bytes(16))];
        $this->bytes()->write($id, 0, self::piece("one\0", 'not this '));
        $this->bytes()->write($another, 0, self::piece('another'));
        $this->bytes()->write($id, 4, self::piece('two'));

        self::assertSame("one\0two", $this->content($id));
        self::assertSame("one\0two", $this->content($id), 'it is read from the beginning each time');
        self::assertSame('another', $this->content($another));
    }

    public function testAPieceStandsInsteadOfOneThatIsNotWrittenOf(): void
    {
        $id = bin2hex(random_bytes(16));
        $this->bytes()->write($id, 0, self::piece('one'));
        $this->bytes()->write($id, 3, self::piece('a long one'));
        $this->bytes()->write($id, 3, self::piece('two'));

        self::assertSame('onetwo', $this->content($id));
    }

    public function testADeletedFileIsNotThere(): void
    {
        $id = bin2hex(random_bytes(16));
        $this->bytes()->write($id, 0, self::piece('one'));
        $this->bytes()->delete($id);
        $this->bytes()->delete($id);

        $this->expectException(RuntimeException::class);
        $this->bytes()->read($id);
    }

    abstract protected function bytes(): Bytes;

    /** @return resource */
    private static function piece(string $content, string $before = '')
    {
        $piece = fopen('php://temp', 'w+');
        self::assertNotFalse($piece);
        fwrite($piece, $before . $content);
        fseek($piece, \strlen($before));

        return $piece;
    }

    private function content(string $id): string
    {
        return (string) stream_get_contents($this->bytes()->read($id));
    }
}
