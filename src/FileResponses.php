<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use RuntimeException;

/**
 * Gives a file to a browser so that what a stranger has sent does no harm. Whether he who asks may see the file, your
 * handler decides before.
 */
final readonly class FileResponses
{
    /** What a browser shows, and no script can be in it. */
    public const array IMAGES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];

    /** What a browser plays: add them to the images, if you want a video to be watched and not saved. */
    public const array VIDEOS = ['video/mp4', 'video/webm', 'video/quicktime'];

    public function __construct(private Uploads $uploads, private ResponseFactoryInterface $responses, private StreamFactoryInterface $streams) {}

    /**
     * Gives the whole file, or the part that is asked for by Range: a video is watched so.
     *
     * @param list<string> $shown    the types that are opened in the browser; a file of another one is saved
     * @param bool         $isPublic whether a cache on the way may give it to others too
     *
     * @throws RuntimeException when there is no file
     */
    public function give(ServerRequestInterface $request, string $id, array $shown = self::IMAGES, bool $isPublic = false): ResponseInterface
    {
        $tag = "\"{$id}\"";
        // a file never changes, so there is nothing to ask of it again
        $response = $this->responses->createResponse()
            ->withHeader('ETag', $tag)
            ->withHeader('Cache-Control', ($isPublic ? 'public' : 'private') . ', max-age=31536000, immutable')
        ;

        if ($request->getHeaderLine('If-None-Match') === $tag) {
            return $response->withStatus(304);
        }

        $type = $this->uploads->type($id);
        $body = $this->streams->createStreamFromResource($this->uploads->open($id));
        $size = $body->getSize();
        $response = $response
            ->withHeader('Content-Type', \in_array($type, $shown, true) ? $type : 'application/octet-stream')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Content-Security-Policy', "default-src 'none'; sandbox")
            ->withHeader('Content-Disposition', \in_array($type, $shown, true) ? 'inline' : 'attachment')
        ;

        if ($size === null || !$body->isSeekable()) {
            return $response->withBody($body);
        }

        $response = $response->withHeader('Accept-Ranges', 'bytes');
        $part = self::part($request, $tag, $size);

        if ($part === null) {
            return $response->withHeader('Content-Length', (string) $size)->withBody($body);
        }

        [$first, $last] = $part;

        if ($first > $last) {
            return $this->responses->createResponse(416)->withHeader('Content-Range', "bytes */{$size}");
        }

        return $response
            ->withStatus(206)
            ->withHeader('Content-Range', "bytes {$first}-{$last}/{$size}")
            ->withHeader('Content-Length', (string) ($last - $first + 1))
            ->withBody(new Part($body, $first, $last - $first + 1))
        ;
    }

    /**
     * What is asked for in another way than by one range of bytes is passed over, as the standard lets, and the whole file
     * is given.
     *
     * @return null|array{int, int} the first byte and the last one; the first is greater when there is nothing to give
     */
    private static function part(ServerRequestInterface $request, string $tag, int $size): ?array
    {
        $isSame = \in_array($request->getHeaderLine('If-Range'), ['', $tag], true);

        if (!$isSame || $request->getMethod() !== 'GET' || preg_match('/^bytes=(?=.*\d)(\d*)-(\d*)$/i', $request->getHeaderLine('Range'), $found) !== 1) {
            return null;
        }

        $first = (int) $found[1];

        /** @infection-ignore-all PHP counts with the digits as well, but their type is another */
        $last = $found[2] === '' ? $size : (int) $found[2];

        if ($found[1] === '') {
            return [max(0, $size - $last), $size - 1]; // so many bytes from the end
        }

        return $found[2] !== '' && $last < $first ? null : [$first, min($last, $size - 1)];
    }
}
