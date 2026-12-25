<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use EugeneErg\Uploads\BadMetadata;
use EugeneErg\Uploads\Metadata;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Uploads')]
final class MetadataTest extends TestCase
{
    public function testTheValuesAreByTheKeys(): void
    {
        self::assertSame(['name' => 'cat', 'empty' => '', 'too' => '', '~' => "\u{43A}"], Metadata::read('name Y2F0, empty,too ,~ 0Lo='));
        self::assertSame([], Metadata::read(''));
    }

    #[DataProvider('provideWhatIsWrongIsRefusedCases')]
    public function testWhatIsWrongIsRefused(string $header): void
    {
        $this->expectException(BadMetadata::class);
        Metadata::read($header);
    }

    /** @return iterable<string, array{string}> */
    public static function provideWhatIsWrongIsRefusedCases(): iterable
    {
        yield 'a key of other letters' => ["\u{43A}"];

        yield 'other letters before' => ["\u{43A}a YQ=="];

        yield 'other letters after' => ["a\u{43A}"];

        yield 'two values' => ['a YQ== YQ=='];

        yield 'not base64' => ['a =a'];
    }
}
