<?php

declare(strict_types=1);

use App\Domain\Feedback\TrailRedactor;

beforeEach(function () {
    $this->redactor = new TrailRedactor(['reimposta-password/{token}', 'email/verifica/{id}/{hash}', 'invito/{member}/{token}']);
});

it('masks sensitive query parameters and keeps the others', function () {
    expect($this->redactor->redact('/cerca?q=barbiere&token=abc&user_email=a%40b.it&page=2&Signature=x&new_password=p&hashed=1'))
        ->toBe('/cerca?q=barbiere&token=…&user_email=…&page=2&Signature=…&new_password=…&hashed=…');
});

it('masks route parameters named token or hash', function () {
    expect($this->redactor->redact('/reimposta-password/s3cr3t?email=a@b.it'))->toBe('/reimposta-password/…?email=…')
        ->and($this->redactor->redact('/email/verifica/12/abcdef?expires=1&signature=zz'))->toBe('/email/verifica/12/…?expires=1&signature=…')
        ->and($this->redactor->redact('/invito/7/tok'))->toBe('/invito/7/…')
        ->and($this->redactor->redact('/invito/7'))->toBe('/invito/7')
        ->and($this->redactor->redact('/s/barberia#recensioni'))->toBe('/s/barberia');
});

it('builds the templates from the routes', function () {
    $templates = TrailRedactor::fromRoutes(app('router')->getRoutes())->templates();

    expect($templates)->toContain('reimposta-password/{token}', 'email/verifica/{id}/{hash}', 'invito/{member}/{token}')
        ->and($templates)->not->toContain('cerca');
});

it('accepts only same-origin paths from the browser', function () {
    $r = $this->redactor;

    expect($r->sameOriginPath('https://avanti.test/cerca?q=x&token=1#top', 'avanti.test'))->toBe('/cerca?q=x&token=…')
        ->and($r->sameOriginPath('/gestione/barberia/calendario', 'avanti.test'))->toBe('/gestione/barberia/calendario')
        ->and($r->sameOriginPath('https://evil.example/cerca', 'avanti.test'))->toBeNull()
        ->and($r->sameOriginPath('//evil.example/cerca', 'avanti.test'))->toBeNull()
        ->and($r->sameOriginPath('javascript:alert(1)', 'avanti.test'))->toBeNull()
        ->and($r->sameOriginPath('cerca', 'avanti.test'))->toBeNull()
        ->and($r->sameOriginPath('', 'avanti.test'))->toBeNull()
        ->and($r->sameOriginPath(['/x'], 'avanti.test'))->toBeNull()
        ->and(mb_strlen((string) $r->sameOriginPath('/'.str_repeat('a', 5000), 'avanti.test')))->toBe(TrailRedactor::MAX_URL);
});
