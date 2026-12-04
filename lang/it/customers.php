<?php

declare(strict_types=1);

// Shop-side customers (CRM-lite): /gestione/{shop}/clienti.
return [
    'fields' => [
        'first_name' => 'nome',
        'last_name' => 'cognome',
        'email' => 'email',
        'phone' => 'telefono',
        'notes' => 'note',
    ],

    'labels' => [
        'first_name' => 'Nome',
        'last_name' => 'Cognome',
        'email' => 'Email',
        'phone' => 'Telefono',
    ],

    'validation' => [
        'contact_required' => 'Inserisci almeno un numero di telefono o un indirizzo email.',
        'phone_invalid' => 'Il numero di telefono non è valido.',
    ],

    'index' => [
        'title' => 'Clienti',
        'intro' => 'Le persone che hanno prenotato online o che sono state aggiunte a mano.',
        'add' => 'Nuovo cliente',
        'search' => 'Cerca cliente',
        'search_placeholder' => 'Nome, telefono o email',
        'empty' => 'Non ci sono ancora clienti.',
        'no_results' => 'Nessun cliente corrisponde alla ricerca.',
        'empty_hint' => 'I clienti vengono aggiunti automaticamente quando prenotano online.',
        'no_results_hint' => 'Controlla il nome, il telefono o l\'email.',
        'clear_search' => 'Cancella la ricerca',
        'caption' => 'Elenco clienti',
        'count' => '{1} :count cliente|[2,*] :count clienti',
        'page' => 'Pagina :current di :last',
        'columns' => [
            'name' => 'Cliente',
            'contact' => 'Contatti',
            'last_visit' => 'Ultima visita',
            'visits' => 'Visite',
            'no_shows' => 'Assenze',
        ],
        'never' => 'Mai',
    ],

    'create' => [
        'title' => 'Nuovo cliente',
        'intro' => 'Aggiungi un cliente senza account Avanti, ad esempio chi prenota per telefono.',
        'contact_hint' => 'Serve almeno un telefono o un’email.',
        'submit' => 'Aggiungi cliente',
        'cancel' => 'Annulla',
    ],

    'show' => [
        'back' => 'Tutti i clienti',
        'guest' => 'Senza account',
        'registered' => 'Con account Avanti',
        'contact' => 'Contatti',
        'registered_hint' => 'I dati di contatto sono gestiti dal cliente nel suo account.',
        'edit_contact' => 'Modifica contatti',
        'save_contact' => 'Salva',
        'cancel' => 'Annulla',
        'no_shows' => 'Assenze',
        'visits' => 'Visite completate',
        'not_provided' => 'Non indicato',
    ],

    'notes' => [
        'title' => 'Note private',
        'hint' => 'Visibili solo allo staff, mai al cliente. Annota solo ciò che serve per il servizio (es. preferenze) e mai dati non necessari.',
        'health_warning' => 'Non inserire informazioni sanitarie o cliniche.',
        'empty' => 'Nessuna nota.',
        'save' => 'Salva note',
        'read_only' => 'Le note possono essere modificate solo con il permesso «Modificare le note dei clienti».',
    ],

    'history' => [
        'upcoming' => 'Prossimi appuntamenti',
        'past' => 'Storico',
        'no_upcoming' => 'Nessun appuntamento in programma.',
        'no_past' => 'Nessun appuntamento passato.',
        'limited' => 'Sono mostrati solo i tuoi appuntamenti con questo cliente.',
        'with' => 'con :name',
        'price_on_request' => 'Prezzo su richiesta',
    ],

    'toast' => [
        'created' => 'Cliente aggiunto: :name.',
        'contact_saved' => 'Contatti aggiornati.',
        'notes_saved' => 'Note salvate.',
    ],
];
