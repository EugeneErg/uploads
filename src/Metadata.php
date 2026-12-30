<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

/**
 * The header Upload-Metadata: "filename Y2F0LmpwZw==,isPublic". Whatever is there, the client has made it up.
 *
 * @internal
 */
final readonly class Metadata
{
    private const int LENGTH = 4096;

    /** A key has no spaces and commas, a value may be left out. */
    private const string PAIR = '~^([\x21-\x2B\x2D-\x7E]+)(?: ([A-Za-z0-9+/=]*))?$~';

    /**
     * @return array<array-key, string> the values by the keys
     *
     * @throws BadMetadata
     */
    public static function read(string $header): array
    {
        if (\strlen($header) > self::LENGTH) {
            throw new BadMetadata('Upload-Metadata is too long.');
        }

        $values = [];

        foreach ($header === '' ? [] : explode(',', $header) as $pair) {
            $decoded = preg_match(self::PAIR, trim($pair, ' '), $parts) === 1 ? base64_decode($parts[2] ?? '', true) : false;

            if ($decoded === false || isset($values[$parts[1]])) {
                throw new BadMetadata('Upload-Metadata must be pairs of a key and a value in base64, and no key twice.');
            }

            $values[$parts[1]] = $decoded;
        }

        return $values;
    }
}
