<?php

declare(strict_types=1);

it('renders a button by default', function () {
    $this->blade('<x-ui.button>Ok</x-ui.button>')
        ->assertSee('<button type="button"', false)
        ->assertSee('bg-accent', false);
});

it('renders an anchor when href is given', function () {
    $view = $this->blade('<x-ui.button href="/prenota" variant="secondary">Vai</x-ui.button>');

    $view->assertSee('<a', false)
        ->assertSee('href="/prenota"', false)
        ->assertDontSee('<button', false)
        ->assertSee('ring-stone-300', false);
});

it('disables a loading button and announces it', function () {
    $this->blade('<x-ui.button :loading="true">Salva</x-ui.button>')
        ->assertSee('disabled', false)
        ->assertSee('aria-busy="true"', false)
        ->assertSee(__('ui.loading'));
});

it('shows the input error from the errors bag', function () {
    $view = $this->withViewErrors(['email' => 'Email non valida'])
        ->blade('<x-ui.input name="email" label="Email" hint="Aiuto" required />');

    $view->assertSee('Email non valida')
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('aria-describedby="field-email-hint field-email-error"', false)
        ->assertSee('for="field-email"', false)
        ->assertSee('required', false)
        ->assertSee(__('ui.required'));
});

it('maps array input names to dotted error keys', function () {
    $this->withViewErrors(['items.0' => 'Errore riga'])
        ->blade('<x-ui.input name="items[0]" />')
        ->assertSee('Errore riga');
});

it('renders select options from an array and marks the selected one', function () {
    $this->withViewErrors(['service' => 'Scegli un servizio'])
        ->blade('<x-ui.select name="service" label="Servizio" :options="[1 => \'Taglio\', 2 => \'Barba\']" selected="2" />')
        ->assertSee('<option value="2" selected>Barba</option>', false)
        ->assertSee('Scegli un servizio');
});

it('colours badges by appointment status', function (string $status, string $class) {
    $this->blade('<x-ui.badge :status="$status" />', ['status' => $status])
        ->assertSee($class, false)
        ->assertSee(__('ui.status.'.$status));
})->with([
    ['pending', 'bg-amber-50'],
    ['confirmed', 'bg-brand-50'],
    ['completed', 'bg-emerald-50'],
    ['cancelled', 'line-through'],
    ['no_show', 'bg-red-50'],
]);

it('renders an accessible modal', function () {
    $this->blade('<x-ui.modal name="x" title="Titolo">Corpo</x-ui.modal>')
        ->assertSee('role="dialog"', false)
        ->assertSee('aria-modal="true"', false)
        ->assertSee('aria-labelledby="modal-x-title"', false)
        ->assertSee('aria-label="'.__('ui.close').'"', false);
});
