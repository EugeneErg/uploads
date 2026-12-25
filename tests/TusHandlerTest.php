<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use EugeneErg\Uploads\Disk;
use EugeneErg\Uploads\Limits;
use EugeneErg\Uploads\Testing\MemoryRecords;
use EugeneErg\Uploads\TusHandler;
use EugeneErg\Uploads\Uploads;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Uploads')]
final class TusHandlerTest extends TestCase
{
    private const array PIECE = ['Content-Type' => 'application/offset+octet-stream'];

    private Folder $folder;
    private Uploads $uploads;
    private TusHandler $handler;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = new Folder();
        $this->uploads = new Uploads(new MemoryRecords(), new Disk($this->folder->path), new Clock(), new Limits(200_000, 200_005, 3, 1));
        $this->handler = new TusHandler($this->uploads, new ByHeader(), new Psr17Factory());
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->folder->remove();
    }

    public function testWhatItCanDo(): void
    {
        $answer = $this->handler->handle(new ServerRequest('OPTIONS', '/files'));

        self::assertSame(204, $answer->getStatusCode());
        self::assertSame(['1.0.0', '1.0.0', 'creation,creation-with-upload,expiration,termination', '200000'], self::headers($answer, 'Tus-Resumable', 'Tus-Version', 'Tus-Extension', 'Tus-Max-Size'));
    }

    public function testAFileIsBrought(): void
    {
        $metadata = 'name ' . base64_encode('cat') . ',isPublic';
        $begun = $this->ask('POST', '/api/files/', ['Upload-Length' => '6', 'Upload-Metadata' => $metadata]);
        $address = $begun->getHeaderLine('Location');
        self::assertSame(201, $begun->getStatusCode());
        self::assertMatchesRegularExpression('~^/api/files/[0-9a-f]{32}$~D', $address);
        self::assertSame(['1.0.0', '0', 'Fri, 02 Jan 2026 12:00:00 GMT'], self::headers($begun, 'Tus-Resumable', 'Upload-Offset', 'Upload-Expires'));

        $first = $this->ask('PATCH', $address, [...self::PIECE, 'Upload-Offset' => '0'], 'one');
        self::assertSame([204, ['3', 'Fri, 02 Jan 2026 12:00:00 GMT']], [$first->getStatusCode(), self::headers($first, 'Upload-Offset', 'Upload-Expires')]);

        $head = $this->ask('HEAD', $address);
        self::assertSame([200, ['3', '6', 'no-store', $metadata]], [$head->getStatusCode(), self::headers($head, 'Upload-Offset', 'Upload-Length', 'Cache-Control', 'Upload-Metadata')]);

        $last = $this->ask('post', $address, [...self::PIECE, 'Upload-Offset' => '3', 'X-HTTP-Method-Override' => 'patch'], 'two');
        self::assertSame([204, '6'], [$last->getStatusCode(), $last->getHeaderLine('Upload-Offset')]);

        $file = $this->uploads->ready('anna', 'cat');
        self::assertNotNull($file);
        self::assertSame('onetwo', stream_get_contents($this->uploads->open($file->id)));

        self::assertSame(204, $this->ask('DELETE', $address)->getStatusCode());
        self::assertSame(404, $this->ask('HEAD', $address)->getStatusCode());
        self::assertSame([], $this->folder->files());
    }

    public function testASmallFileComesByOneRequest(): void
    {
        $headers = ['Upload-Length' => '3', 'Upload-Metadata' => 'name ' . base64_encode('cat')];
        $brought = $this->ask('POST', '/files', [...self::PIECE, ...$headers], 'one');
        self::assertSame([201, '3'], [$brought->getStatusCode(), $brought->getHeaderLine('Upload-Offset')]);
        self::assertTrue($this->uploads->ready('anna', 'cat')?->isWhole());

        $again = $this->ask('POST', '/files', [...self::PIECE, ...$headers], 'one');
        self::assertSame([201, '3'], [$again->getStatusCode(), $again->getHeaderLine('Upload-Offset')], 'the answer was lost');
        self::assertSame($brought->getHeaderLine('Location'), $again->getHeaderLine('Location'));

        $ignored = $this->ask('POST', '/files', ['Upload-Length' => '3'], 'one');
        self::assertSame('0', $ignored->getHeaderLine('Upload-Offset'), 'it is not said that it is a piece');
        self::assertFalse($this->ask('HEAD', $ignored->getHeaderLine('Location'))->hasHeader('Upload-Metadata'));
    }

    public function testALongPieceIsWrittenWhole(): void
    {
        $content = random_bytes(200_000);
        $brought = $this->ask('POST', '/files', [...self::PIECE, 'Upload-Length' => '200000'], $content);

        self::assertSame($content, stream_get_contents($this->uploads->open(basename($brought->getHeaderLine('Location')))));
    }

    public function testWhatHasComeBeforeABreakIsNotLost(): void
    {
        $address = $this->ask('POST', '/files', ['Upload-Length' => '6'])->getHeaderLine('Location');
        $answer = $this->ask('PATCH', $address, [...self::PIECE, 'Upload-Offset' => '0', 'Content-Length' => '6'], new BrokenBody('one'));

        self::assertSame([204, '3'], [$answer->getStatusCode(), $answer->getHeaderLine('Upload-Offset')]);
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('provideItRefusesCases')]
    public function testItRefuses(int $status, string $detail, string $method, string $path, array $headers = [], string $body = ''): void
    {
        $address = $this->ask('POST', '/files', [...self::PIECE, 'Upload-Length' => '6', 'Upload-Metadata' => 'name ' . base64_encode('cat')], 'one')->getHeaderLine('Location');
        $answer = $this->ask($method, str_replace('ID', basename($address), $path), $headers, $body);

        self::assertSame($status, $answer->getStatusCode());
        self::assertSame(['1.0.0', 'application/problem+json'], self::headers($answer, 'Tus-Resumable', 'Content-Type'));
        $told = json_decode((string) $answer->getBody(), true);
        self::assertIsArray($told);
        self::assertSame($status, $told['status'] ?? null);
        self::assertSame($detail, $told['detail'] ?? null);
        self::assertSame('3', $this->ask('HEAD', $address)->getHeaderLine('Upload-Offset'), 'nothing has changed');
    }

    /** @return iterable<string, array{0: int, 1: string, 2: string, 3: string, 4?: array<string, string>, 5?: string}> */
    public static function provideItRefusesCases(): iterable
    {
        yield 'another version' => [412, 'Tus-Resumable must be 1.0.0', 'HEAD', '/files/ID', ['Tus-Resumable' => '0.2.2']];

        yield 'a guest' => [401, 'Sign in to bring a file.', 'HEAD', '/files/ID', ['Owner' => '']];

        yield 'another owner' => [404, 'There is no such file.', 'HEAD', '/files/ID', ['Owner' => 'boris']];

        yield 'another file' => [404, 'There is no such file.', 'HEAD', '/files/' . md5('no')];

        yield 'nothing to delete' => [404, 'There is no such file.', 'DELETE', '/files/' . md5('no')];

        yield 'a longer id' => [405, 'Here are POST, OPTIONS.', 'HEAD', '/files/ID0'];

        yield 'something after the id' => [405, 'Here are POST, OPTIONS.', 'HEAD', '/files/ID/more'];

        yield 'no length' => [400, 'Upload-Length must tell how many bytes the file has.', 'POST', '/files'];

        yield 'a length that comes later' => [400, 'Upload-Length must tell how many bytes the file has.', 'POST', '/files', ['Upload-Defer-Length' => '1']];

        yield 'a negative length' => [400, 'Upload-Length must tell how many bytes the file has.', 'POST', '/files', ['Upload-Length' => '-1']];

        yield 'too long a number' => [400, 'Upload-Length must tell how many bytes the file has.', 'POST', '/files', ['Upload-Length' => '1000000000000000000']];

        yield 'too large' => [413, 'A file may have up to 200000 bytes.', 'POST', '/files', ['Upload-Length' => '200001']];

        yield 'too many' => [429, 'Too many files wait already. Use them, or remove some.', 'POST', '/files', ['Upload-Length' => '200000', 'Upload-Metadata' => ''], ''];

        yield 'a bad name' => [400, 'A name is 1 to 100 visible characters of ASCII.', 'POST', '/files', ['Upload-Length' => '1', 'Upload-Metadata' => 'name']];

        yield 'the name of another file' => [409, 'There is another file with this name.', 'POST', '/files', ['Upload-Length' => '7', 'Upload-Metadata' => 'name Y2F0']];

        yield 'not base64' => [400, 'Upload-Metadata must be pairs of a key and a value in base64, and no key twice.', 'POST', '/files', ['Upload-Length' => '1', 'Upload-Metadata' => 'name !']];

        yield 'a key twice' => [400, 'Upload-Metadata must be pairs of a key and a value in base64, and no key twice.', 'POST', '/files', ['Upload-Length' => '1', 'Upload-Metadata' => 'a YQ==,a YQ==']];

        yield 'no key' => [400, 'Upload-Metadata must be pairs of a key and a value in base64, and no key twice.', 'POST', '/files', ['Upload-Length' => '1', 'Upload-Metadata' => 'a YQ==,']];

        yield 'long metadata' => [400, 'Upload-Metadata is too long.', 'POST', '/files', ['Upload-Length' => '1', 'Upload-Metadata' => str_repeat('a', 4097)]];

        yield 'not a piece' => [415, 'Content-Type of a piece must be application/offset+octet-stream', 'PATCH', '/files/ID', ['Content-Type' => 'image/png', 'Upload-Offset' => '3'], 'two'];

        yield 'no offset' => [400, 'Upload-Offset must tell where the piece begins.', 'PATCH', '/files/ID', self::PIECE, 'two'];

        yield 'another offset' => [409, 'The next piece begins at 3.', 'PATCH', '/files/ID', [...self::PIECE, 'Upload-Offset' => '0'], 'one'];

        yield 'more than there must be' => [413, 'The file has 6 bytes, and the piece goes further.', 'PATCH', '/files/ID', [...self::PIECE, 'Upload-Offset' => '3'], 'four'];

        yield 'nothing of what was sent' => [413, 'Nothing of the piece has come: it may be larger than post_max_size of PHP.', 'PATCH', '/files/ID', [...self::PIECE, 'Upload-Offset' => '3', 'Content-Length' => '1']];
    }

    public function testAnotherMethodIsNotHere(): void
    {
        $all = $this->ask('GET', '/files');
        $one = $this->ask('GET', '/files/' . md5('no'));
        $old = $this->ask('HEAD', '/files', ['Tus-Resumable' => '2']);

        self::assertSame([405, 'POST, OPTIONS'], [$all->getStatusCode(), $all->getHeaderLine('Allow')]);
        self::assertStringContainsString('Here are POST, OPTIONS.', (string) $all->getBody());
        self::assertSame([405, 'HEAD, PATCH, DELETE, OPTIONS'], [$one->getStatusCode(), $one->getHeaderLine('Allow')]);
        self::assertSame('1.0.0', $old->getHeaderLine('Tus-Version'));
    }

    public function testAnEmptyPieceIsNoError(): void
    {
        $address = $this->ask('POST', '/files', ['Upload-Length' => '1', 'Upload-Metadata' => str_repeat('a', 4096)])->getHeaderLine('Location');

        self::assertSame(204, $this->ask('PATCH', $address, [...self::PIECE, 'Upload-Offset' => '0'])->getStatusCode());
        self::assertSame(204, $this->ask('PATCH', $address, [...self::PIECE, 'Upload-Offset' => '0', 'Content-Length' => '0'])->getStatusCode());
    }

    public function testWhatIsOverTheFileIsSeenEvenAfterAWholePart(): void
    {
        $address = $this->ask('POST', '/files', ['Upload-Length' => '65536'])->getHeaderLine('Location');

        self::assertSame(413, $this->ask('PATCH', $address, [...self::PIECE, 'Upload-Offset' => '0'], str_repeat('a', 65_537))->getStatusCode());
    }

    /** @return list<string> */
    private static function headers(ResponseInterface $response, string ...$names): array
    {
        return array_map($response->getHeaderLine(...), array_values($names));
    }

    /** @param array<string, string> $headers */
    private function ask(string $method, string $path, array $headers = [], StreamInterface|string $body = ''): ResponseInterface
    {
        return $this->handler->handle(new ServerRequest($method, $path, [...['Tus-Resumable' => '1.0.0', 'Owner' => 'anna'], ...$headers], $body));
    }
}
