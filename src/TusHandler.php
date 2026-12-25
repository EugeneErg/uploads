<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

use EugeneErg\Uploads\Contracts\Owners;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Random\RandomException;
use RuntimeException;

/**
 * Speaks {@link https://tus.io/protocols/resumable-upload tus 1.0.0} at an address and all that is under it: "/files" begins
 * a file, and "/files/<id>" takes its pieces.
 */
final readonly class TusHandler implements RequestHandlerInterface
{
    private const string VERSION = '1.0.0';
    private const string PIECE = 'application/offset+octet-stream';
    private const int BUFFER = 65_536;

    public function __construct(private Uploads $uploads, private Owners $owners, private ResponseFactoryInterface $responses) {}

    /**
     * @throws RandomException
     * @throws RuntimeException when a file could not be written or deleted
     */
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $override = $request->getHeaderLine('X-HTTP-Method-Override');
        $method = strtoupper($override === '' ? $request->getMethod() : $override);

        if ($method === 'OPTIONS') {
            return $this->response(204)
                ->withHeader('Tus-Version', self::VERSION)
                ->withHeader('Tus-Extension', 'creation,creation-with-upload,expiration,termination')
                ->withHeader('Tus-Max-Size', (string) $this->uploads->limits->size)
            ;
        }

        if ($request->getHeaderLine('Tus-Resumable') !== self::VERSION) {
            return $this->refusal(412, 'Tus-Resumable must be ' . self::VERSION)->withHeader('Tus-Version', self::VERSION);
        }

        $owner = $this->owners->of($request);

        if ($owner === null) {
            return $this->refusal(401, 'Sign in to bring a file.');
        }

        $path = rtrim($request->getUri()->getPath(), '/');
        $id = preg_match('~/([0-9a-f]{32})$~', $path, $found) === 1 ? $found[1] : null;

        try {
            return match (true) {
                $id === null => $method === 'POST' ? $this->create($request, $owner, $path) : $this->notAllowed('POST, OPTIONS'),
                $method === 'HEAD' => $this->head($this->uploads->find($owner, $id)),
                $method === 'PATCH' => $this->patch($request, $owner, $id),
                $method === 'DELETE' => $this->delete($owner, $id),
                default => $this->notAllowed('HEAD, PATCH, DELETE, OPTIONS'),
            };
        } catch (Refused $refused) {
            return $this->refusal(match ($refused->reason) {
                Reason::BadName => 400,
                Reason::Missing => 404,
                Reason::WrongOffset, Reason::NameTaken => 409,
                Reason::TooLarge => 413,
                Reason::TooMany => 429,
            }, $refused->getMessage());
        } catch (BadMetadata $bad) {
            return $this->refusal(400, $bad->getMessage());
        }
    }

    /**
     * @throws BadMetadata
     * @throws RandomException
     * @throws Refused
     * @throws RuntimeException
     */
    private function create(ServerRequestInterface $request, string $owner, string $path): ResponseInterface
    {
        $length = self::number($request->getHeaderLine('Upload-Length'));

        if ($length === null) {
            return $this->refusal(400, 'Upload-Length must tell how many bytes the file has.');
        }

        $metadata = $request->getHeaderLine('Upload-Metadata');
        $upload = $this->uploads->create($owner, $length, Metadata::read($metadata)['name'] ?? null, $metadata);

        if ($upload->offset === 0 && $request->getHeaderLine('Content-Type') === self::PIECE) {
            $upload = $this->uploads->append($owner, $upload->id, 0, self::received($request->getBody(), $upload->length));
        }

        return $this->progress(201, $upload)->withHeader('Location', "{$path}/{$upload->id}");
    }

    private function head(Upload $upload): ResponseInterface
    {
        $response = $this->progress(200, $upload)
            ->withHeader('Upload-Length', (string) $upload->length)
            ->withHeader('Cache-Control', 'no-store')
        ;

        return $upload->metadata === '' ? $response : $response->withHeader('Upload-Metadata', $upload->metadata);
    }

    /**
     * @throws Refused
     * @throws RuntimeException
     */
    private function patch(ServerRequestInterface $request, string $owner, string $id): ResponseInterface
    {
        if ($request->getHeaderLine('Content-Type') !== self::PIECE) {
            return $this->refusal(415, 'Content-Type of a piece must be ' . self::PIECE);
        }

        $offset = self::number($request->getHeaderLine('Upload-Offset'));

        if ($offset === null) {
            return $this->refusal(400, 'Upload-Offset must tell where the piece begins.');
        }

        $upload = $this->uploads->find($owner, $id);
        $piece = self::received($request->getBody(), $upload->length);

        if (ftell($piece) === 0 && !\in_array($request->getHeaderLine('Content-Length'), ['', '0'], true)) {
            return $this->refusal(413, 'Nothing of the piece has come: it may be larger than post_max_size of PHP.');
        }

        return $this->progress(204, $this->uploads->append($owner, $id, $offset, $piece));
    }

    /**
     * @throws Refused
     * @throws RuntimeException
     */
    private function delete(string $owner, string $id): ResponseInterface
    {
        $this->uploads->cancel($owner, $id);

        return $this->response(204);
    }

    /**
     * What has come of the piece, even if the connection broke in the middle. It is taken before the file is locked: others
     * must not wait for a slow network.
     *
     * @param int $limit no need to take much more
     *
     * @return resource stands at its end
     *
     * @throws RuntimeException
     */
    private static function received(StreamInterface $body, int $limit)
    {
        $piece = fopen('php://temp', 'w+');

        if ($piece === false) {
            throw new RuntimeException('There is no place for a piece.');
        }

        try {
            while (ftell($piece) <= $limit && !$body->eof()) {
                fwrite($piece, $body->read(self::BUFFER));
            }
        } catch (RuntimeException) {
            // the rest will come by another request
        }

        return $piece;
    }

    /** @return null|int 0 or more */
    private static function number(string $header): ?int
    {
        return preg_match('/^\d{1,18}$/', $header) === 1 ? (int) $header : null;
    }

    private function progress(int $status, Upload $upload): ResponseInterface
    {
        $response = $this->response($status)->withHeader('Upload-Offset', (string) $upload->offset);

        return $upload->expiresAt === null ? $response : $response->withHeader('Upload-Expires', gmdate('D, d M Y H:i:s', $upload->expiresAt->getTimestamp()) . ' GMT');
    }

    /** @throws RuntimeException */
    private function notAllowed(string $methods): ResponseInterface
    {
        return $this->refusal(405, "Here are {$methods}.")->withHeader('Allow', $methods);
    }

    /** @throws RuntimeException */
    private function refusal(int $status, string $detail): ResponseInterface
    {
        $response = $this->response($status)->withHeader('Content-Type', 'application/problem+json');
        $response->getBody()->write((string) json_encode(['status' => $status, 'detail' => $detail]));

        return $response;
    }

    private function response(int $status): ResponseInterface
    {
        return $this->responses->createResponse($status)->withHeader('Tus-Resumable', self::VERSION);
    }
}
