<?php

declare(strict_types=1);

return [
    'price_on_request' => 'Prezzo su richiesta',
    'vat_option' => 'IVA :rate%',

    'fields' => [
        'name' => 'Nome del servizio',
        'description' => 'Descrizione',
        'category' => 'Categoria',
        'category_name' => 'nome della categoria',
        'duration' => 'Durata (minuti)',
        'buffer_before' => 'Pausa prima (minuti)',
        'buffer_after' => 'Pausa dopo (minuti)',
        'price' => 'Prezzo (€, IVA inclusa)',
        'vat_rate' => 'Aliquota IVA',
        'is_active' => 'Servizio attivo',
        'staff' => 'Chi esegue il servizio',
    ],

    'index' => [
        'title' => 'Servizi',
        'intro' => 'I servizi che i clienti possono prenotare, raggruppati per categoria.',
        'add' => 'Aggiungi un servizio',
        'empty' => 'Non ci sono ancora servizi. Aggiungi il primo per iniziare a ricevere prenotazioni.',
        'empty_title' => 'Nessun servizio',
        'category_empty' => 'Nessun servizio in questa categoria.',
        'inactive' => 'Non attivo',
        'duration' => ':minutes min',
        'staff_count' => '{0} Nessun collaboratore|{1} 1 collaboratore|[2,*] :count collaboratori',
    ],

    'categories' => [
        'new_label' => 'Nuova categoria',
        'new_placeholder' => 'Es. Taglio, Colore, Trattamenti',
        'add' => 'Aggiungi categoria',
        'rename' => 'Rinomina',
        'rename_label' => 'Nome della categoria',
        'delete' => 'Elimina categoria',
        'delete_confirm' => 'Eliminare la categoria «:name»? I suoi servizi non verranno eliminati: resteranno senza categoria.',
        'uncategorised' => 'Senza categoria',
        'created' => 'Categoria aggiunta.',
        'updated' => 'Categoria rinominata.',
        'deleted' => 'Categoria eliminata. I suoi servizi ora sono senza categoria.',
    ],

    'form' => [
        'create_title' => 'Nuovo servizio',
        'edit_title' => 'Modifica servizio',
        'back' => 'Torna ai servizi',
        'time_section' => 'Durata',
        'minutes_hint' => 'Multipli di 5 minuti.',
        'buffer_help' => 'Le pause prima e dopo bloccano il calendario (preparazione, pulizia) ma non sono visibili al cliente.',
        'price_section' => 'Prezzo',
        'price_placeholder' => 'Es. 25,00',
        'price_hint' => 'Lasciare vuoto per mostrare «Prezzo su richiesta».',
        'no_staff' => 'Nessun collaboratore prenotabile. Aggiungere lo staff dalla sezione Staff.',
        'active_help' => 'I servizi non attivi restano salvati ma non sono prenotabili.',
        'delete_confirm' => 'Eliminare il servizio «:name»? Gli appuntamenti già presi non verranno modificati.',
    ],

    'actions' => [
        'save' => 'Salva',
        'cancel' => 'Annulla',
        'edit' => 'Modifica',
        'delete' => 'Elimina',
        'activate' => 'Attiva',
        'deactivate' => 'Disattiva',
        'move_up_named' => 'Sposta «:name» più in alto',
        'move_down_named' => 'Sposta «:name» più in basso',
    ],

    'toast' => [
        'created' => 'Servizio creato.',
        'updated' => 'Servizio aggiornato.',
        'deleted' => 'Servizio eliminato.',
        'activated' => 'Servizio attivato.',
        'deactivated' => 'Servizio disattivato.',
    ],

    'validation' => [
        'price_format' => 'Inserire un prezzo valido, ad esempio 25 oppure 25,50.',
        'price_max' => 'Il prezzo non può superare :max.',
        'staff_invalid' => 'Alcuni collaboratori selezionati non sono disponibili. Aggiornare la pagina e riprovare.',
        'category_exists' => 'Esiste già una categoria con questo nome.',
    ],
];
