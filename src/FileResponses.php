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

    public function __construct(private Uploads $uploads, private ResponseFactoryInterface $responses, private StreamFactoryInterface $streams) {}

    /**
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
            ->withBody($body)
        ;

        return $size === null ? $response : $response->withHeader('Content-Length', (string) $size);
    }
}
