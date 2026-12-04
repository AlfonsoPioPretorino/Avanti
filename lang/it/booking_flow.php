<?php

declare(strict_types=1);

// Customer booking wizard `/prenota/{shop}` (docs/01-PRODUCT-SPEC.md §4.4). Customers: "tu".
return [
    'title' => 'Prenota da :shop',
    'heading' => 'Prenota il tuo appuntamento',
    'change' => 'Cambia',

    'nav' => [
        'back_to_service' => 'Indietro: scegli il servizio',
        'back_to_staff' => 'Indietro: scegli con chi',
    ],
    'duration' => ':minutes min',
    'price_on_request' => 'Prezzo su richiesta',
    'restored' => 'Ecco la prenotazione che stavi facendo: controlla e conferma.',

    'steps' => [
        'label' => 'Passaggi della prenotazione',
        'position' => 'Passaggio :n di :total –',
        'service' => 'Servizio',
        'staff' => 'Con chi',
        'slot' => 'Giorno e ora',
        'review' => 'Conferma',
        'announce' => 'Passaggio :n di :total: :step',
    ],

    'service' => [
        'title' => 'Scegli il servizio',
        'other' => 'Altri servizi',
        'none' => 'Al momento non ci sono servizi prenotabili online.',
        'none_title' => 'Nessun servizio prenotabile',
        'none_action' => 'Torna alla pagina del negozio',
    ],

    'staff' => [
        'title' => 'Con chi vuoi prenotare?',
        'anyone' => 'Chiunque',
        'anyone_hint' => 'Il primo disponibile all’orario che scegli',
        'none' => 'Al momento nessuno è disponibile online per questo servizio. Prova un altro servizio o contatta il negozio.',
        'none_title' => 'Nessuno disponibile',
        'none_action' => 'Scegli un altro servizio',
    ],

    'slot' => [
        'title' => 'Scegli giorno e ora',
    ],

    'picker' => [
        'choose_day' => 'Giorno',
        'previous_days' => 'Giorni precedenti',
        'next_days' => 'Giorni successivi',
        'day_full' => 'nessun orario libero',
        'day_full_short' => 'pieno',
        'no_days' => 'Nessun orario libero in questi giorni: prova i giorni successivi.',
        'no_slots' => 'Nessun orario libero in questo giorno. Scegli un altro giorno.',
        'no_slots_title' => 'Nessun orario disponibile',
        'try_day' => 'Prova :day',
        'try_next_days' => 'Vedi i giorni successivi',
    ],

    'slots' => [
        'ambiguous' => ':time :zone',
        'summer_time' => '(ora legale)',
        'standard_time' => '(ora solare)',
        'aria' => 'Prenota :date alle :time',
    ],

    'review' => [
        'title' => 'Controlla e conferma',
        'service' => 'Servizio',
        'staff' => 'Con',
        'when' => 'Quando',
        'at' => 'alle :time',
        'duration' => 'Durata',
        'price' => 'Prezzo',
        'policy' => '{1} Puoi annullare o spostare l’appuntamento online fino a :hours ora prima dell’inizio.|[2,*] Puoi annullare o spostare l’appuntamento online fino a :hours ore prima dell’inizio.',
        'policy_none' => 'Puoi annullare o spostare l’appuntamento online fino all’inizio.',
        'note' => 'Nota per il negozio',
        'optional' => 'facoltativa',
        'note_placeholder' => 'Ad esempio: preferenze o richieste particolari',
        'health_warning' => 'Non inserire informazioni sanitarie o cliniche',
        'guest_hint' => 'Per confermare ti chiederemo di accedere o di creare un account: la tua scelta resta salvata.',
        'back' => 'Cambia orario',
        'confirm' => 'Conferma prenotazione',
    ],

    'auth' => [
        'login_required' => 'Accedi o registrati per confermare la prenotazione di :when alle :time: abbiamo tenuto da parte la tua scelta.',
        'verify_required' => 'Conferma il tuo indirizzo email per completare la prenotazione: poi ti riportiamo al riepilogo.',
    ],

    'done' => [
        'title' => 'Prenotazione inviata',
        'confirmed_heading' => 'Tutto fatto!',
        'confirmed_text' => 'Ti aspettiamo :when alle :time.',
        'pending_heading' => 'Richiesta inviata',
        'pending_text' => 'La tua prenotazione è in attesa di conferma da parte di :shop. Ti avviseremo appena verrà confermata.',
    ],

    'errors' => [
        'slot_taken' => 'Questo orario è appena stato prenotato. Scegline un altro 👇',
        'service_unavailable' => 'Questo servizio non è più prenotabile online. Scegline un altro.',
        'member_unavailable' => 'Questa persona non è più prenotabile online per il servizio scelto. Scegli di nuovo.',
        'too_many_attempts' => 'Hai fatto troppi tentativi di prenotazione. Riprova tra un po’.',
    ],
];
