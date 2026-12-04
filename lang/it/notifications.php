<?php

declare(strict_types=1);

/*
| E-mail notifications (docs/01-PRODUCT-SPEC.md §4.8). Customers: "tu", warm and short.
| Shops: polite and neutral (no "tu"/"Lei" where possible).
*/

return [
    'salutation' => 'A presto, il team di Avanti',
    'subcopy' => 'Se il pulsante ":action" non funziona, copia e incolla questo indirizzo nel browser:',

    'footer' => [
        'signature' => '© :year :app · Prenotazioni online per le attività locali',
        'preferences' => 'Non vuoi più ricevere i promemoria?',
        'preferences_link' => 'Gestisci le notifiche',
        'customer' => 'Ricevi questa e-mail perché hai un appuntamento da :shop prenotato con Avanti.',
        'shop' => 'Questa e-mail è inviata ai titolari di :shop e alla persona dello staff assegnata all’appuntamento.',
        'owner' => 'Questa e-mail è inviata ai titolari di :shop su Avanti.',
        'invitation' => 'Ricevi questa e-mail perché :inviter ti ha invitato nello staff di :shop su Avanti.',
    ],

    // "martedì 12/01/2027 alle 15:00" (shop-local time)
    'when' => ':date alle :time',
    // "martedì 12/01 alle 15:00" (subjects)
    'when_short' => ':day alle :time',

    'details' => [
        'service' => 'Servizio',
        'when' => 'Quando',
        'new_when' => 'Nuovo orario',
        'previous_when' => 'Orario precedente',
        'staff' => 'Con',
        'price' => 'Prezzo',
        'price_on_request' => 'Prezzo su richiesta',
        'shop' => 'Dove',
        'phone' => 'Telefono',
        'customer' => 'Cliente',
        'customer_phone' => 'Telefono cliente',
        'customer_email' => 'E-mail cliente',
        'customer_note' => 'Nota del cliente',
        'reason' => 'Motivo',
    ],

    'customer' => [
        'greeting' => 'Ciao :name!',
        'greeting_anonymous' => 'Ciao!',
        'view' => 'Vedi l’appuntamento',
        'book_again' => 'Prenota di nuovo',
        'ics_attached' => 'In allegato trovi il file per aggiungere l’appuntamento al tuo calendario.',
        'manage' => 'Puoi spostarlo o disdirlo dalla pagina dell’appuntamento fino a :hours ore prima.',
        'manage_guest' => 'Per spostarlo o disdirlo contatta direttamente :shop.',

        'confirmed' => [
            'subject' => 'Appuntamento confermato da :shop',
            'intro' => 'Tutto fatto! Il tuo appuntamento da :shop è confermato. Ti aspettiamo :when.',
            'intro_approved' => 'Buone notizie: :shop ha confermato il tuo appuntamento. Ti aspettiamo :when.',
        ],
        'pending' => [
            'subject' => 'Richiesta inviata a :shop',
            'intro' => 'Abbiamo inviato la tua richiesta a :shop per :when.',
            'waiting' => 'L’appuntamento è in attesa di conferma: ti scriviamo appena :shop risponde.',
        ],
        'rescheduled' => [
            'subject' => 'Il tuo appuntamento da :shop è stato spostato',
            'intro' => ':shop ha spostato il tuo appuntamento. Il nuovo orario è :when.',
            'staff_changed' => 'Ti seguirà :staff.',
            'contact' => 'Se il nuovo orario non ti va bene, contatta :shop.',
        ],
        'cancelled' => [
            'subject' => 'Appuntamento annullato da :shop',
            'intro' => 'Ci dispiace, :shop ha annullato il tuo appuntamento di :when.',
            'book_again' => 'Puoi prenotare un nuovo appuntamento quando vuoi.',
        ],
        'reminder' => [
            'subject' => 'Promemoria: il tuo appuntamento da :shop',
            'intro' => 'Ti ricordiamo il tuo appuntamento da :shop :when. Ti aspettiamo!',
            'cannot_come' => 'Se hai un imprevisto, avvisa :shop il prima possibile.',
        ],
    ],

    'shop' => [
        'greeting' => 'Buongiorno :name,',
        'open_calendar' => 'Apri il calendario',

        'confirmed' => [
            'subject' => 'Nuova prenotazione: :customer, :short',
            'intro' => ':customer ha prenotato online :service per :when.',
        ],
        'pending' => [
            'subject' => 'Da confermare: :customer, :short',
            'intro' => ':customer ha richiesto online :service per :when.',
            'action_needed' => 'La prenotazione è in attesa di conferma: può essere confermata o rifiutata dal calendario.',
        ],
        'rescheduled' => [
            'subject' => 'Appuntamento spostato: :customer, :short',
            'intro' => ':customer ha spostato l’appuntamento per :service a :when.',
        ],
        'cancelled' => [
            'subject' => 'Appuntamento annullato: :customer, :short',
            'intro' => ':customer ha annullato l’appuntamento per :service di :when.',
            'slot_free' => 'L’orario è di nuovo disponibile per le prenotazioni online.',
        ],
    ],

    'holidays' => [
        'subject' => 'Festività :year: aggiorna le chiusure di :shop',
        'intro' => 'Il :year si avvicina. Queste festività non sono ancora tra le chiusure di :shop:',
        'item' => ':date – :name',
        'hint' => 'Con un clic dalla pagina Chiusure si possono segnare come giorni di chiusura, così nessuno potrà prenotare. Le festività in cui l’attività resta aperta si possono ignorare.',
        'action' => 'Gestisci le chiusure',
    ],

    'auto_complete' => [
        'reason' => 'Completato automaticamente',
    ],
];
