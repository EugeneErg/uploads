<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

use EugeneErg\Uploads\Contracts\Shrinker;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Exceptions\ImageException;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\DriverInterface;
use LogicException;
use Override;

/** By intervention/image, which your project requires itself. The copies are WebP. */
final readonly class InterventionShrinker implements Shrinker
{
    private ImageManager $images;

    /**
     * @param int                  $pixels how large an image it takes. Unpacked, one takes 4 bytes for a pixel and more, and
     *                                     memory_limit of PHP does not count them: 48 million are about 220 MB
     * @param null|DriverInterface $driver GD by default
     *
     * @throws ImageException when there is no extension that the driver works by
     */
    public function __construct(private int $pixels = 50_000_000, private int $quality = 80, ?DriverInterface $driver = null)
    {
        if (!class_exists(ImageManager::class)) {
            throw new LogicException('Images are made smaller by a package: composer require intervention/image.'); // @codeCoverageIgnore
        }

        $this->images = new ImageManager($driver ?? new Driver(), decodeAnimation: false); // an animation may have thousands of images in it
    }

    #[Override]
    public function takes($file): bool
    {
        return $this->isTaken((string) stream_get_contents($file));
    }

    #[Override]
    public function shrink($file, int $side): ?string
    {
        /** @infection-ignore-all it is false only when there is no stream */
        $content = (string) stream_get_contents($file);

        if (!$this->isTaken($content)) {
            return null;
        }

        try {
            return (string) $this->images->decodeBinary($content)->scaleDown($side, $side)->encode(new WebpEncoder($this->quality, strip: true));
        } catch (ImageException) {
            return null;
        }
    }

    private function isTaken(string $content): bool
    {
        $size = @getimagesizefromstring($content);

        return $size !== false && $this->pixels >= $size[0] * $size[1] && $this->images->driver->supports($size['mime']);
    }
}
