<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use EugeneErg\Uploads\Disk;
use EugeneErg\Uploads\FileResponses;
use EugeneErg\Uploads\Testing\MemoryRecords;
use EugeneErg\Uploads\Uploads;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Uploads')]
final class FileResponsesTest extends TestCase
{
    private const string GIF = "GIF89a\x01\x00\x01\x00\x00\x00\x00;";
    private const string PAGE = '<!DOCTYPE html><html><script>steal()</script></html>';

    private Folder $folder;
    private Uploads $uploads;
    private FileResponses $files;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = new Folder();
        $this->uploads = new Uploads(new MemoryRecords(), new Disk($this->folder->path), new Clock());
        $this->files = new FileResponses($this->uploads, new Psr17Factory(), new Psr17Factory());
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->folder->remove();
    }

    public function testAnImageIsShown(): void
    {
        $id = $this->brought(self::GIF);
        $answer = $this->files->give(new ServerRequest('GET', '/'), $id);

        self::assertSame([200, self::GIF], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertSame([
            'ETag' => "\"{$id}\"",
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'Content-Type' => 'image/gif',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Content-Disposition' => 'inline',
            'Accept-Ranges' => 'bytes',
            'Content-Length' => '14',
        ], self::headers($answer));
    }

    public function testAPageOfAStrangerIsOnlySaved(): void
    {
        $id = $this->brought(self::PAGE);
        $answer = $this->files->give(new ServerRequest('GET', '/'), $id);
        $asked = $this->files->give(new ServerRequest('GET', '/'), $id, ['text/html'], isPublic: true);

        self::assertSame(['application/octet-stream', 'attachment'], [$answer->getHeaderLine('Content-Type'), $answer->getHeaderLine('Content-Disposition')]);
        self::assertSame(['text/html', 'inline'], [$asked->getHeaderLine('Content-Type'), $asked->getHeaderLine('Content-Disposition')]);
        self::assertSame('public, max-age=31536000, immutable', $asked->getHeaderLine('Cache-Control'));
    }

    public function testWhatTheBrowserHasIsNotGivenAgain(): void
    {
        $id = $this->brought(self::GIF);
        $same = $this->files->give(new ServerRequest('GET', '/', ['If-None-Match' => "\"{$id}\""]), $id);
        $other = $this->files->give(new ServerRequest('GET', '/', ['If-None-Match' => '"other"']), $id);

        self::assertSame([304, '', ['ETag', 'Cache-Control']], [$same->getStatusCode(), (string) $same->getBody(), array_keys(self::headers($same))]);
        self::assertSame(200, $other->getStatusCode());
    }

    #[DataProvider('provideAPartIsGivenCases')]
    public function testAPartIsGiven(string $range, string $part, string $told): void
    {
        $id = $this->brought(self::GIF);
        $answer = $this->files->give(new ServerRequest('GET', '/', ['Range' => $range]), $id);

        self::assertSame([206, $told, (string) \strlen($part), $part], [$answer->getStatusCode(), $answer->getHeaderLine('Content-Range'), $answer->getHeaderLine('Content-Length'), (string) $answer->getBody()]);
        self::assertSame(['image/gif', "\"{$id}\"", 'inline', 'nosniff'], [$answer->getHeaderLine('Content-Type'), $answer->getHeaderLine('ETag'), $answer->getHeaderLine('Content-Disposition'), $answer->getHeaderLine('X-Content-Type-Options')]);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function provideAPartIsGivenCases(): iterable
    {
        yield 'the question of Safari' => ['bytes=0-1', 'GI', 'bytes 0-1/14'];

        yield 'one byte' => ['bytes=3-3', '8', 'bytes 3-3/14'];

        yield 'to the end' => ['bytes=4-', substr(self::GIF, 4), 'bytes 4-13/14'];

        yield 'from the beginning' => ['bytes=0-', self::GIF, 'bytes 0-13/14'];

        yield 'the last byte' => ['bytes=13-', ';', 'bytes 13-13/14'];

        yield 'further than the end' => ['bytes=12-99999999999999999999999', "\0;", 'bytes 12-13/14'];

        yield 'from the end' => ['bytes=-2', "\0;", 'bytes 12-13/14'];

        yield 'more from the end than there is' => ['bytes=-99', self::GIF, 'bytes 0-13/14'];

        yield 'another case' => ['Bytes=0-2', 'GIF', 'bytes 0-2/14'];
    }

    #[DataProvider('provideTheWholeFileIsGivenCases')]
    public function testTheWholeFileIsGiven(string $range, string $ifRange = '', string $method = 'GET'): void
    {
        $id = $this->brought(self::GIF);
        $answer = $this->files->give(new ServerRequest($method, '/', ['Range' => $range, 'If-Range' => $ifRange]), $id);

        self::assertSame([200, '', '14', self::GIF], [$answer->getStatusCode(), $answer->getHeaderLine('Content-Range'), $answer->getHeaderLine('Content-Length'), (string) $answer->getBody()]);
    }

    /** @return iterable<string, array{0: string, 1?: string, 2?: string}> */
    public static function provideTheWholeFileIsGivenCases(): iterable
    {
        yield 'several parts' => ['bytes=0-1,4-5'];

        yield 'another unit' => ['pages=0-1'];

        yield 'a unit with more before it' => ['kilobytes=0-1'];

        yield 'no bounds' => ['bytes=-'];

        yield 'the end before the beginning' => ['bytes=5-4'];

        yield 'a part of another file' => ['bytes=0-1', '"other"'];

        yield 'no body is asked for' => ['bytes=0-1', '', 'HEAD'];
    }

    public function testAPartOfTheSameFileIsGiven(): void
    {
        $id = $this->brought(self::GIF);

        self::assertSame('GI', (string) $this->files->give(new ServerRequest('GET', '/', ['Range' => 'bytes=0-1', 'If-Range' => "\"{$id}\""]), $id)->getBody());
    }

    #[DataProvider('provideThereIsNoSuchPartCases')]
    public function testThereIsNoSuchPart(string $range, string $content = self::GIF): void
    {
        $answer = $this->files->give(new ServerRequest('GET', '/', ['Range' => $range]), $this->brought($content));

        self::assertSame([416, ['Content-Range' => 'bytes */' . \strlen($content)], ''], [$answer->getStatusCode(), self::headers($answer), (string) $answer->getBody()]);
    }

    /** @return iterable<string, array{0: string, 1?: string}> */
    public static function provideThereIsNoSuchPartCases(): iterable
    {
        yield 'after the end' => ['bytes=14-'];

        yield 'far after the end' => ['bytes=20-30'];

        yield 'all that is far after the end' => ['bytes=20-'];

        yield 'nothing from the end' => ['bytes=-0'];

        yield 'of an empty file' => ['bytes=0-', ''];
    }

    public function testAStreamWithoutASizeIsGivenWhole(): void
    {
        $id = md5('far');
        $files = new FileResponses(new Uploads(new MemoryRecords(), new Far(self::GIF), new Clock()), new Psr17Factory(), new Psr17Factory());
        $answer = $files->give(new ServerRequest('GET', '/', ['Range' => 'bytes=0-1']), $id);

        self::assertSame([200, '', self::GIF], [$answer->getStatusCode(), $answer->getHeaderLine('Accept-Ranges') . $answer->getHeaderLine('Content-Range'), (string) $answer->getBody()]);
    }

    public function testNoFileIsAFailure(): void
    {
        $this->expectException(RuntimeException::class);
        $this->files->give(new ServerRequest('GET', '/'), md5('no'));
    }

    /** @return array<string, string> */
    private static function headers(ResponseInterface $response): array
    {
        $headers = [];

        foreach (array_keys($response->getHeaders()) as $name) {
            $headers[(string) $name] = $response->getHeaderLine((string) $name);
        }

        return $headers;
    }

    private function brought(string $content): string
    {
        $file = $this->uploads->create('anna', \strlen($content));

        return $this->uploads->append('anna', $file->id, 0, Pieces::of($content))->id;
    }
}
