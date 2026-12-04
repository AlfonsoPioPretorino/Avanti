<?php

declare(strict_types=1);

return [
    'title' => 'Cerca',
    'meta_description' => 'Cerca barbieri, parrucchieri, centri estetici e studi vicino a te e prenota online in pochi secondi.',
    'heading' => 'Trova il tuo prossimo appuntamento',
    'intro' => 'Cerca per nome, servizio o città.',
    'form_label' => 'Cerca un’attività',

    'fields' => [
        'q' => 'Cosa cerchi?',
        'q_placeholder' => 'Es. taglio, barba, manicure…',
        'city' => 'Città',
        'city_placeholder' => 'Es. Milano',
        'category' => 'Categoria',
        'category_any' => 'Tutte le categorie',
    ],

    'submit' => 'Cerca',
    'clear' => 'Azzera filtri',
    'results_count' => '{0} Nessun risultato|{1} 1 risultato|[2,*] :count risultati',

    'empty' => [
        'title' => 'Nessuna attività trovata',
        'text' => 'Prova a cambiare parole, città o categoria. Nuove attività arrivano ogni settimana!',
        'clear' => 'Mostra tutte le attività',
    ],

    'next_slot' => [
        'label' => 'Primo posto libero:',
        'today' => 'oggi alle :time',
        'tomorrow' => 'domani alle :time',
        'on' => ':day alle :time',
        'none' => 'Nessuna disponibilità nei prossimi 7 giorni',
    ],

    'pagination' => [
        'label' => 'Pagine dei risultati',
        'page' => 'Pagina :current di :last',
    ],

    'category_page' => [
        'title' => ':category vicino a te',
        'heading' => ':category',
        'intro' => 'Scegli tra le attività della categoria :category e prenota online.',
        'description' => 'Trova :category vicino a te e prenota online con Avanti, senza telefonate.',
    ],
];
