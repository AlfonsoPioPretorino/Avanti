<?php

declare(strict_types=1);

/*
 * Pilot feedback widget (docs/10-PILOT-FEEDBACK.md §3–6). Customers and shops: "tu".
 */
return [
    'fab' => 'Segnala un problema',

    // First visit: spotlight on the button (shown once per browser).
    'intro' => [
        'eyebrow' => 'Fase di prova',
        'title' => 'Ci aiuti a migliorare Avanti?',
        'text' => 'Se qualcosa non funziona o non è chiaro, tocca questo pulsante e raccontacelo. Possiamo allegare le ultime pagine che hai aperto e i pulsanti che hai premuto (mai quello che scrivi), così capiamo subito cosa è successo.',
        'report_now' => 'Segnala ora',
        'ok' => 'Ho capito',
    ],

    'modal' => [
        'title' => 'Segnala un problema',
        'intro' => 'Qualcosa non funziona o non è chiaro? Raccontacelo: ci aiuti a migliorare Avanti.',
    ],

    'form' => [
        'type' => 'Di cosa si tratta?',
        'description' => 'Cosa è successo?',
        'description_placeholder' => 'Ad esempio: ho premuto "Conferma" ma non è successo niente.',
        'description_hint' => 'Non inserire dati sanitari o password.',
        'name' => 'Il tuo nome',
        'email' => 'La tua email',
        'email_hint' => 'Facoltativa: lasciala se vuoi che ti ricontattiamo.',
        'account' => 'Invii la segnalazione come :name (:email).',
        'screenshot' => 'Screenshot',
        'screenshot_hint' => 'Facoltativo: un\'immagine JPG, PNG o WebP fino a 5 MB.',
        'screenshot_remove' => 'Rimuovi lo screenshot',
        'screenshot_uploading' => 'Caricamento dello screenshot…',
        'include_trail' => 'Allega le ultime azioni (consigliato)',
        'include_trail_hint' => 'Le pagine che hai aperto e i pulsanti che hai premuto, senza testi né valori inseriti. Ci aiutano a capire cosa è successo.',
        'submit' => 'Invia',
        'cancel' => 'Annulla',
    ],

    'preview' => [
        'toggle' => 'Cosa viene inviato?',
        'intro' => 'Oltre a quello che scrivi, inviamo questi dati:',
        'context' => 'Contesto',
        'page' => 'Pagina',
        'screen' => 'Dimensioni dello schermo',
        'language' => 'Lingua del browser',
        'browser' => 'Browser e sistema operativo',
        'account' => 'Il tuo account e il tuo ruolo',
        'server' => 'Ultime richieste al server',
        'browser_trail' => 'Ultime azioni nel browser',
        'empty' => 'Nessuna azione registrata.',
        'loading' => 'Caricamento…',
        'off' => 'Hai scelto di non allegare le ultime azioni.',
        'times' => '×:n',
        'event' => [
            'view' => 'Pagina aperta',
            'click' => 'Clic',
            'error' => 'Errore',
            'http' => 'Richiesta non riuscita',
            'network' => 'rete',
        ],
    ],

    'sent' => 'Grazie! Abbiamo ricevuto la tua segnalazione.',

    'errors' => [
        'too_many' => '{1} Hai inviato troppe segnalazioni. Riprova tra un minuto.|[2,*] Hai inviato troppe segnalazioni. Riprova tra :minutes minuti.',
    ],

    'attributes' => [
        'type' => 'tipo',
        'description' => 'descrizione',
        'name' => 'nome',
        'email' => 'email',
        'screenshot' => 'screenshot',
        'include_trail' => 'ultime azioni',
    ],
];
