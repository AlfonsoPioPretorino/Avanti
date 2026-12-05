<?php

declare(strict_types=1);

return [
    'appointment_source' => [
        'online' => 'Online',
        'manual' => 'Inserito dal negozio',
    ],
    'appointment_status' => [
        'pending' => 'Da confermare',
        'confirmed' => 'Confermato',
        'completed' => 'Completato',
        'cancelled_by_customer' => 'Annullato dal cliente',
        'cancelled_by_shop' => 'Annullato dal negozio',
        'no_show' => 'Non presentato',
    ],
    'notification_audience' => [
        'customer' => 'Cliente',
        'shop' => 'Attività',
    ],
    'closure_source' => [
        'manual' => 'Chiusura',
        'holiday' => 'Festività',
    ],
    'consent_type' => [
        'terms' => 'Termini e condizioni',
        'privacy' => 'Informativa privacy',
        'marketing' => 'Comunicazioni promozionali',
    ],
    'shop_role' => [
        'owner' => 'Titolare',
        'staff' => 'Collaboratore',
    ],
    'shop_status' => [
        'draft' => 'Bozza',
        'active' => 'Attivo',
        'suspended' => 'Sospeso',
    ],
    'staff_permission' => [
        'view_all_calendars' => 'Vedere i calendari dei colleghi',
        'manage_all_appointments' => 'Gestire gli appuntamenti dei colleghi',
        'manage_customers' => 'Modificare le note dei clienti',
        'manage_services' => 'Modificare servizi e prezzi',
    ],
    'rating_status' => [
        'published' => 'Pubblicata',
        'hidden' => 'Nascosta',
    ],
    'rating_report_reason' => [
        'offensive' => 'Linguaggio offensivo',
        'fake' => 'Non riguarda questo negozio o è falsa',
        'personal_data' => 'Contiene dati personali o sanitari',
        'spam' => 'Spam o pubblicità',
        'other' => 'Altro',
    ],
    'feedback_type' => [
        'bug' => 'Qualcosa non funziona',
        'confusing' => 'Non capisco come fare',
        'idea' => 'Suggerimento',
    ],
    'feedback_status' => [
        'new' => 'Nuova',
        'seen' => 'Vista',
        'fixed' => 'Risolta',
        'not_a_bug' => 'Non è un bug',
    ],
    'feedback_reporter_role' => [
        'guest' => 'Ospite',
        'user' => 'Utente registrato',
        'owner' => 'Titolare',
        'staff' => 'Collaboratore',
        'admin' => 'Super Admin',
    ],
];
