<?php

declare(strict_types=1);

// Customer area "I miei appuntamenti" (docs/01-PRODUCT-SPEC.md §4.5). Customers: "tu".
return [
    'nav' => 'I miei appuntamenti',
    'shop_unavailable' => 'Negozio non più disponibile',
    'rescheduled' => 'Appuntamento spostato.',
    'cancelled' => 'Appuntamento annullato.',

    'index' => [
        'title' => 'I miei appuntamenti',
        'intro' => 'Tutte le tue prenotazioni, in tutti i negozi.',
        'upcoming' => 'Prossimi',
        'history' => 'Passati e annullati',
        'no_upcoming' => 'Non hai appuntamenti in programma.',
        'no_history' => 'Ancora nessun appuntamento passato.',
        'no_upcoming_hint' => 'Trova il tuo prossimo appuntamento: bastano pochi tocchi.',
        'no_upcoming_action' => 'Cerca un\'attività',
        'no_history_hint' => 'Qui troverai gli appuntamenti passati e quelli annullati.',
    ],

    'show' => [
        'title' => 'Il tuo appuntamento',
        'back' => 'I miei appuntamenti',
        'contact_shop' => 'Per modifiche contatta il negozio.',
        'change_until' => 'Puoi spostare o annullare online fino al :date.',
        'pending_cancel_until_start' => 'Il negozio non ha ancora confermato: puoi annullare la richiesta fino all’orario dell’appuntamento.',
    ],

    'fields' => [
        'shop' => 'Negozio',
        'address' => 'Indirizzo',
        'phone' => 'Telefono',
        'service' => 'Servizio',
        'staff' => 'Con',
        'when' => 'Quando',
        'duration' => 'Durata',
        'status' => 'Stato',
        'price' => 'Prezzo',
        'note' => 'La tua nota',
        'cancellation_reason' => 'Motivo dell’annullamento',
    ],

    'actions' => [
        'add_to_calendar' => 'Aggiungi al calendario',
        'my_appointments' => 'Vai ai miei appuntamenti',
        'reschedule' => 'Sposta',
        'cancel' => 'Annulla appuntamento',
        'cancel_request' => 'Annulla richiesta',
    ],

    'reschedule' => [
        'title' => 'Scegli il nuovo orario',
        'with' => 'Con',
        'keep' => 'Lascia com’è',
        'confirm' => 'Sposta a :when alle :time',
    ],

    'cancel' => [
        'title' => 'Annullare l’appuntamento?',
        'title_request' => 'Annullare la richiesta?',
        'text' => 'Stai annullando l’appuntamento del :when. L’orario tornerà disponibile per altri.',
        'text_request' => 'Stai annullando la richiesta di prenotazione del :when. Il negozio verrà avvisato e l’orario tornerà disponibile.',
        'reason' => 'Motivo',
        'keep' => 'No, tienilo',
        'confirm' => 'Sì, annulla',
    ],

    'ics' => [
        'summary' => ':service — :shop',
        'staff' => 'Con: :name',
        'phone' => 'Telefono del negozio: :phone',
        'manage' => 'Gestisci la prenotazione: :url',
    ],
];
