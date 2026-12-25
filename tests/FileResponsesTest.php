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
