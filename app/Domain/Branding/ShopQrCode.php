<?php

declare(strict_types=1);

namespace App\Domain\Branding;

use App\Domain\Shop\PublicUrl;
use App\Models\Shop;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Support\Facades\Storage;

/**
 * The shop's QR code (docs/01-PRODUCT-SPEC.md §4.3, §4.7): encodes the public page URL with
 * `?utm_source=qr`, in brand ink on white with a quiet zone, error correction Q (survives print wear).
 */
final class ShopQrCode
{
    public const array FORMATS = ['png', 'svg', 'pdf'];

    public const int PNG_SIZE = 1200;

    /** ~250 dpi at the 92 mm printed size: sharp enough, and keeps dompdf's memory use low. */
    private const int POSTER_QR_SIZE = 900;

    /** Brand ink #1E2340. */
    private const array INK = [0x1E, 0x23, 0x40];

    public function url(Shop $shop): string
    {
        return PublicUrl::for($shop, ['utm_source' => 'qr']);
    }

    public function png(Shop $shop, int $size = self::PNG_SIZE): string
    {
        return (new PngWriter)->write($this->qrCode($shop, $size))->getString();
    }

    public function svg(Shop $shop): string
    {
        return (new SvgWriter)->write($this->qrCode($shop, 600))->getString();
    }

    public function pngDataUri(Shop $shop, int $size = self::PNG_SIZE): string
    {
        return (new PngWriter)->write($this->qrCode($shop, $size))->getDataUri();
    }

    /**
     * A5 portrait poster where the shop leads: its accent colour (accessible fallback, AccentColor), logo
     * or monogram, name, category and city, then a big QR and "Prenota il tuo appuntamento"; Avanti's
     * logo only signs the footer. Fonts are local OFL files (resources/fonts/poster); images are data
     * URIs, so dompdf never fetches anything remote.
     */
    public function pdf(Shop $shop): string
    {
        return Pdf::loadView('pdf.qr-poster', $this->posterData($shop))->setPaper('a5', 'portrait')->output();
    }

    /**
     * @return array<string, mixed>
     */
    public function posterData(Shop $shop): array
    {
        return [
            'shop' => $shop,
            'url' => PublicUrl::for($shop),
            'qr' => $this->pngDataUri($shop, self::POSTER_QR_SIZE),
            'logo' => $this->shopLogoDataUri($shop),
            'avantiLogo' => $this->avantiLogoDataUri(),
            'accent' => AccentColor::effective($shop->getAttribute('accent_color')),
            'category' => $shop->category()->value('name'),
            'city' => $shop->city,
            'fonts' => resource_path('fonts/poster'),
        ];
    }

    public function filename(Shop $shop, string $format): string
    {
        return 'qr-'.$shop->slug.'.'.$format;
    }

    public function mimeType(string $format): string
    {
        return match ($format) {
            'png' => 'image/png',
            'svg' => 'image/svg+xml',
            default => 'application/pdf',
        };
    }

    private function qrCode(Shop $shop, int $size): QrCode
    {
        return new QrCode(
            data: $this->url($shop),
            errorCorrectionLevel: ErrorCorrectionLevel::Quartile,
            size: $size,
            margin: (int) round($size / 15),
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(...self::INK),
            backgroundColor: new Color(255, 255, 255),
        );
    }

    private function shopLogoDataUri(Shop $shop): ?string
    {
        $path = $shop->logo_path;
        $disk = Storage::disk('public');

        if (! is_string($path) || $path === '' || ! $disk->exists($path)) {
            return null;
        }

        // Stored images are always re-encoded by ImageProcessor, so the extension is trustworthy.
        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            default => 'image/webp',
        };

        return 'data:'.$mime.';base64,'.base64_encode((string) $disk->get($path));
    }

    private function avantiLogoDataUri(): ?string
    {
        $path = base_path('branding/avanti-logo/png/avanti-logo-1200.png');

        return is_file($path) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($path)) : null;
    }
}
