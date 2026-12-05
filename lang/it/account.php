<?php

declare(strict_types=1);

return [

    'profile' => [
        'title' => 'Il tuo profilo',
        'intro' => 'Aggiorna i tuoi dati e le tue preferenze.',
        'personal' => 'Dati personali',
        'email_hint' => 'Se cambi email, ti mandiamo un link per confermare il nuovo indirizzo.',
        'unverified' => 'Il tuo indirizzo email non è ancora verificato.',
        'resend' => 'Invia di nuovo il link di verifica',
        'preferences' => 'Preferenze',
        'notify_reminders' => 'Ricevi via email un promemoria prima dei tuoi appuntamenti',
        'notify_rating_invitations' => 'Ricevi via email l’invito a valutare un’attività dopo una visita e l’avviso quando il titolare risponde alla tua valutazione',
        'marketing' => 'Voglio ricevere offerte e novità via email',
        'marketing_hint' => 'Puoi cambiare idea quando vuoi.',
        'submit' => 'Salva modifiche',
        'saved' => 'Profilo aggiornato.',
    ],

    'avatar' => [
        'title' => 'Foto profilo',
        'hint' => 'Una foto quadrata in cui si vede bene il viso. JPG, PNG o WebP, massimo 5 MB.',
        'choose' => 'Scegli una foto',
        'replace' => 'Cambia foto',
        'remove' => 'Rimuovi foto',
        'uploading' => 'Caricamento della foto…',
        'saved' => 'Foto profilo aggiornata.',
        'removed' => 'Foto profilo rimossa.',
        'staff_hint' => 'Se lavori in un negozio su Avanti, i clienti vedono questa foto quando prenotano con te, a meno che il titolare non ne abbia caricata un\'altra.',
    ],

    'password' => [
        'title' => 'Cambia password',
        'intro' => 'Per sicurezza, inserisci prima la password attuale.',
        'current' => 'Password attuale',
        'new' => 'Nuova password',
        'confirm' => 'Conferma nuova password',
        'submit' => 'Aggiorna password',
        'saved' => 'Password aggiornata.',
    ],

    'nav' => [
        'label' => 'I tuoi dati',
        'favourites' => 'Preferiti',
        'privacy' => 'Privacy e dati',
    ],

    'favourites' => [
        'title' => 'I tuoi preferiti',
        'intro' => 'Le attività che hai salvato, per ritrovarle e prenotare in un attimo.',
        'empty' => 'Non hai ancora salvato nessuna attività.',
        'empty_hint' => 'Tocca il cuore sulla pagina di un\'attività per aggiungerla qui.',
        'search' => 'Cerca un\'attività',
        'open' => 'Vai alla pagina',
        'remove' => 'Rimuovi',
        'remove_label' => 'Rimuovi :name dai preferiti',
        'removed' => ':name rimossa dai preferiti.',
        'logo_alt' => 'Logo di :name',
        'unavailable_title' => 'Non più disponibili',
        'unavailable_hint' => 'Queste attività al momento non accettano prenotazioni online.',
        'unavailable' => 'Non più disponibile',
    ],

    'privacy' => [
        'title' => 'Privacy e dati',
        'intro' => 'Scarica una copia dei tuoi dati o elimina il tuo account.',
        'policy_link' => 'Leggi l\'informativa privacy',
    ],

    'export' => [
        'title' => 'Scarica i tuoi dati',
        'intro' => 'Ricevi un file JSON con il tuo profilo, i consensi, i preferiti, i dati di contatto che ogni attività ha di te e i tuoi appuntamenti.',
        'excluded' => 'Le note private che le attività scrivono sui propri clienti restano registri delle attività e non sono incluse.',
        'password' => 'Password attuale',
        'password_hint' => 'Per sicurezza, conferma la tua password.',
        'submit' => 'Scarica i tuoi dati',
        'throttled' => 'Hai già scaricato i tuoi dati più volte. Riprova tra :minutes minuti.',
    ],

    'delete' => [
        'title' => 'Elimina il tuo account',
        'intro' => 'L\'eliminazione è definitiva e non si può annullare.',
        'consequences' => [
            'Il tuo nome, la tua email e il tuo telefono vengono cancellati.',
            'I tuoi appuntamenti futuri vengono annullati e le attività ricevono l\'avviso.',
            'Le attività conservano lo storico degli appuntamenti come "Cliente eliminato", senza i tuoi dati.',
            'I tuoi preferiti vengono eliminati e vieni disconnesso da tutti i dispositivi.',
            'Conserviamo solo la registrazione dei consensi che hai dato, come prova prevista dalla legge.',
        ],
        'owner_warning' => 'Se sei l\'unico titolare di un\'attività, prima devi cedere la gestione a un altro titolare o scriverci.',
        'password' => 'Password attuale',
        'confirmation' => 'Per confermare, scrivi :word',
        'confirmation_word' => 'ELIMINA',
        'confirmation_mismatch' => 'Scrivi :word per confermare.',
        'submit' => 'Elimina definitivamente il mio account',
        'throttled' => 'Troppi tentativi. Riprova tra :minutes minuti.',
        'last_owner' => 'Non puoi eliminare l\'account: sei l\'unico titolare di :shops. Aggiungi un altro titolare o contatta l\'assistenza.',
        'done' => 'Il tuo account è stato eliminato. Grazie per aver usato Avanti.',
        'cancellation_reason' => 'Account del cliente eliminato',
        'anonymised' => [
            'user_first_name' => 'Utente',
            'user_last_name' => 'eliminato',
            'customer_first_name' => 'Cliente',
            'customer_last_name' => 'eliminato',
        ],
    ],

];
