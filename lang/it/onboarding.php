<?php

declare(strict_types=1);

return [
    'create' => [
        'title' => 'Crea la tua attività su Avanti',
        'intro' => 'Bastano pochi minuti: iniziamo da nome e categoria, il resto lo configuri subito dopo.',
        'draft_note' => 'L’attività resta in bozza, visibile solo a te, finché non decidi di pubblicarla.',
        'submit' => 'Crea e continua',
        'created' => '“:name” è stata creata. Continuiamo con la configurazione.',
        'throttled' => 'Hai creato troppe attività oggi. Riprova domani o contatta l’assistenza.',
    ],

    'fields' => [
        'name' => 'Nome dell’attività',
        'category' => 'Categoria',
        'description' => 'Breve descrizione',
        'description_hint' => 'Due righe su cosa offre l’attività: la vedranno i clienti.',
        'address_line' => 'Indirizzo',
        'postal_code' => 'CAP',
        'city' => 'Città',
        'province' => 'Provincia',
        'province_hint' => 'Sigla di 2 lettere, es. MI',
        'phone' => 'Telefono',
        'email' => 'Email di contatto',
        'website' => 'Sito web',
    ],

    'steps' => [
        'basics' => 'L’attività',
        'address' => 'Indirizzo e contatti',
        'hours' => 'Orari di apertura',
        'services' => 'Servizi',
        'staff' => 'Staff',
        'booking' => 'Regole di prenotazione',
        'branding' => 'Aspetto',
        'publish' => 'Pubblica',
    ],

    'wizard' => [
        'title' => 'Configura la tua attività',
        'intro' => 'Pochi passi e i clienti potranno prenotare online. Puoi tornare qui quando vuoi.',
        'progress_label' => 'Avanzamento della configurazione',
        'step_of' => 'Passo :current di :total',
        'next' => 'Avanti',
        'back' => 'Indietro',
        'skip' => 'Salta',
    ],

    'basics' => [
        'intro' => 'Come si chiama l’attività e di cosa si occupa.',
    ],

    'address' => [
        'intro' => 'Dove trovarvi e come contattarvi. L’indirizzo è necessario per pubblicare.',
    ],

    'hours' => [
        'intro' => 'Abbiamo preparato un orario tipo: modificalo come preferisci. Per le pause aggiungi due fasce nello stesso giorno.',
        'required' => 'Aggiungi almeno una fascia oraria di apertura.',
    ],

    'services' => [
        'intro' => 'Aggiungi i servizi che i clienti possono prenotare. Nome, durata e prezzo bastano: i dettagli puoi completarli dopo.',
        'empty' => 'Ancora nessun servizio. Aggiungi il primo qui sotto.',
        'list_label' => 'Servizi aggiunti',
        'name' => 'Nome del servizio',
        'name_placeholder' => 'Es. Taglio uomo',
        'duration_label' => 'Durata (minuti)',
        'duration' => ':minutes min',
        'price' => 'Prezzo (€)',
        'price_placeholder' => 'Es. 18,00',
        'price_on_request' => 'Prezzo su richiesta',
        'add' => 'Aggiungi servizio',
        'added' => 'Servizio “:name” aggiunto.',
        'remove' => 'Rimuovi',
        'remove_confirm' => 'Vuoi rimuovere il servizio “:name”?',
        'required' => 'Aggiungi almeno un servizio per continuare.',
        'more_hint' => 'Categorie, pause tra un appuntamento e l’altro e chi esegue ogni servizio si gestiscono dalla pagina Servizi.',
    ],

    'staff' => [
        'intro' => 'Il titolare è già nello staff e riceve prenotazioni. Se lavorate in più persone, aggiungile ora oppure più tardi.',
        'list_label' => 'Persone nello staff',
        'mode_without_login' => 'Aggiungi senza accesso',
        'invite' => 'Invia invito',
        'add' => 'Aggiungi',
        'later_hint' => 'Orari, servizi e permessi di ogni persona si gestiscono dalla pagina Staff.',
    ],

    'booking' => [
        'intro' => 'Decidi come accettare le prenotazioni online. Potrai cambiare queste regole quando vuoi.',
        'confirm_label' => 'Come confermare le prenotazioni',
        'auto' => 'Conferma automatica',
        'auto_hint' => 'Il cliente riceve subito la conferma. Consigliato per partire.',
        'manual' => 'Approvazione manuale',
        'manual_hint' => 'Ogni prenotazione resta in attesa finché non la approvi.',
        'more_hint' => 'Altre regole (limite di prenotazioni per cliente, completamento automatico) sono in Impostazioni › Prenotazioni.',
    ],

    'branding' => [
        'intro' => 'Logo, copertina e colore rendono la pagina riconoscibile. Facoltativo: puoi farlo anche dopo.',
    ],

    'checklist' => [
        'title' => 'Completa la configurazione',
        'intro' => 'Ancora qualche passo e i clienti potranno prenotare online.',
        'progress' => ':done di :total completati',
        'basics' => 'Nome e categoria',
        'address' => 'Indirizzo',
        'hours' => 'Orari di apertura',
        'services' => 'Almeno un servizio attivo',
        'staff' => 'Almeno una persona prenotabile',
        'branding' => 'Logo, copertina o colore',
        'optional' => 'Facoltativo',
        'done' => 'completato',
        'todo' => 'da completare',
        'complete' => 'Completa',
        'continue' => 'Continua la configurazione',
    ],

    'publish' => [
        'intro' => 'Quando tutto è pronto, pubblica l’attività: comparirà nella ricerca di Avanti e i clienti potranno prenotare.',
        'button' => 'Pubblica l’attività',
        'published_badge' => 'Pubblicata',
        'already_published' => 'L’attività è visibile ai clienti. Se la nascondi, gli appuntamenti già presi restano validi.',
        'unpublish' => 'Nascondi ai clienti',
        'unpublish_confirm' => 'L’attività non sarà più visibile nella ricerca né prenotabile online. Continuare?',
        'unpublished' => 'L’attività non è più visibile ai clienti.',
        'suspended' => 'Questa attività è sospesa e non può essere pubblicata. Contatta l’assistenza di Avanti.',
        'missing' => [
            'basics' => 'Indica il nome e la categoria dell’attività.',
            'address' => 'Completa l’indirizzo (via, CAP, città e provincia).',
            'hours' => 'Imposta gli orari di apertura.',
            'services' => 'Aggiungi almeno un servizio attivo.',
            'staff' => 'Serve almeno una persona dello staff attiva e prenotabile.',
        ],
    ],

    'published' => [
        'title' => 'Ci siamo: l’attività è online!',
        'text' => 'I clienti possono trovarti su Avanti e prenotare. Condividi il link o stampa il QR code da esporre in negozio.',
        'url_label' => 'La tua pagina pubblica',
        'qr' => 'Scarica il QR code',
        'dashboard' => 'Vai alla panoramica',
    ],

    'dashboard' => [
        'published' => 'Pubblicata',
        'public_page' => 'Pagina pubblica',
        'draft' => 'Non ancora pubblicata',
        'not_visible' => 'L’attività non è visibile ai clienti.',
        'publish_cta' => 'Pubblica ora',
        'manage' => 'Gestisci la pubblicazione',
    ],

    'nav' => [
        'manage_shops' => 'Vai alla gestione',
        'create_shop' => 'Crea il tuo negozio',
    ],

    'home' => [
        'cta_title' => 'Hai un’attività? Inizia con Avanti',
        'cta_text' => 'Ricevi prenotazioni online, gestisci agenda e staff. Configuri tutto in pochi minuti.',
        'cta_button' => 'Crea il tuo negozio',
    ],
];
