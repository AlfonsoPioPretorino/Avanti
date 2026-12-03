<?php

declare(strict_types=1);

namespace App\Domain\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use RuntimeException;

/**
 * Stores user-uploaded images safely (docs/02-ARCHITECTURE.md §7):
 * decodes with GD (rejects anything that is not a real image), applies EXIF orientation, resizes per
 * ImageVariant, re-encodes to WebP (which drops EXIF/GPS and any embedded payload) and saves it under
 * a random file name on the `public` disk.
 *
 * Mime/size validation belongs to the caller's validation rules (see self::uploadRules()).
 */
final class ImageProcessor
{
    public const int MAX_KILOBYTES = 5120;

    /** Guard against decompression bombs on a 1 GB VPS (GD needs ~4 bytes per pixel). */
    public const int MAX_DIMENSION = 6000;

    private const int QUALITY = 82;

    public function __construct(private readonly string $disk = 'public') {}

    /**
     * Validation rules for one uploaded image (jpeg/png/webp, ≤ 5 MB).
     *
     * @return list<string>
     */
    public static function uploadRules(): array
    {
        return [
            'image',
            'mimetypes:image/jpeg,image/png,image/webp',
            'max:'.self::MAX_KILOBYTES,
            'dimensions:max_width='.self::MAX_DIMENSION.',max_height='.self::MAX_DIMENSION,
        ];
    }

    /**
     * Processes the upload and returns the stored path, relative to the disk (e.g. "shops/01J…/logo/abc….webp").
     */
    public function store(UploadedFile $file, string $directory, ImageVariant $variant): string
    {
        $source = $file->getRealPath();

        if ($source === false) {
            throw new RuntimeException('Uploaded file is not readable.');
        }

        $image = (new ImageManager(new GdDriver, autoOrientation: true, strip: true))->decodePath($source);

        [$width, $height] = $variant->dimensions();

        $image = $variant->crops()
            ? $image->cover($width, $height)
            : $image->scaleDown($width, $height);

        $encoded = $image->encode(new WebpEncoder(quality: self::QUALITY, strip: true));

        $path = trim($directory, '/').'/'.Str::random(40).'.webp';

        if (! Storage::disk($this->disk)->put($path, $encoded->toString(), 'public')) {
            throw new RuntimeException("Could not store image at [{$path}].");
        }

        return $path;
    }

    /** Deletes a previously stored image; null or missing files are ignored. */
    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk($this->disk)->delete($path);
        }
    }

    public function url(?string $path): ?string
    {
        return $path === null || $path === '' ? null : Storage::disk($this->disk)->url($path);
    }
}
