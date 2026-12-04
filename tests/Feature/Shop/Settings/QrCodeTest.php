<?php

declare(strict_types=1);

use App\Domain\Branding\AccentColor;
use App\Domain\Branding\ShopQrCode;
use App\Domain\Shop\PublicUrl;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create(['slug' => 'barberia-demo']);
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
});

it('builds the public URL', function () {
    expect(PublicUrl::for($this->shop))->toBe(url('/s/barberia-demo'))
        ->and(PublicUrl::for($this->shop, ['utm_source' => 'qr']))->toBe(url('/s/barberia-demo').'?utm_source=qr')
        ->and(app(ShopQrCode::class)->url($this->shop))->toEndWith('/s/barberia-demo?utm_source=qr');
});

it('shows the QR preview with the encoded URL and download links', function () {
    $this->actingAs($this->staff)
        ->get(route('shop.qr.index', $this->shop))
        ->assertOk()
        ->assertSee('data:image/png;base64,', false)
        ->assertSee(PublicUrl::for($this->shop, ['utm_source' => 'qr']))
        ->assertSee(route('shop.qr.download', ['shop' => $this->shop, 'format' => 'pdf']), false);
});

it('downloads the QR as PNG of at least 1000px', function () {
    $response = $this->actingAs($this->staff)->get(route('shop.qr.download', [$this->shop, 'png']));

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertDownload('qr-barberia-demo.png');

    $info = getimagesizefromstring((string) $response->getContent());
    expect($info[0])->toBeGreaterThanOrEqual(1000)->and($info[1])->toBe($info[0]);
});

it('downloads the QR as SVG', function () {
    $response = $this->actingAs($this->owner)->get(route('shop.qr.download', [$this->shop, 'svg']));

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertDownload('qr-barberia-demo.svg');

    expect((string) $response->getContent())->toContain('<svg')->toContain('#1e2340');
});

it('downloads the A5 PDF poster with the shop logo', function () {
    Storage::fake('public');
    $this->shop->forceFill(['logo_path' => UploadedFile::fake()->image('logo.png', 50, 50)->store('shops/x/logo', 'public')])->save();

    $response = $this->actingAs($this->owner)->get(route('shop.qr.download', [$this->shop, 'pdf']));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload('qr-barberia-demo.pdf');

    $pdf = (string) $response->getContent();

    // A5 portrait = 419.53 x 595.28 pt.
    expect($pdf)->toStartWith('%PDF-')
        ->and($pdf)->toMatch('#/MediaBox \[0(\.0+)? 0(\.0+)? 419\.5\d* 595\.2\d*\]#');
});

it('renders the poster around the shop: accent colour, monogram without a logo, Avanti only in the footer, local fonts and embedded images only', function () {
    // The Blade view only (dompdf is exercised above): every image must be a data URI.
    $this->shop->forceFill(['accent_color' => '#1E3A5F', 'city' => 'Milano', 'name' => 'Barberia del Naviglio'])->save();
    $data = [...app(ShopQrCode::class)->posterData($this->shop), 'qr' => 'data:image/png;base64,QR', 'logo' => null, 'avantiLogo' => 'data:image/png;base64,AVANTI'];

    $html = view('pdf.qr-poster', $data)->render();

    expect($html)->toContain('Barberia del Naviglio')
        ->toContain('>BN<')
        ->toContain('background: #1E3A5F')
        ->toContain('Milano')
        ->toContain(__('settings.qr.poster_cta'))
        ->toContain(__('settings.qr.poster_powered'))
        ->toContain(PublicUrl::for($this->shop))
        ->toContain('src="data:image/png;base64,AVANTI"')
        ->toContain(resource_path('fonts/poster').'/DMSerifDisplay-Regular.ttf')
        ->not->toMatch('/src="(?!data:)/')
        ->and(strpos($html, 'Barberia del Naviglio'))->toBeLessThan(strpos($html, 'AVANTI'));
});

it('falls back to the Avanti colour when the shop accent is not readable on white text', function () {
    $this->shop->forceFill(['accent_color' => '#FFFF00'])->save();

    expect(app(ShopQrCode::class)->posterData($this->shop)['accent'])->toBe(AccentColor::FALLBACK);
});

it('returns 404 for unknown formats', function () {
    $this->actingAs($this->owner)->get(route('shop.qr.index', $this->shop).'/gif')->assertNotFound();
});

it('denies QR downloads to non-members', function () {
    $outsider = ShopMember::factory()->owner()->create()->user;

    $this->actingAs($outsider)->get(route('shop.qr.download', [$this->shop, 'png']))->assertNotFound();
});
