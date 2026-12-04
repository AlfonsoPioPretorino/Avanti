<?php

declare(strict_types=1);

// "Richieste da confermare" page (App\Livewire\Shop\Requests\RequestIndex) and quick answers.
return [
    'title' => 'Richieste da confermare',
    'intro' => 'Le prenotazioni online in attesa della tua risposta, dalla più vicina. Confermale o rifiutale da qui, oppure aprile nel calendario.',
    'empty' => 'Nessuna richiesta da confermare.',
    'empty_hint' => 'Quando un cliente prenota online e l’approvazione è manuale, la richiesta compare qui.',
    'empty_filtered_hint' => 'Nessuna richiesta con questi filtri: prova a cambiarli.',
    'page' => 'Pagina :current di :last',

    'filters' => [
        'member' => 'Collaboratore',
        'all_members' => 'Tutti',
        'period' => 'Periodo',
        'period_all' => 'Tutte le richieste',
        'period_today' => 'Solo oggi',
        'period_week' => 'Questa settimana',
    ],

    'bulk' => [
        'select_page' => 'Seleziona tutte in questa pagina',
        'select_label' => 'Seleziona la richiesta di :customer, :when',
        'confirm' => 'Conferma selezionate',
        'reject' => 'Rifiuta selezionate',
        'reject_title' => 'Rifiuta le richieste selezionate',
        'reject_count_prefix' => 'Richieste selezionate:',
        'reject_intro' => 'Ogni cliente riceverà un’email e gli orari torneranno liberi.',
        'reject_reason_hint' => 'Lo stesso motivo viene comunicato a tutti i clienti. Non inserire dati sanitari.',
        'reject_submit' => 'Rifiuta selezionate',
    ],

    'reject' => [
        'action' => 'Rifiuta',
        'label' => 'Rifiuta la richiesta di :customer, :when',
        'title' => 'Rifiuta la richiesta',
        'intro' => 'Il cliente riceverà un’email e l’orario tornerà libero.',
        'reason' => 'Motivo (facoltativo)',
        'reason_hint' => 'Viene comunicato al cliente. Non inserire dati sanitari.',
        'keep' => 'Indietro',
        'submit' => 'Rifiuta richiesta',
    ],

    'toast' => [
        'confirmed' => 'Richiesta di :customer confermata.',
        'rejected' => 'Richiesta di :customer rifiutata.',
        'bulk_confirmed' => '{0} Nessuna richiesta confermata.|{1} :count richiesta confermata.|[2,*] :count richieste confermate.',
        'bulk_rejected' => '{0} Nessuna richiesta rifiutata.|{1} :count richiesta rifiutata.|[2,*] :count richieste rifiutate.',
        'bulk_reject_failed' => '{1} :count richiesta non è stata rifiutata: forse era già stata gestita.|[2,*] :count richieste non sono state rifiutate: forse erano già state gestite.',
        'bulk_failed' => '{1} :count richiesta non è stata confermata: aprila nel calendario per vedere il motivo.|[2,*] :count richieste non sono state confermate: aprile nel calendario per vedere il motivo.',
    ],

    'errors' => [
        'already_answered' => 'Questa richiesta è già stata gestita.',
        'none_selected' => 'Seleziona almeno una richiesta.',
    ],
];
