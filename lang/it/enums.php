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
];
