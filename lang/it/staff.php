<?php

declare(strict_types=1);

return [
    'fields' => [
        'display_name' => 'Nome visualizzato',
        'email' => 'Email',
        'role' => 'Ruolo',
        'permissions' => 'Permessi',
        'calendar_color' => 'Colore nel calendario',
        'is_bookable' => 'Prenotabile',
        'is_active' => 'Attivo',
        'sort_order' => 'Ordine',
        'services' => 'Servizi eseguiti',
    ],

    'status' => [
        'active' => 'Attivo',
        'invited' => 'Invitato',
        'without_login' => 'Senza accesso',
        'inactive' => 'Non attivo',
    ],

    'index' => [
        'title' => 'Staff',
        'intro' => 'Le persone che lavorano nell’attività e ricevono appuntamenti.',
        'add' => 'Aggiungi allo staff',
        'edit' => 'Gestisci',
        'bookable' => 'Prenotabile',
        'not_bookable' => 'Non prenotabile',
        'services_count' => '{0} Nessun servizio|{1} 1 servizio|[2,*] :count servizi',
    ],

    'create' => [
        'title' => 'Aggiungi allo staff',
        'back' => 'Torna allo staff',
        'mode_label' => 'Come aggiungere la persona',
        'mode_invite' => 'Invita via email',
        'mode_invite_help' => 'Riceverà un link per accedere ad Avanti e vedere i propri appuntamenti.',
        'mode_without_login' => 'Staff senza accesso',
        'mode_without_login_help' => 'Compare solo nel calendario (es. un collaboratore part-time o una postazione).',
        'display_name_hint' => 'Il nome che vedono i clienti e che compare nel calendario.',
        'submit_invite' => 'Invia invito',
        'submit_without_login' => 'Aggiungi',
    ],

    'edit' => [
        'title' => 'Gestione staff',
        'save' => 'Salva modifiche',
        'invited_as' => 'Invito inviato a :email, in attesa di accettazione.',
        'pending_help' => 'L’invito non è ancora stato accettato. È possibile inviarlo di nuovo: il link precedente smetterà di funzionare.',
        'resend' => 'Invia di nuovo l’invito',
        'hours_link' => 'Orari di lavoro',
        'time_off_link' => 'Assenze',
        'last_owner_hint' => 'È l’unico titolare: il ruolo non può essere cambiato.',
        'sort_order_hint' => 'Ordine in cui compare nel calendario e nella prenotazione.',
        'owner_permissions' => 'I titolari hanno tutti i permessi.',
        'no_services' => 'Non ci sono ancora servizi.',
        'bookable_help' => 'Se attivo, i clienti possono prenotare con questa persona.',
        'active_help' => 'Se disattivato, la persona non può accedere alla gestione e non riceve prenotazioni.',
        'active_pending_help' => 'Diventa attivo quando l’invito viene accettato.',
        'remove' => 'Rimuovi dallo staff',
        'cancel_invitation' => 'Annulla invito',
        'remove_confirm' => 'Rimuovere :name dallo staff? Gli appuntamenti passati restano nello storico.',
    ],

    'photo' => [
        'title' => 'Foto',
        'hint' => 'Una foto quadrata del viso, la vedono i clienti al momento della prenotazione. JPG, PNG o WebP, massimo 5 MB.',
        'none' => 'Nessuna foto',
        'alt' => 'Foto di :name',
        'choose' => 'Scegli una foto',
        'replace' => 'Sostituisci',
        'remove' => 'Rimuovi foto',
        'uploading' => 'Caricamento in corso…',
        'saved' => 'Foto aggiornata.',
        'removed' => 'Foto rimossa.',
    ],

    'toast' => [
        'invited' => 'Invito inviato a :email.',
        'created_without_login' => ':name aggiunto allo staff.',
        'updated' => 'Modifiche salvate.',
        'invitation_resent' => 'Invito inviato di nuovo.',
        'removed' => ':name rimosso dallo staff.',
    ],

    'validation' => [
        'already_member' => 'Questa persona fa già parte dello staff.',
        'inactive_member' => 'Questa persona era nello staff ed è stata disattivata: riattivarla dalla sua scheda.',
        'already_invited' => 'Questo indirizzo è già stato invitato. Per inviare di nuovo l’invito aprire la scheda della persona.',
        'invite_throttled' => 'Sono stati inviati troppi inviti. Riprovare tra un’ora.',
        'not_pending' => 'Questo invito è già stato accettato.',
        'resend_throttled' => 'Invito appena inviato. Riprovare tra :seconds secondi.',
        'last_owner' => 'L’attività deve avere almeno un titolare attivo.',
        'owner_requires_login' => 'Solo chi ha un account Avanti può essere titolare.',
        'pending_cannot_activate' => 'La persona diventerà attiva quando accetterà l’invito.',
        'services_invalid' => 'Alcuni servizi selezionati non sono disponibili. Aggiornare la pagina e riprovare.',
    ],

    // Invitation page and e-mail: addressed to the invited person ("tu").
    'invitation' => [
        'page_title' => 'Invito allo staff',
        'heading' => 'Unisciti allo staff di :shop',
        'intro' => 'Hai ricevuto un invito per entrare in :shop come :name. Con Avanti vedrai i tuoi appuntamenti e potrai gestire il tuo calendario.',
        'login' => 'Accedi',
        'register' => 'Registrati',
        'verify' => 'Verifica la tua email',
        'switch_account' => 'Esci e accedi con un altro account',
        'accept' => 'Accetta invito',
        'go_home' => 'Vai alla home',
        'accepted' => 'Ora fai parte dello staff di :shop.',
        'invalid_title' => 'Invito non valido',
        'state' => [
            'invalid' => 'Questo link di invito non è valido o è scaduto. Chiedi al titolare dell’attività di inviarti un nuovo invito.',
            'guest' => 'Per accettare, accedi o registrati con l’indirizzo :email.',
            'unverified' => 'Prima di accettare devi confermare il tuo indirizzo email: controlla la tua casella di posta.',
            'email_mismatch' => 'L’invito è per :email, ma hai effettuato l’accesso come :current. Esci e accedi con l’indirizzo invitato.',
            'already_member' => 'Fai già parte dello staff di :shop.',
            'ready' => 'Accetta l’invito per entrare nello staff di :shop.',
        ],
        'mail' => [
            'subject' => 'Invito a unirti allo staff di :shop su Avanti',
            'greeting' => 'Ciao :name,',
            'intro' => ':inviter ti ha invitato a far parte dello staff di :shop su Avanti.',
            'account' => 'Accedi o registrati con questo indirizzo email (:email) per accettare.',
            'action' => 'Accetta l’invito',
            'expiry' => 'Il link è valido per :days giorni.',
            'ignore' => 'Se non ti aspettavi questo invito, puoi ignorare questa email.',
            'salutation' => 'A presto, il team di Avanti',
        ],
    ],
];
