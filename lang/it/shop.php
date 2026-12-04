<?php

declare(strict_types=1);

return [
    'dashboard' => [
        'title' => 'Panoramica',
        'welcome' => 'Ciao :name, da qui gestisci la tua attività.',
        'new_appointment' => 'Nuovo appuntamento',
        'today' => [
            'title' => 'Oggi, :date',
            'empty' => 'Nessun appuntamento per oggi.',
            'empty_hint' => 'Le prenotazioni online e quelle inserite a mano compariranno qui.',
            'open_calendar' => 'Apri il calendario',
            'with' => 'con :name',
            'more' => '{1} E un altro appuntamento oggi.|[2,*] E altri :count appuntamenti oggi.',
            'see_all' => 'Vedi tutti nel calendario (:count)',
        ],
        'next' => [
            'title' => 'Prossimo appuntamento',
            'empty' => 'Nessun appuntamento in programma.',
            'empty_hint' => 'Condividi la pagina pubblica per ricevere le prime prenotazioni.',
            'at' => ':date alle :time',
        ],
        'week' => [
            'title' => 'Questa settimana',
            'range' => 'Dal :from al :to',
            'booked' => 'Appuntamenti',
            'pending' => 'Da confermare',
            'cancelled' => 'Annullati',
            'no_show' => 'Assenze',
        ],
        'deleted_customer' => 'Cliente eliminato',
    ],
    'errors' => [
        'suspended' => 'Questa attività è stata sospesa. Per informazioni contatta l’assistenza di Avanti.',
        'account_blocked' => 'Il tuo account è stato bloccato. Per informazioni contatta l’assistenza di Avanti.',
    ],
    'impersonation' => [
        'banner' => 'Stai operando come amministratore su :shop',
        'stop' => 'Termina',
    ],

    // Account menu of the shop area (x-account-switcher, App\Domain\Account\AccountArea).
    'switcher' => [
        'manage_or_book' => 'Cambia area',
        'go_to' => 'Vai a',
        'customer_area' => 'Area clienti',
        'customer_area_hint' => 'Cerca, prenota e i tuoi appuntamenti',
        'current' => 'Ora qui',
        'logo' => 'Avanti, vai alla panoramica del negozio',
    ],
];
