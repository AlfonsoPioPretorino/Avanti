<?php

declare(strict_types=1);

return [

    // Laravel / Fortify framework keys.
    'failed' => 'Email o password non corretti.',
    'password' => 'La password non è corretta.',
    'throttle' => 'Troppi tentativi di accesso. Riprova tra :seconds secondi.',
    'blocked' => 'Il tuo account è stato bloccato. Se pensi che sia un errore, contatta l’assistenza.',

    'fields' => [
        'first_name' => 'Nome',
        'last_name' => 'Cognome',
        'email' => 'Email',
        'phone' => 'Telefono',
        'phone_hint' => 'Facoltativo. Se non inserisci il prefisso, usiamo +39.',
        'password' => 'Password',
        'password_hint' => 'Almeno 8 caratteri, con lettere e numeri.',
        'password_confirmation' => 'Conferma password',
        'remember' => 'Ricordami su questo dispositivo',
    ],

    'login' => [
        'title' => 'Accedi',
        'heading' => 'Bentornato su Avanti',
        'intro' => 'Accedi per prenotare e gestire i tuoi appuntamenti.',
        'submit' => 'Accedi',
        'forgot' => 'Password dimenticata?',
        'no_account' => 'Non hai un account?',
        'register_link' => 'Registrati',
    ],

    'register' => [
        'title' => 'Registrati',
        'heading' => 'Crea il tuo account',
        'intro' => 'Ti serve solo un minuto. Poi potrai prenotare in pochi secondi.',
        'submit' => 'Crea account',
        'have_account' => 'Hai già un account?',
        'login_link' => 'Accedi',
        'consents' => 'Consensi',
        'accept_terms' => 'Ho letto e accetto i :link',
        'terms_link' => 'Termini e condizioni',
        'accept_privacy' => 'Ho letto l’:link',
        'privacy_link' => 'Informativa privacy',
        'accept_marketing' => 'Voglio ricevere offerte e novità via email (facoltativo)',
    ],

    'forgot' => [
        'title' => 'Password dimenticata',
        'heading' => 'Hai dimenticato la password?',
        'intro' => 'Inserisci la tua email: ti mandiamo un link per sceglierne una nuova.',
        'submit' => 'Invia il link',
        'back' => 'Torna all’accesso',
    ],

    'reset' => [
        'title' => 'Nuova password',
        'heading' => 'Scegli una nuova password',
        'submit' => 'Salva la nuova password',
    ],

    'verify' => [
        'title' => 'Verifica la tua email',
        'heading' => 'Controlla la tua casella email',
        'intro' => 'Ti abbiamo inviato un link per confermare il tuo indirizzo email. Aprilo per completare la registrazione.',
        'hint' => 'Non trovi l’email? Controlla anche nello spam, oppure fatti inviare un nuovo link.',
        'resend' => 'Invia un nuovo link',
        'sent' => 'Ti abbiamo inviato un nuovo link di verifica.',
        'verified' => 'Grazie! Il tuo indirizzo email è verificato.',
    ],

    'confirm' => [
        'title' => 'Conferma la password',
        'intro' => 'Per continuare, conferma la tua password.',
        'submit' => 'Conferma',
    ],

    'nav' => [
        'login' => 'Accedi',
        'register' => 'Registrati',
        'account' => 'Il tuo account',
        'profile' => 'Profilo',
        'password' => 'Password',
        'logout' => 'Esci',
    ],

];
