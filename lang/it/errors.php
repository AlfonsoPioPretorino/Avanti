<?php

declare(strict_types=1);

/*
| Error pages (resources/views/errors). Customers are the main audience: informal "tu".
*/
return [
    'code' => 'Errore :code',
    'logo_home' => 'Avanti, vai alla home',

    'actions' => [
        'home' => 'Torna alla home',
        'back' => 'Torna indietro',
        'search' => 'Cerca un’attività',
        'reload' => 'Ricarica la pagina',
        'search_label' => 'Cosa stai cercando?',
        'search_placeholder' => 'Barbiere, centro estetico, fisioterapista…',
        'search_submit' => 'Cerca',
    ],

    '403' => [
        'title' => 'Accesso non consentito',
        'message' => 'Non hai i permessi per vedere questa pagina. Se pensi che sia un errore, prova ad accedere con un altro account.',
    ],
    '404' => [
        'title' => 'Pagina non trovata',
        'message' => 'La pagina che cerchi non esiste o è stata spostata. Controlla l’indirizzo oppure cerca l’attività che ti interessa.',
    ],
    '419' => [
        'title' => 'Sessione scaduta',
        'message' => 'La pagina è rimasta aperta troppo a lungo. Ricaricala e riprova: i dati inseriti potrebbero essere da reinserire.',
    ],
    '429' => [
        'title' => 'Troppe richieste',
        'message' => 'Hai fatto troppi tentativi in poco tempo. Aspetta qualche minuto e riprova.',
        'retry' => 'Puoi riprovare tra circa :minutes minuti.',
        'retry_one' => 'Puoi riprovare tra circa un minuto.',
    ],
    '500' => [
        'title' => 'Qualcosa è andato storto',
        'message' => 'Si è verificato un errore imprevisto. Ci stiamo già lavorando: riprova tra qualche minuto.',
    ],
    '503' => [
        'title' => 'Torniamo subito',
        'message' => 'Stiamo facendo un po’ di manutenzione per migliorare Avanti. Riprova tra qualche minuto.',
    ],
];
