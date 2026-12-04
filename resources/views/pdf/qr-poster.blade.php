{{--
    A5 portrait QR poster rendered by dompdf (App\Domain\Branding\ShopQrCode::pdf). The shop is the protagonist:
    its accent colour, logo (or monogram) and name; Avanti only signs the footer. Fonts are local OFL files
    (resources/fonts/poster), images are data URIs: dompdf never fetches anything remote.
--}}
@php
    $nameLength = mb_strlen($shop->name);
    $nameSize = match (true) {
        $nameLength > 34 => 20,
        $nameLength > 24 => 24,
        $nameLength > 16 => 28,
        default => 34,
    };
    // Monogram without a logo: initials of the first two meaningful words ("Barberia del Naviglio" → "BN").
    $words = collect(preg_split('/\s+/u', trim($shop->name)) ?: [])->filter();
    $initials = $words->filter(fn (string $word): bool => mb_strlen($word) > 3)
        ->whenEmpty(fn () => $words)
        ->take(2)
        ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
        ->implode('');
    $meta = collect([$category, $city])->filter()->implode('  ·  ');
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <title>{{ $shop->name }}</title>
    <style>
        @font-face { font-family: 'Poster Display'; font-weight: normal; font-style: normal; src: url('{{ $fonts }}/DMSerifDisplay-Regular.ttf') format('truetype'); }
        @font-face { font-family: 'Poster Text'; font-weight: normal; font-style: normal; src: url('{{ $fonts }}/Poppins-Regular.ttf') format('truetype'); }
        @font-face { font-family: 'Poster Text'; font-weight: bold; font-style: normal; src: url('{{ $fonts }}/Poppins-SemiBold.ttf') format('truetype'); }

        @page { margin: 0; }
        body { margin: 0; font-family: 'Poster Text', 'DejaVu Sans', sans-serif; color: #1E2340; background: #FFFFFF; }

        .hero { position: absolute; top: 0; left: 0; right: 0; height: 96mm; background: {{ $accent }}; text-align: center; }
        .hero-inner { padding: 11mm 12mm 0; }
        .logo { display: inline-block; background: #FFFFFF; border-radius: 5mm; padding: 3.5mm; }
        .logo img { max-height: 22mm; max-width: 58mm; }
        .monogram { margin: 0 auto; width: 24mm; height: 24mm; border-radius: 12mm; background: #FFFFFF; text-align: center; }
        .monogram span { display: block; padding-top: 5.5mm; color: {{ $accent }}; font-family: 'Poster Display', serif; font-size: 26pt; line-height: 1; }
        .name { margin: 5mm 0 0; font-family: 'Poster Display', serif; font-size: {{ $nameSize }}pt; line-height: 1.08; color: #FFFFFF; }
        .meta { margin: 3mm 0 0; font-size: 8.5pt; letter-spacing: 1.6pt; text-transform: uppercase; color: #FFFFFF; }

        .card { position: absolute; top: 80mm; left: 32mm; width: 84mm; background: #FFFFFF; border-radius: 6mm;
                border: 0.5mm solid #E7E5E4; padding: 3mm; text-align: center; }
        .card img { width: 78mm; height: 78mm; }

        .cta { position: absolute; top: 172mm; left: 10mm; right: 10mm; text-align: center; }
        .cta-title { margin: 0; font-family: 'Poster Display', serif; font-size: 21pt; line-height: 1.1; color: {{ $accent }}; }
        .cta-scan { margin: 1.5mm 0 0; font-size: 9pt; color: #57534E; }
        .cta-url { margin: 1mm 0 0; font-size: 7.5pt; color: #78716C; word-wrap: break-word; }

        .footer { position: absolute; bottom: 6mm; left: 0; right: 0; text-align: center; font-size: 6.5pt; color: #A8A29E; }
        .footer img { height: 4.2mm; vertical-align: middle; margin-left: 1.2mm; }
    </style>
</head>
<body>
    <div class="hero">
        <div class="hero-inner">
            @if ($logo)
                <span class="logo"><img src="{{ $logo }}" alt=""></span>
            @else
                <div class="monogram"><span>{{ $initials }}</span></div>
            @endif

            <p class="name">{{ $shop->name }}</p>
            @if ($meta !== '')
                <p class="meta">{{ $meta }}</p>
            @endif
        </div>
    </div>

    <div class="card"><img src="{{ $qr }}" alt=""></div>

    <div class="cta">
        <p class="cta-title">{{ __('settings.qr.poster_cta') }}</p>
        <p class="cta-scan">{{ __('settings.qr.poster_scan') }}</p>
        <p class="cta-url">{{ $url }}</p>
    </div>

    <div class="footer">
        {{ __('settings.qr.poster_powered') }}
        @if ($avantiLogo)
            <img src="{{ $avantiLogo }}" alt="Avanti">
        @else
            Avanti
        @endif
    </div>
</body>
</html>
