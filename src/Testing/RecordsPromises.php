<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Testing;

use DateTimeImmutable;
use DateTimeZone;
use EugeneErg\Uploads\Contracts\Records;
use EugeneErg\Uploads\Upload;
use EugeneErg\Uploads\Waiting;
use LogicException;

/**
 * The promises of Records, for a PHPUnit test of any implementation. Every test begins with an empty one.
 *
 * It does not check what two processes do at the same moment: an implementation must try that by itself.
 */
trait RecordsPromises
{
    private const int NOON = 1_767_268_800;

    public function testARecordIsReadAsItWasWritten(): void
    {
        $upload = new Upload(self::id('a'), 'anna', 'cat', 10, 4, 'name Y2F0', self::at(5));
        self::assertTrue($this->records()->add($upload));
        self::assertTrue($this->records()->add(new Upload(self::id('b'), 'boris', 'cat', 0, 0, '', null)));

        self::assertEquals($upload, $this->records()->byId($upload->id));
        self::assertEquals($upload, $this->records()->byName('anna', 'cat'));
        $kept = $this->records()->byName('boris', 'cat');
        self::assertSame([self::id('b'), true], [$kept?->id, $kept?->isKept()]);
        self::assertNull($this->records()->byName('anna', 'Cat'), 'the case matters');
        self::assertNull($this->records()->byId(self::id('c')));
    }

    public function testAnOwnerHasNoTwoFilesWithOneName(): void
    {
        self::assertTrue($this->records()->add($this->upload('a')));
        self::assertFalse($this->records()->add($this->upload('b')));
        self::assertNull($this->records()->byId(self::id('b')));
        self::assertSame(self::id('a'), $this->records()->byName('anna', 'cat')?->id);
    }

    public function testARecordIsChanged(): void
    {
        $upload = $this->upload('a');
        $this->records()->add($upload);
        $seen = null;
        $changed = $this->records()->change($upload->id, static function (Upload $now) use (&$seen): Upload {
            $seen = $now;

            return $now->grown(7, self::at(9));
        });

        self::assertEquals($upload, $seen);
        self::assertEquals($upload->grown(7, self::at(9)), $changed);
        self::assertEquals($changed, $this->records()->byId($upload->id));

        $kept = $this->records()->change($upload->id, static fn(Upload $now): Upload => $now->kept());
        self::assertEquals($upload->kept()->grown(7, self::at(9))->kept(), $kept);
        self::assertEquals($kept, $this->records()->byId($upload->id));
        self::assertNull($this->records()->byName('anna', 'cat'), 'the name is free');

        self::assertNull($this->records()->change($upload->id, static fn(): null => null));
        self::assertNull($this->records()->byId($upload->id));
        self::assertNull($this->records()->change($upload->id, static fn(): never => throw new LogicException('there is nothing to change')));
    }

    public function testNothingIsChangedByAFailure(): void
    {
        $upload = $this->upload('a');
        $this->records()->add($upload);

        try {
            $this->records()->change($upload->id, static fn(): never => throw new LogicException('no'));
        } catch (LogicException $failure) {
            self::assertSame('no', $failure->getMessage());
        }

        self::assertEquals($upload, $this->records()->byId($upload->id));
    }

    public function testWhatWaitsIsCounted(): void
    {
        self::assertEquals(new Waiting(0, 0), $this->records()->waiting('anna'));

        $this->records()->add($this->upload('a', 'one', length: 10));
        $this->records()->add($this->upload('b', 'two', length: 5));
        $this->records()->add($this->upload('c', 'three', length: 100)->kept());
        $this->records()->add(new Upload(self::id('d'), 'boris', 'one', 1000, 0, '', self::at(0)));

        self::assertEquals(new Waiting(2, 15), $this->records()->waiting('anna'));
    }

    public function testThoseWhoseTimeHasEndedAreFoundTheOldestFirst(): void
    {
        $this->records()->add($this->upload('a', 'late', 20));
        $this->records()->add($this->upload('b', 'last', 21));
        $this->records()->add($this->upload('c', 'early', 10));
        $this->records()->add($this->upload('d', 'kept', 1)->kept());

        self::assertSame([self::id('c'), self::id('a')], $this->records()->expired(self::at(20), 10));
        self::assertSame([self::id('c')], $this->records()->expired(self::at(20), 1));
        self::assertSame([], $this->records()->expired(self::at(9), 10));
    }

    abstract protected function records(): Records;

    private static function id(string $of): string
    {
        return md5($of);
    }

    private static function at(int $second): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . (self::NOON + $second)))->setTimezone(new DateTimeZone('UTC'));
    }

    private function upload(string $id, string $name = 'cat', int $second = 0, int $length = 10): Upload
    {
        return new Upload(self::id($id), 'anna', $name, $length, 0, '', self::at($second));
    }
}
