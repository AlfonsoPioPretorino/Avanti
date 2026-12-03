<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * How an uploaded image is resized before storage (see ImageProcessor).
 * - scale-down variants keep the aspect ratio and never upscale (fit inside width × height);
 * - cover variants crop to exactly width × height (centered).
 */
enum ImageVariant: string
{
    /** Shop logo: fits inside 512×512, transparency kept. */
    case Logo = 'logo';

    /** Shop cover: exactly 1600×600. */
    case Cover = 'cover';

    /** Gallery photo: long side at most 1600. */
    case Gallery = 'gallery';

    /** Square portrait (e.g. staff photo): exactly 512×512. */
    case Avatar = 'avatar';

    /**
     * @return array{0: int, 1: int}
     */
    public function dimensions(): array
    {
        return match ($this) {
            self::Logo, self::Avatar => [512, 512],
            self::Cover => [1600, 600],
            self::Gallery => [1600, 1600],
        };
    }

    public function crops(): bool
    {
        return match ($this) {
            self::Cover, self::Avatar => true,
            self::Logo, self::Gallery => false,
        };
    }
}
