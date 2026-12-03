<?php

declare(strict_types=1);

use App\Domain\Media\ImageProcessor;
use App\Domain\Media\ImageVariant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

/**
 * @return array{0: int, 1: int, 2: string}
 */
function storedImageInfo(string $path): array
{
    $info = getimagesizefromstring((string) Storage::disk('public')->get($path));

    return [$info[0], $info[1], $info['mime']];
}

it('stores the variants with the expected dimensions as WebP', function (ImageVariant $variant, int $width, int $height, int $expectedWidth, int $expectedHeight) {
    $path = (new ImageProcessor)->store(UploadedFile::fake()->image('photo.jpg', $width, $height), 'shops/x/test', $variant);

    expect($path)->toStartWith('shops/x/test/')->toEndWith('.webp')
        ->and(storedImageInfo($path))->toBe([$expectedWidth, $expectedHeight, 'image/webp']);
})->with([
    'logo scaled down, aspect kept' => [ImageVariant::Logo, 1024, 768, 512, 384],
    'small logo never upscaled' => [ImageVariant::Logo, 200, 100, 200, 100],
    'cover cropped to 1600x600' => [ImageVariant::Cover, 2000, 2000, 1600, 600],
    'gallery long side 1600 (landscape)' => [ImageVariant::Gallery, 3200, 2400, 1600, 1200],
    'gallery long side 1600 (portrait)' => [ImageVariant::Gallery, 1200, 2400, 800, 1600],
    'avatar cropped square' => [ImageVariant::Avatar, 800, 600, 512, 512],
]);

it('uses random file names', function () {
    $processor = new ImageProcessor;

    $a = $processor->store(UploadedFile::fake()->image('same.png', 10, 10), 'dir', ImageVariant::Gallery);
    $b = $processor->store(UploadedFile::fake()->image('same.png', 10, 10), 'dir', ImageVariant::Gallery);

    expect($a)->not->toBe($b)->not->toContain('same');
});

it('strips EXIF metadata by re-encoding', function () {
    $jpeg = UploadedFile::fake()->image('exif.jpg', 64, 64);
    // Prepend an APP1/EXIF segment with a fake GPS marker after the SOI marker.
    $bytes = (string) file_get_contents($jpeg->getRealPath());
    $payload = "Exif\0\0SECRET-GPS-DATA";
    $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
    file_put_contents($jpeg->getRealPath(), substr($bytes, 0, 2).$app1.substr($bytes, 2));

    $path = (new ImageProcessor)->store($jpeg, 'dir', ImageVariant::Gallery);

    expect(Storage::disk('public')->get($path))->not->toContain('SECRET-GPS-DATA');
});

it('deletes stored files and ignores null', function () {
    $processor = new ImageProcessor;
    $path = $processor->store(UploadedFile::fake()->image('a.png', 10, 10), 'dir', ImageVariant::Logo);

    $processor->delete($path);
    $processor->delete(null);

    Storage::disk('public')->assertMissing($path);
});

it('exposes upload validation rules for jpeg/png/webp up to 5 MB', function () {
    expect(ImageProcessor::uploadRules())
        ->toContain('mimetypes:image/jpeg,image/png,image/webp')
        ->toContain('max:5120');
});
