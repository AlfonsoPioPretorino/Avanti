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
            'with' => 'con :name',
        ],
        'next' => [
            'title' => 'Prossimo appuntamento',
            'empty' => 'Nessun appuntamento in programma.',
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
];
