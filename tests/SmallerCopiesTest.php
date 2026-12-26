<?php

declare(strict_types=1);

namespace EugeneErg\Uploads\Tests;

use EugeneErg\Uploads\Disk;
use EugeneErg\Uploads\InterventionShrinker;
use EugeneErg\Uploads\Refused;
use EugeneErg\Uploads\SmallerCopies;
use EugeneErg\Uploads\Testing\MemoryRecords;
use EugeneErg\Uploads\Uploads;
use Imagick;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Interfaces\DriverInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Uploads')]
final class SmallerCopiesTest extends TestCase
{
    private Folder $folder;
    private Clock $clock;
    private Uploads $uploads;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = new Folder();
        $this->clock = new Clock();
        $this->uploads = new Uploads(new MemoryRecords(), new Disk($this->folder->path), $this->clock);
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->folder->remove();
    }

    public function testACopyFitsIntoTheSquare(): void
    {
        $copies = new SmallerCopies($this->uploads, new InterventionShrinker());
        $id = $this->brought(self::image(80, 40));
        $copy = $copies->of($id, 20);

        self::assertTrue($copies->canBeOf($id));
        self::assertNotNull($copy);
        self::assertNotSame($id, $copy);
        self::assertSame('image/webp', $this->uploads->type($copy));
        self::assertSame([20, 10], self::sides($this->content($copy)));
        self::assertSame([80, 40], self::sides($this->content($id)), 'the file itself is as it was');
        self::assertSame([80, 40], self::sides($this->content((string) $copies->of($id, 200))), 'and it is not made larger');
    }

    public function testACopyIsMadeOnceUntilItIsForgotten(): void
    {
        $made = 0;
        $copies = new SmallerCopies($this->uploads, new ShrinkerMeanwhile(static function () use (&$made): void {
            ++$made;
        }));
        $id = $this->brought('any');
        $this->uploads->keep($id);

        $copy = (string) $copies->of($id, 20);
        self::assertSame([$copy, 1], [$copies->of($id, 20), $made]);
        self::assertNotSame($copy, $copies->of($id, 30));

        $this->clock->seconds += 8 * 86_400;
        self::assertSame(2, $this->uploads->forget());
        $again = (string) $copies->of($id, 20);
        self::assertSame(['copy', 3], [$this->content($again), $made]);
    }

    public function testTwoMakeOneCopyAtOnce(): void
    {
        $id = $this->brought('any');
        $first = null;
        $another = new SmallerCopies($this->uploads, new ShrinkerMeanwhile(static fn(): null => null));
        $copies = new SmallerCopies($this->uploads, new ShrinkerMeanwhile(static function () use (&$first, $another, $id): void {
            $first = $another->of($id, 20);
        }));

        self::assertSame($copies->of($id, 20), $first);
        self::assertSame('copy', $this->content((string) $first));
    }

    public function testACopyThatIsNotWholeIsNotGiven(): void
    {
        $id = $this->brought('any');
        $copies = new SmallerCopies($this->uploads, new ShrinkerMeanwhile(fn(): mixed => $this->uploads->append("copies of {$id}", $this->uploads->create("copies of {$id}", 4, '20')->id, 0, Pieces::of('c'))));

        $this->expectException(Refused::class);
        $copies->of($id, 20);
    }

    /** @param int<1, max> $pixels */
    #[DataProvider('provideOfAnotherFileThereIsNoCopyCases')]
    public function testOfAnotherFileThereIsNoCopy(string $content, bool $isTaken, int $pixels = 3200): void
    {
        $copies = new SmallerCopies($this->uploads, new InterventionShrinker($pixels));
        $id = $this->brought($content);

        self::assertSame([$isTaken, null], [$copies->canBeOf($id), $copies->of($id, 20)]);
    }

    /** @return iterable<string, array{0: string, 1: bool, 2?: int}> */
    public static function provideOfAnotherFileThereIsNoCopyCases(): iterable
    {
        yield 'a page' => ['<!DOCTYPE html><script>steal()</script>', false];

        yield 'too large to be unpacked' => [self::image(80, 40), false, 3199];

        yield 'a type that GD does not know' => ["II*\0\x08\0\0\0\x02\0\0\x01\x04\0\x01\0\0\0\x01\0\0\0\x01\x01\x04\0\x01\0\0\0\x01\0\0\0\0\0\0\0", false];

        yield 'a broken one' => [substr(self::image(80, 40), 0, 40), true];
    }

    #[DataProvider('drivers')]
    public function testThePlaceOfThePhotoIsNotInTheCopy(DriverInterface $driver): void
    {
        // lies on its side, as phones write them, and tells of the camera
        $exif = "Exif\0\0II*\0\x08\0\0\0\x02\0\x0F\x01\x02\0\x07\0\0\0\x26\0\0\0\x12\x01\x03\0\x01\0\0\0\x06\0\0\0\0\0\0\0Riga 56\0";
        $photo = self::image(80, 40, 'imagejpeg');
        $photo = substr($photo, 0, 2) . "\xFF\xE1" . pack('n', \strlen($exif) + 2) . $exif . substr($photo, 2);
        $copy = $this->content((string) (new SmallerCopies($this->uploads, new InterventionShrinker(driver: $driver)))->of($this->brought($photo), 200));

        self::assertStringContainsString('Riga', $photo);
        self::assertStringNotContainsString('Riga', $copy);
        self::assertSame([40, 80], self::sides($copy), 'it is upright');
    }

    /** @return iterable<string, array{DriverInterface}> */
    public static function drivers(): iterable
    {
        yield 'GD' => [new GdDriver()];

        yield 'ImageMagick' => [new ImagickDriver()];
    }

    #[DataProvider('drivers')]
    public function testOfAnAnimationThereIsOneImage(DriverInterface $driver): void
    {
        $animation = new Imagick();
        $animation->newImage(80, 40, 'red', 'gif');
        $animation->newImage(80, 40, 'blue', 'gif');
        $copy = $this->content((string) (new SmallerCopies($this->uploads, new InterventionShrinker(driver: $driver)))->of($this->brought($animation->getImagesBlob()), 20));

        self::assertSame([20, 10], self::sides($copy));
        self::assertStringNotContainsString('ANMF', $copy);
    }

    public function testWhatIsTakenTheDriverTells(): void
    {
        $tiff = new Imagick();
        $tiff->newImage(80, 40, 'red');
        $tiff->setImageFormat('tiff');

        self::assertFalse((new InterventionShrinker())->takes(self::stream($tiff->getImageBlob())));
        self::assertTrue((new InterventionShrinker(driver: new ImagickDriver()))->takes(self::stream($tiff->getImageBlob())));
    }

    public function testWhatIsTakenByDefault(): void
    {
        $header = static fn(int $width, int $height): string => "\x89PNG\r\n\x1A\n" . pack('N', 13) . 'IHDR' . pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0) . "\0\0\0\0";
        $shrinker = new InterventionShrinker();
        $photo = self::image(80, 40, 'imagejpeg');

        self::assertTrue($shrinker->takes(self::stream($header(10_000, 5_000))));
        self::assertFalse($shrinker->takes(self::stream($header(16_666_667, 3))));
        self::assertSame((new InterventionShrinker(quality: 80))->shrink(self::stream($photo), 80), $shrinker->shrink(self::stream($photo), 80));
        self::assertNotSame((new InterventionShrinker(quality: 40))->shrink(self::stream($photo), 80), $shrinker->shrink(self::stream($photo), 80));
    }

    public function testNoFileIsAFailure(): void
    {
        $this->expectException(RuntimeException::class);
        (new SmallerCopies($this->uploads, new InterventionShrinker()))->of(md5('no'), 20);
    }

    /**
     * @param int<1, max>            $width
     * @param int<1, max>            $height
     * @param 'imagejpeg'|'imagepng' $write
     */
    private static function image(int $width, int $height, string $write = 'imagepng'): string
    {
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);

        for ($at = 0; $at < $width * $height; ++$at) { // of many colors, or its quality would mean nothing
            imagesetpixel($image, $at % $width, intdiv($at, $width), $at * 7919 % 0xFFFFFF);
        }

        ob_start();
        $write($image);

        return (string) ob_get_clean();
    }

    /** @return resource */
    private static function stream(string $content)
    {
        $stream = Pieces::of($content);
        rewind($stream);

        return $stream;
    }

    /** @return array{int, int} */
    private static function sides(string $content): array
    {
        $size = getimagesizefromstring($content);
        self::assertNotFalse($size);

        return [$size[0], $size[1]];
    }

    private function brought(string $content): string
    {
        return $this->uploads->append('anna', $this->uploads->create('anna', \strlen($content))->id, 0, Pieces::of($content))->id;
    }

    private function content(string $id): string
    {
        return (string) stream_get_contents($this->uploads->open($id));
    }
}
