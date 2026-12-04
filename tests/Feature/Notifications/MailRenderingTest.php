<?php

declare(strict_types=1);

use App\Actions\Booking\CreateAppointment;
use App\Enums\AppointmentSource;
use App\Enums\NotificationAudience;
use App\Notifications\Appointments\AppointmentConfirmed;
use App\Support\MailText;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BookingWorld as W;

/*
 * Text typed by customers (note, name) and shops (shop name) must never turn into links, images or
 * headings in e-mails sent from the Avanti domain, in the HTML part nor in the plain-text part.
 */

afterEach(fn () => CarbonImmutable::setTestNow());

it('renders user-supplied text literally, never as Markdown', function () {
    Notification::fake();
    $w = W::create();
    $w->shop->forceFill(['name' => 'Bottega [clicca](https://evil.example/shop)'])->save();
    $w->user->forceFill(['first_name' => '# Mario', 'last_name' => '**Rossi**'])->save();

    $appointment = app(CreateAppointment::class)->handle(
        $w->service, $w->customer, W::at('10:00'), $w->anna, AppointmentSource::Online, $w->user,
        "[Conferma il pagamento](https://evil.example/login)\n\n![](https://tracker.example/p.gif) <b>ciao</b> & co_sì",
    );

    $mail = (new AppointmentConfirmed($appointment, NotificationAudience::Shop))->toMail($w->anna->user);
    $html = (string) $mail->render();
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($html)->not->toContain('evil.example/login"')
        ->not->toContain('href="https://evil.example')
        ->not->toContain('<img src="https://tracker')
        ->not->toContain('<b>ciao</b>')
        ->not->toContain('<h1># Mario')
        ->not->toContain('<strong>Rossi</strong>')
        ->toContain('[Conferma il pagamento](https://evil.example/login)')
        ->toContain('&lt;b&gt;ciao&lt;/b&gt; &amp; co_sì');

    expect($text)->toContain('[Conferma il pagamento](https://evil.example/login) ![](https://tracker.example/p.gif) <b>ciao</b> & co_sì')
        ->toContain('**Rossi**');
});

it('escapes every Markdown and HTML character in one pass', function () {
    expect((string) MailText::inline("a'b\n# [x](y) & <i>"))
        ->toBe('a&#39;b &#35; &#91;x&#93;&#40;y&#41; &#38; &#60;i&#62;');
});
