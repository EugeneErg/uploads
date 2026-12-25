<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use EugeneErg\Uploads\Contracts\Records;
use EugeneErg\Uploads\Testing\MemoryRecords;
use EugeneErg\Uploads\Testing\RecordsPromises;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Uploads')]
final class MemoryRecordsTest extends TestCase
{
    use RecordsPromises;

    private MemoryRecords $records;

    #[Override]
    protected function setUp(): void
    {
        $this->records = new MemoryRecords();
    }

    #[Override]
    protected function records(): Records
    {
        return $this->records;
    }
}
