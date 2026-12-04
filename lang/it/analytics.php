<?php

declare(strict_types=1);

// "Statistiche" page (App\Livewire\Shop\Analytics\AnalyticsPage), owner only.
return [
    'title' => 'Statistiche',
    'intro' => 'I clienti più affezionati, quelli che non vedi da un po’, i giorni e i servizi più richiesti.',
    'range' => 'Dal :from al :to',
    'range_member' => 'Dal :from al :to · :member',
    'dashboard_link' => 'Vedi le statistiche dei clienti',
    'cache_note' => 'I dati si aggiornano ogni 10 minuti. Contano solo gli appuntamenti completati.',

    'period' => [
        'label' => 'Periodo',
        'last_30' => 'Ultimi 30 giorni',
        'last_90' => 'Ultimi 90 giorni',
        'last_365' => 'Ultimi 12 mesi',
        'custom' => 'Personalizzato',
        'from' => 'Dal',
        'to' => 'Al',
        'errors' => [
            'invalid' => 'Inserisci due date valide.',
            'order' => 'La data di inizio deve essere prima della data di fine.',
            'future' => 'Il periodo non può finire dopo oggi.',
            'too_long' => 'Il periodo può durare al massimo :days giorni.',
        ],
        'fallback' => 'Intanto vedi gli ultimi 30 giorni.',
    ],

    'member' => [
        'label' => 'Collaboratore',
        'all' => 'Tutto lo staff',
        'inactive' => ':name (non attivo)',
    ],

    'kpi' => [
        'visits' => 'Visite',
        'visits_hint' => 'Appuntamenti completati',
        'revenue' => 'Incasso',
        'revenue_hint' => 'Prezzi IVA inclusa',
        'unpriced_hint' => '{1} :count visita con prezzo su richiesta non conteggiata|[2,*] :count visite con prezzo su richiesta non conteggiate',
        'average_ticket' => 'Scontrino medio',
        'customers' => 'Clienti',
        'new_returning' => ':new nuovi · :returning abituali',
        'frequency' => 'Frequenza',
        'visits_per_customer' => ':value visite per cliente',
        'interval' => '{1} in media ogni giorno|[2,*] in media ogni :days giorni',
        'interval_none' => 'Nessun cliente è tornato più volte nel periodo',
        'no_show_rate' => 'Mancate presentazioni',
        'no_show_detail' => '{0} nessuna su :total appuntamenti|{1} :count su :total appuntamenti|[2,*] :count su :total appuntamenti',
        'not_available' => '—',
    ],

    'empty' => [
        'title' => 'Nessuna visita in questo periodo',
        'hint' => 'Le statistiche si basano sugli appuntamenti completati. Prova un periodo più lungo, oppure segna come completati gli appuntamenti passati dal calendario.',
        'member_hint' => 'Questo collaboratore non ha visite completate nel periodo. Prova un periodo più lungo o tutto lo staff.',
        'calendar' => 'Apri il calendario',
    ],

    'top' => [
        'by_visits' => 'Clienti più fedeli',
        'by_visits_hint' => 'Per numero di visite nel periodo.',
        'by_value' => 'Clienti di maggior valore',
        'by_value_hint' => 'Per importo speso nel periodo.',
        'customer' => 'Cliente',
        'visits' => 'Visite',
        'spent' => 'Speso',
        'last_visit' => 'Ultima visita',
        'deleted' => 'Cliente eliminato',
        'empty' => 'Nessun cliente nel periodo.',
    ],

    'busiest' => [
        'title' => 'Giorni e orari più richiesti',
        'hint' => 'Visite per giorno della settimana e ora di inizio (ora italiana).',
        'days' => 'Per giorno',
        'hours' => 'Per ora di inizio',
        'hour_label' => 'ore :hour',
        'bar_label' => ':label: :count visite',
        'empty' => 'Ancora nessuna visita da mostrare.',
    ],

    'services' => [
        'title' => 'Servizi più richiesti',
        'hint' => 'Per numero di visite nel periodo.',
        'service' => 'Servizio',
        'visits' => 'Visite',
        'revenue' => 'Incasso',
        'empty' => 'Nessun servizio svolto nel periodo.',
    ],

    'lapsed' => [
        'title' => 'Clienti da richiamare',
        'hint' => 'Clienti che non vengono da più di :days giorni e non hanno appuntamenti in programma, dai più importanti. Non dipende dal periodo né dal collaboratore scelti.',
        'threshold' => 'Non vengono da',
        'threshold_option' => 'più di :days giorni',
        'total' => '{1} :count cliente|[2,*] :count clienti',
        'more' => 'Vengono mostrati i primi :shown.',
        'open' => 'Apri la scheda di :name',
        'empty' => 'Nessun cliente da richiamare',
        'empty_hint' => 'Tutti i clienti sono passati negli ultimi :days giorni o hanno già un appuntamento.',
    ],
];
