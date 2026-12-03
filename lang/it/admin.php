<?php

declare(strict_types=1);

/*
| Super Admin panel (/admin, Filament) and the avanti:make-super-admin command.
*/
return [
    'brand' => 'Avanti',

    'nav' => [
        'catalog' => 'Catalogo',
        'system' => 'Sistema',
    ],

    'categories' => [
        'delete_blocked' => 'Impossibile eliminare la categoria: è usata da almeno un negozio.',
        'model' => 'categoria',
        'plural' => 'Categorie',
        'fields' => [
            'name' => 'Nome',
            'slug' => 'Slug',
            'slug_helper' => 'Usato negli indirizzi e nei filtri di ricerca. Solo lettere minuscole, numeri e trattini.',
            'icon' => 'Icona',
            'icon_helper' => 'Nome dell’icona (facoltativo).',
            'is_health' => 'Categoria sanitaria',
            'is_health_helper' => 'Attiva gli avvisi sui dati sanitari: le attività di questa categoria vedranno l’avviso di non inserire dati clinici nelle note.',
            'sort_order' => 'Ordine',
        ],
    ],

    'audit' => [
        'model' => 'voce del registro',
        'plural' => 'Registro attività',
        'fields' => [
            'created_at' => 'Data',
            'actor' => 'Utente',
            'actor_email' => 'Email utente',
            'action' => 'Azione',
            'subject' => 'Oggetto',
            'impersonated_shop' => 'Attività impersonata',
            'changes' => 'Modifiche',
            'ip' => 'Indirizzo IP',
            'user_agent' => 'Browser',
        ],
        'system_actor' => 'Sistema',
        'no_changes' => 'Nessuna modifica registrata',
        'actions' => [
            'category.created' => 'Categoria creata',
            'category.updated' => 'Categoria modificata',
            'category.deleted' => 'Categoria eliminata',
            'category.reordered' => 'Categorie riordinate',
            'user.super_admin_granted' => 'Super Admin concesso',
            'user.super_admin_revoked' => 'Super Admin revocato',
        ],
    ],

    'command' => [
        'user_not_found' => 'Nessun utente trovato con email :email.',
        'user_not_verified' => 'L’utente :email non ha ancora verificato l’email.',
        'already_super_admin' => ':email è già Super Admin.',
        'already_not_super_admin' => ':email non è Super Admin.',
        'granted' => ':email ora è Super Admin.',
        'revoked' => ':email non è più Super Admin.',
    ],
];
