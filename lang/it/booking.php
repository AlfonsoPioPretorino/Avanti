<?php

declare(strict_types=1);

// Booking engine messages (shared by calendar, manual booking and, later, the customer wizard).
return [
    'conflicts' => [
        'past' => 'L’orario è già passato.',
        'lead_time' => 'Troppo vicino all’orario attuale per prenotare online.',
        'beyond_horizon' => 'Oltre il periodo prenotabile.',
        'closure' => 'Il negozio è chiuso in questa data.',
        'outside_opening_hours' => 'Fuori dall’orario di apertura.',
        'outside_working_hours' => 'Fuori dall’orario di lavoro del collaboratore.',
        'time_off' => 'Il collaboratore è assente.',
        'overlap' => 'Si sovrappone a un altro appuntamento.',
        'spans_midnight' => 'Un appuntamento non può superare la mezzanotte.',
    ],
    'errors' => [
        'slot_unavailable' => 'Questo orario non è più disponibile. Scegline un altro.',
        'too_many_future_bookings' => 'Hai già raggiunto il numero massimo di prenotazioni future in questo negozio.',
        'notice_period_passed' => 'Non è più possibile modificare o annullare online questo appuntamento. Contatta il negozio.',
        'invalid_transition' => 'Questa operazione non è consentita per lo stato attuale dell’appuntamento.',
        'not_started_yet' => 'L’appuntamento non è ancora iniziato.',
        'not_active' => 'L’appuntamento non è più attivo.',
        'unverified_customer' => 'Conferma il tuo indirizzo email per prenotare.',
        'staff_not_eligible' => 'Il collaboratore scelto non esegue questo servizio.',
        'wrong_shop' => 'Dati non validi per questo negozio.',
        'invalid_duration' => 'Durata non valida.',
        'service_unavailable' => 'Questo servizio non è più prenotabile.',
    ],
];
