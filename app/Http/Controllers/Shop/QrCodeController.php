<?php

declare(strict_types=1);

namespace App\Http\Controllers\Shop;

use App\Domain\Branding\ShopQrCode;
use App\Http\Controllers\Controller;
use App\Models\Shop;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /gestione/{shop}/qr-code/{png|svg|pdf}: any member may download (route constrains the format).
 */
final class QrCodeController extends Controller
{
    public function __invoke(Shop $shop, string $format, ShopQrCode $qr): Response
    {
        Gate::authorize('view', $shop);

        $content = match ($format) {
            'png' => $qr->png($shop),
            'svg' => $qr->svg($shop),
            'pdf' => $qr->pdf($shop),
            default => abort(404),
        };

        return response($content, 200, [
            'Content-Type' => $qr->mimeType($format),
            'Content-Disposition' => 'attachment; filename="'.$qr->filename($shop, $format).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
