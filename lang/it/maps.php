<?php

declare(strict_types=1);

/*
| Maps, geocoding and "near me" search (config/geo.php, App\Domain\Geo).
*/
return [
    'location_source' => [
        'geocoded' => 'Calcolata dall’indirizzo',
        'manual' => 'Posizionata a mano',
    ],

    'distance' => [
        'km' => 'a :distance km',
        'm' => 'a :distance m',
    ],

    // Public shop page
    'shop' => [
        'title' => 'Dove siamo',
        'map_label' => 'Mappa con la posizione di :shop',
        'pin' => ':shop',
        'directions' => 'Indicazioni stradali',
        'open_osm' => 'Apri la mappa grande',
        'loading' => 'Caricamento della mappa…',
    ],

    // Shop settings → profile
    'settings' => [
        'title' => 'Posizione sulla mappa',
        'intro' => 'Ti mostriamo sulla mappa della tua pagina pubblica e nella ricerca “Vicino a me”. Calcoliamo la posizione dall’indirizzo; se non è precisa, clicca sulla mappa o trascina il segnaposto.',
        'map_label' => 'Mappa per posizionare la tua attività',
        'pin_label' => 'Posizione della tua attività',
        'status_geocoded' => 'Posizione calcolata dall’indirizzo. Se non è precisa, trascina il segnaposto e salva.',
        'status_manual' => 'Segnaposto posizionato da te: resta così finché non cambi l’indirizzo.',
        'status_pending' => 'Stiamo cercando il tuo indirizzo sulla mappa. Se tra qualche minuto non compare, clicca sulla mappa nel punto giusto e salva.',
        'status_no_address' => 'Aggiungi l’indirizzo qui sopra: lo useremo per mostrarti sulla mappa.',
        'save' => 'Salva posizione',
        'use_address' => 'Ricalcola dall’indirizzo',
        'saved' => 'Posizione salvata.',
        'recomputing' => 'Stiamo ricalcolando la posizione dall’indirizzo.',
        'invalid' => 'Posizione non valida: riprova cliccando sulla mappa.',
        'unsaved' => 'Hai spostato il segnaposto: ricordati di salvare.',
    ],

    // Public search "Vicino a me"
    'search' => [
        'near_me' => 'Vicino a me',
        'near_me_hint' => 'Usiamo la tua posizione solo per ordinare i risultati per distanza: non la salviamo.',
        'locating' => 'Ti stiamo localizzando…',
        'near_you' => 'Vicino a te',
        'stop' => 'Non usare più la mia posizione',
        'radius' => 'Distanza',
        'radius_option' => 'Entro :km km',
        'radius_city_only' => 'Solo in questa città',
        'around_city' => 'Dintorni di :city',
        'city_not_found' => 'Non abbiamo trovato “:city” sulla mappa: ti mostriamo solo le attività con questa città nell’indirizzo.',
        'denied' => 'Non hai dato il permesso di usare la posizione. Puoi scrivere una città e scegliere la distanza.',
        'unavailable' => 'Non riusciamo a trovare la tua posizione in questo momento. Puoi scrivere una città e scegliere la distanza.',
        'unsupported' => 'Il tuo browser non può condividere la posizione. Puoi scrivere una città e scegliere la distanza.',
        'invalid' => 'Posizione non valida.',
        'empty_near' => 'Nessuna attività entro :km km. Prova ad aumentare la distanza.',
    ],

    // Map of the search results (docs/08-MAP-SEARCH.md)
    'search_map' => [
        'view_label' => 'Come vuoi vedere i risultati',
        'list' => 'Lista',
        'map' => 'Mappa',
        'map_label' => 'Mappa dei risultati',
        'loading' => 'Caricamento della mappa…',
        'search_area' => 'Cerca in quest’area',
        'zoom_in' => 'Avvicina la mappa per cercare in quest’area',
        'in_area' => 'In quest’area della mappa',
        'clear_area' => 'Togli la zona della mappa',
        'empty_area' => 'Nessuna attività in quest’area. Sposta la mappa o allontana lo zoom.',
        'capped' => 'Ci sono altri risultati: avvicina la mappa per vederli tutti.',
        'no_pins' => 'Nessuno di questi risultati ha ancora una posizione sulla mappa.',
        'limited' => 'Hai fatto molte ricerche sulla mappa: riprova tra un minuto.',
        'error' => 'Non riusciamo a caricare la mappa in questo momento.',
        'invalid_area' => 'Zona della mappa non valida: riprova.',
        'cluster' => ':count attività',
        'card' => [
            'label' => 'Scheda dell’attività',
            'loading' => 'Caricamento…',
            'book' => 'Prenota',
            'details' => 'Vedi scheda',
            'close' => 'Chiudi',
            'missing' => 'Questa attività non è più disponibile.',
        ],
    ],
];
