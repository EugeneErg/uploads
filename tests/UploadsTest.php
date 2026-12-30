<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use Closure;
use EugeneErg\Uploads\Disk;
use EugeneErg\Uploads\Limits;
use EugeneErg\Uploads\Reason;
use EugeneErg\Uploads\Refused;
use EugeneErg\Uploads\Testing\MemoryRecords;
use EugeneErg\Uploads\Upload;
use EugeneErg\Uploads\Uploads;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Uploads')]
final class UploadsTest extends TestCase
{
    private const int DAY = 86_400;

    private Clock $clock;
    private Folder $folder;
    private MemoryRecords $records;
    private Uploads $uploads;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new Clock();
        $this->folder = new Folder();
        $this->records = new MemoryRecords();
        $this->uploads = $this->with(new Limits(size: 10, waitingSize: 25, waitingFiles: 4, days: 2));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->folder->remove();
    }

    public function testAFileComesByPiecesAndIsKept(): void
    {
        $begun = $this->uploads->create('anna', 6, 'cat', 'name Y2F0');
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $begun->id);
        self::assertSame(['anna', 'cat', 6, 0, 'name Y2F0'], [$begun->owner, $begun->name, $begun->length, $begun->offset, $begun->metadata]);

        $piece = Pieces::of('one');
        rewind($piece);
        self::assertSame(3, $this->uploads->append('anna', $begun->id, 0, $piece)->offset);
        self::assertNull($this->uploads->ready('anna', 'cat'), 'not all of it has come');
        self::assertTrue($this->uploads->append('anna', $begun->id, 3, Pieces::of('two'))->isWhole());

        $file = $this->uploads->ready('anna', 'cat');
        self::assertNotNull($file);
        self::assertNull($this->uploads->ready('boris', 'cat'));
        $this->uploads->keep($file);

        self::assertNull($this->uploads->ready('anna', 'cat'));
        $this->clock->seconds += 100 * self::DAY;
        self::assertSame(0, $this->uploads->forget());
        self::assertSame('onetwo', stream_get_contents($this->uploads->open($file->id)));
        self::refused(Reason::Missing, fn() => $this->uploads->keep($file));
        self::refused(Reason::Missing, fn() => $this->uploads->find('anna', $file->id));
        self::refused(Reason::Missing, fn() => $this->uploads->append('anna', $file->id, 6, Pieces::of('')));
        self::refused(Reason::Missing, fn() => $this->uploads->cancel('anna', $file->id));
        self::assertSame([$file->id], $this->folder->files());
    }

    public function testAKeptFileIsDropped(): void
    {
        $file = $this->whole('cat');
        $this->uploads->drop($file->id);
        self::assertNotNull($this->uploads->ready('anna', 'cat'), 'it is not kept yet, so there is nothing to drop');

        $this->uploads->keep($file);
        $this->uploads->drop($file->id);
        $this->uploads->drop(md5('nothing'));
        self::assertNull($this->uploads->ready('anna', $file->id));
        self::refused(Reason::Missing, fn() => $this->uploads->keep($file));

        $this->clock->seconds += 3599;
        self::assertSame(0, $this->uploads->forget(), 'somebody may read it still');
        ++$this->clock->seconds;
        self::assertSame(1, $this->uploads->forget());
        self::assertSame([], $this->folder->files());
        self::assertNull($this->records->byId($file->id));
    }

    public function testAFileWithoutANameIsKnownByItsId(): void
    {
        $file = $this->uploads->create('anna', 0);
        self::assertSame('', stream_get_contents($this->uploads->open($file->id)), 'it is there though no piece has come');

        self::assertSame($file->id, $this->uploads->ready('anna', $file->id)?->id);

        $this->uploads->append('anna', $this->uploads->create('anna', 5)->id, 0, Pieces::of(''));
        self::assertCount(1, $this->folder->files(), 'nothing is written of nothing');
    }

    public function testNotAllOfTheFileIsNotKept(): void
    {
        $file = $this->uploads->create('anna', 5);

        self::refused(Reason::Missing, fn() => $this->uploads->keep($file));
        self::refused(Reason::Missing, fn() => $this->uploads->keep(new Upload(md5('no'), 'anna', 'no', 0, 0, '', $this->clock->now())));
    }

    public function testTheTimeGoesFromTheLastPiece(): void
    {
        $file = $this->uploads->create('anna', 6, 'cat');
        $this->clock->seconds += 2 * self::DAY - 1;
        $file = $this->uploads->append('anna', $file->id, 0, Pieces::of('onetwo'));
        self::assertSame($this->clock->seconds + 2 * self::DAY, $file->expiresAt?->getTimestamp());

        $this->clock->seconds += 2 * self::DAY - 1;
        self::assertNotNull($this->uploads->ready('anna', 'cat'));
        ++$this->clock->seconds;
        self::assertNull($this->uploads->ready('anna', 'cat'));
        self::refused(Reason::Missing, fn() => $this->uploads->keep($file));
        self::refused(Reason::Missing, fn() => $this->uploads->find('anna', $file->id));
        self::assertSame([$file->id], $this->folder->files());
    }

    public function testAFileWhoseTimeHasEndedIsBroughtOnceMore(): void
    {
        $old = $this->whole('cat');
        $this->clock->seconds += 2 * self::DAY;
        $new = $this->uploads->create('anna', 7, 'cat');

        self::assertNotSame($old->id, $new->id);
        self::assertSame(0, $new->offset);
        self::assertSame([], $this->folder->files());
    }

    public function testABeginningWhoseAnswerWasLostIsGivenAgain(): void
    {
        $begun = $this->uploads->create('anna', 6, 'cat');
        $this->uploads->append('anna', $begun->id, 0, Pieces::of('one'));
        $again = $this->uploads->create('anna', 6, 'cat');

        self::assertSame([$begun->id, 3], [$again->id, $again->offset]);
        self::refused(Reason::NameTaken, fn() => $this->uploads->create('anna', 7, 'cat'));
        self::assertNotSame($begun->id, $this->uploads->create('boris', 7, 'cat')->id);
    }

    public function testAPieceStandsWhereTheFileEnds(): void
    {
        $file = $this->uploads->create('anna', 6);
        $this->uploads->append('anna', $file->id, 0, Pieces::of('one'));

        self::refused(Reason::WrongOffset, fn() => $this->uploads->append('anna', $file->id, 0, Pieces::of('one')));
        self::refused(Reason::WrongOffset, fn() => $this->uploads->append('anna', $file->id, 4, Pieces::of('o')));
        self::refused(Reason::TooLarge, fn() => $this->uploads->append('anna', $file->id, 3, Pieces::of('four')));
        self::refused(Reason::Missing, fn() => $this->uploads->append('boris', $file->id, 3, Pieces::of('two')));
        self::refused(Reason::Missing, fn() => $this->uploads->append('anna', md5('no'), 3, Pieces::of('two')));
        self::assertSame(3, $this->uploads->append('anna', $file->id, 3, Pieces::of(''))->offset);
        self::assertSame('one', stream_get_contents($this->uploads->open($file->id)));
    }

    public function testAFileIsCancelledByItsOwner(): void
    {
        $file = $this->whole('cat');
        self::refused(Reason::Missing, fn() => $this->uploads->cancel('boris', $file->id));
        self::assertSame([$file->id], $this->folder->files());

        $this->uploads->cancel('anna', $file->id);
        self::assertSame([], $this->folder->files());
        self::refused(Reason::Missing, fn() => $this->uploads->find('anna', $file->id));
    }

    public function testAnOwnerBringsNoMoreThanHeMay(): void
    {
        self::refused(Reason::TooLarge, fn() => $this->uploads->create('anna', 11));
        self::refused(Reason::TooLarge, fn() => $this->uploads->create('anna', -1));
        $kept = $this->whole('kept');
        $this->uploads->keep($kept->id);
        $this->uploads->create('anna', 10, 'one');
        $this->uploads->create('anna', 10);
        self::refused(Reason::TooMany, fn() => $this->uploads->create('anna', 6));
        self::assertSame('one', $this->uploads->create('anna', 10, 'one')->name, 'it is counted already');
        $this->uploads->create('anna', 5);
        $this->uploads->create('anna', 0);
        self::refused(Reason::TooMany, fn() => $this->uploads->create('anna', 0));
        self::assertSame('boris', $this->uploads->create('boris', 10)->owner);
    }

    #[DataProvider('provideANameIsShortAndVisibleCases')]
    public function testANameIsShortAndVisible(string $name): void
    {
        self::refused(Reason::BadName, fn() => $this->uploads->create('anna', 1, $name));
    }

    /** @return iterable<string, array{string}> */
    public static function provideANameIsShortAndVisibleCases(): iterable
    {
        yield 'nothing' => [''];

        yield 'long' => [str_repeat('a', 101)];

        yield 'a space' => ['a cat'];

        yield 'a line' => ["cat\n"];

        yield 'not ASCII' => ["\u{43A}\u{43E}\u{442}"];
    }

    public function testALongNameIsAName(): void
    {
        self::assertSame(str_repeat('~', 100), $this->uploads->create('anna', 1, str_repeat('~', 100))->name);
        self::assertSame('!', $this->uploads->create('anna', 1, '!')->name);
    }

    public function testTheTypeIsToldByTheContent(): void
    {
        $uploads = $this->with(new Limits());
        $gif = $uploads->create('anna', 43, metadata: 'filetype aW1hZ2UvanBlZw==');
        $uploads->append('anna', $gif->id, 0, Pieces::of((string) base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true) . "\0"));
        $page = $uploads->create('anna', 36);
        $uploads->append('anna', $page->id, 0, Pieces::of('<!DOCTYPE html><html><body>Hi</body>'));

        self::assertSame('image/gif', $uploads->type($gif->id));
        self::assertSame('text/html', $uploads->type($page->id));

        $this->expectException(RuntimeException::class);
        $uploads->type(md5('nothing'));
    }

    public function testManyFilesAreForgottenAtOnce(): void
    {
        $uploads = $this->with(new Limits(waitingFiles: 1000, days: 1));

        for ($i = 0; $i < 201; ++$i) {
            $uploads->create('anna', 1);
        }

        $this->clock->seconds += self::DAY + 3600;
        $left = $uploads->create('anna', 1);

        self::assertSame(201, $uploads->forget());
        self::assertSame(1, $this->records->waiting('anna')->files);
        self::assertSame($left->id, $uploads->find('anna', $left->id)->id);
    }

    public function testAFileKeptWhileTheOldOnesAreForgottenStays(): void
    {
        $file = $this->whole('cat');
        $this->clock->seconds += 3 * self::DAY;
        $records = new KeptMeanwhile($this->records);

        self::assertSame(0, (new Uploads($records, new Disk($this->folder->path), $this->clock))->forget());
        self::assertTrue($this->records->byId($file->id)?->isKept());
        self::assertSame([$file->id], $this->folder->files());
    }

    public function testTwoBeginningsOfOneFileAtOneMomentAreOne(): void
    {
        $other = $this->uploads->create('anna', 6, 'cat');
        $late = new Uploads(new SeenLate($this->records), new Disk($this->folder->path), $this->clock);

        self::assertSame($other->id, $late->create('anna', 6, 'cat')->id);
    }

    /**
     * @param Closure(): mixed $limits
     */
    #[DataProvider('provideALimitIsPositiveCases')]
    public function testALimitIsPositive(Closure $limits): void
    {
        $this->expectException(InvalidArgumentException::class);
        $limits();
    }

    /** @return iterable<string, array{Closure(): mixed}> */
    public static function provideALimitIsPositiveCases(): iterable
    {
        yield 'the size' => [static fn() => new Limits(size: 0)];

        yield 'the size of all' => [static fn() => new Limits(waitingSize: 0)];

        yield 'the number' => [static fn() => new Limits(waitingFiles: 0)];

        yield 'the days' => [static fn() => new Limits(days: 0)];
    }

    public function testTheLimitsByThemselves(): void
    {
        $limits = new Limits();
        self::assertSame([20_971_520, 209_715_200, 100, 7], [$limits->size, $limits->waitingSize, $limits->waitingFiles, $limits->days]);
        self::assertSame([1, 1, 1, 1], array_values((array) new Limits(1, 1, 1, 1)));
    }

    /** @param Closure(): mixed $attempt */
    private static function refused(Reason $reason, Closure $attempt): void
    {
        try {
            $attempt();
        } catch (Refused $refused) {
            self::assertSame($reason, $refused->reason);
            self::assertNotSame('', $refused->getMessage());

            return;
        }

        self::fail('It is not refused.');
    }

    private function with(Limits $limits): Uploads
    {
        return new Uploads($this->records, new Disk($this->folder->path), $this->clock, $limits);
    }

    private function whole(string $name): Upload
    {
        return $this->uploads->append('anna', $this->uploads->create('anna', 6, $name)->id, 0, Pieces::of('onetwo'));
    }
}
