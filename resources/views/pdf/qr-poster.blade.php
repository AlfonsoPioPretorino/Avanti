{{-- A5 portrait QR poster rendered by dompdf (App\Domain\Branding\ShopQrCode::pdf). Images are data URIs: no remote fetch. --}}
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <title>{{ $shop->name }}</title>
    <style>
        @page { margin: 0; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #1E2340; background: #FFFFFF; }
        .page { padding: 14mm 12mm 0; text-align: center; }
        .band { height: 6mm; background: #C2372E; }
        .logo { max-height: 26mm; max-width: 70mm; }
        .name { margin: 6mm 0 0; font-size: 22pt; font-weight: bold; line-height: 1.2; }
        .qr { margin: 7mm auto 0; width: 92mm; height: 92mm; }
        .cta { margin: 6mm 0 0; font-size: 20pt; font-weight: bold; color: #C2372E; }
        .scan { margin: 2mm 0 0; font-size: 10pt; color: #57534E; }
        .url { margin: 4mm 0 0; font-size: 9pt; color: #1E2340; word-wrap: break-word; }
        .footer { position: absolute; bottom: 10mm; left: 0; right: 0; text-align: center; }
        .footer img { height: 8mm; }
    </style>
</head>
<body>
    <div class="band"></div>
    <div class="page">
        @if ($logo)
            <img class="logo" src="{{ $logo }}" alt="">
        @elseif ($avantiLogo)
            <img class="logo" src="{{ $avantiLogo }}" alt="">
        @endif

        <p class="name">{{ $shop->name }}</p>

        <img class="qr" src="{{ $qr }}" alt="">

        <p class="cta">{{ __('settings.qr.poster_cta') }}</p>
        <p class="scan">{{ __('settings.qr.poster_scan') }}</p>
        <p class="url">{{ $url }}</p>
    </div>

    @if ($logo && $avantiLogo)
        <div class="footer"><img src="{{ $avantiLogo }}" alt=""></div>
    @endif
</body>
</html>
