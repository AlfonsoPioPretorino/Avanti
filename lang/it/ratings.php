<?php

declare(strict_types=1);

/*
| Shop ratings (docs/09-RATINGS.md). Customers: "tu". Owners: polite and neutral.
*/

return [
    'title' => 'Valutazioni',
    'stars_label' => '{1} :count stella su 5|[2,*] :count stelle su 5',
    'verified' => 'Cliente verificato',
    'visit' => 'Visita del :date',
    'edited' => 'Modificata',
    'owner_reply' => 'Risposta del titolare',
    'owner_reply_date' => 'Risposta del titolare · :date',

    'author' => [
        'health' => 'Paziente verificato',
        'unknown' => 'Cliente',
    ],

    'summary' => [
        'new' => 'Nuovo su Avanti',
        'count' => '{0} Nessuna valutazione|{1} :count valutazione|[2,*] :count valutazioni',
        'accessible' => 'Valutazione :average su 5, :count',
        'distribution' => 'Distribuzione delle valutazioni',
        'distribution_row' => '{1} :stars stella: :count|[2,*] :stars stelle: :count',
        'few' => 'La media compare dalla terza valutazione.',
    ],

    'eligibility' => [
        'guest' => 'Accedi per lasciare una valutazione.',
        'unverified' => 'Conferma il tuo indirizzo e-mail per lasciare una valutazione.',
        'blocked' => 'Il tuo account non può lasciare valutazioni.',
        'shop_unavailable' => 'Questa attività non riceve valutazioni in questo momento.',
        'no_visit' => 'Puoi valutare un’attività dopo un appuntamento completato prenotato con il tuo account.',
        'window_closed' => 'Sono passati più di 60 giorni dalla tua ultima visita: potrai valutare di nuovo dopo il prossimo appuntamento.',
        'ok' => '',
    ],

    'errors' => [
        'stars' => 'Scegli da 1 a 5 stelle.',
        'health_text' => 'Per questa categoria si possono lasciare solo le stelle, senza testo.',
        'body_max' => 'Il testo può avere al massimo :max caratteri.',
        'too_many' => 'Hai inviato troppe valutazioni in poco tempo. Riprova tra un’ora.',
        'reply_required' => 'Scrivi la risposta.',
        'reply_max' => 'La risposta può avere al massimo :max caratteri.',
        'report_reason' => 'Scegli il motivo della segnalazione.',
        'report_note_max' => 'La nota può avere al massimo :max caratteri.',
        'already_reported' => 'Hai già segnalato questa valutazione.',
        'too_many_reports' => 'Hai inviato troppe segnalazioni oggi. Riprova domani.',
        'moderation_reason' => 'Indica il motivo.',
    ],

    'form' => [
        'title' => 'Valuta :shop',
        'title_edit' => 'Modifica la tua valutazione',
        'intro' => 'Com’è andata la tua visita del :date? La tua valutazione aiuta altri clienti a scegliere.',
        'stars' => 'Quante stelle?',
        'star_option' => '{1} :count stella|[2,*] :count stelle',
        'star_names' => [
            1 => 'Pessimo',
            2 => 'Così così',
            3 => 'Buono',
            4 => 'Molto buono',
            5 => 'Eccellente',
        ],
        'body' => 'Racconta la tua esperienza (facoltativo)',
        'body_placeholder' => 'Cosa ti è piaciuto? Cosa si potrebbe migliorare?',
        'body_warning' => 'Non inserire dati personali o informazioni sanitarie.',
        'health_note' => 'Per le attività sanitarie si lasciano solo le stelle: il tuo nome non viene mostrato, comparirai come “Paziente verificato”.',
        'public_note' => 'La valutazione è pubblica con il tuo nome e l’iniziale del cognome (es. “Giulia B.”).',
        'until' => 'Puoi modificarla fino al :date.',
        'submit' => 'Pubblica la valutazione',
        'submit_edit' => 'Salva le modifiche',
        'delete' => 'Elimina la valutazione',
        'hidden_notice' => 'Questa valutazione è stata nascosta dalla moderazione: anche se la modifichi resta nascosta finché non viene ripristinata.',
        'not_allowed_title' => 'Non puoi ancora valutare :shop',
        'back_to_shop' => 'Torna alla pagina di :shop',
        'saved' => 'Grazie! La tua valutazione è pubblicata.',
        'updated' => 'Valutazione aggiornata.',
        'deleted' => 'Valutazione eliminata.',
        'delete_confirm_title' => 'Eliminare la valutazione?',
        'delete_confirm_text' => 'La valutazione e l’eventuale risposta del titolare verranno eliminate. L’operazione non si può annullare.',
        'delete_keep' => 'Annulla',
    ],

    'cta' => [
        'rate' => 'Lascia una valutazione',
        'edit' => 'Modifica la tua valutazione',
        'appointment' => 'Valuta',
        'appointment_edit' => 'Modifica valutazione',
    ],

    'public' => [
        'heading' => 'Valutazioni',
        'empty' => 'Ancora nessuna valutazione. Le valutazioni arrivano solo da clienti che hanno completato un appuntamento.',
        'more' => 'Mostra altre',
        'report' => 'Segnala',
        'reported' => 'Segnalata',
        'how' => 'Solo i clienti con un appuntamento completato possono lasciare una valutazione.',
    ],

    'report' => [
        'title' => 'Segnala la valutazione',
        'intro' => 'La segnalazione arriva al team di Avanti, che verifica la valutazione. Non viene nascosta automaticamente.',
        'reason' => 'Motivo',
        'note' => 'Dettagli (facoltativo)',
        'submit' => 'Invia la segnalazione',
        'cancel' => 'Annulla',
        'done' => 'Grazie, abbiamo ricevuto la segnalazione.',
        'login' => 'Accedi per segnalare una valutazione.',
    ],

    'account' => [
        'title' => 'Le mie valutazioni',
        'intro' => 'Le valutazioni che hai lasciato alle attività che hai visitato.',
        'empty' => 'Non hai ancora lasciato valutazioni. Dopo un appuntamento completato trovi il pulsante “Valuta” nella pagina dell’appuntamento.',
        'edit' => 'Modifica',
        'delete' => 'Elimina',
        'hidden' => 'Nascosta dalla moderazione',
        'hidden_reason' => 'Motivo: :reason',
        'shop_gone' => 'Attività non più disponibile',
        'editable_until' => 'Modificabile fino al :date',
        'closed' => 'Non più modificabile (oltre 60 giorni dalla visita)',
    ],

    'owner' => [
        'title' => 'Valutazioni',
        'intro' => 'Le valutazioni dei clienti che hanno completato un appuntamento. Sono pubbliche e non si possono nascondere: puoi rispondere o segnalarle ad Avanti.',
        'health_intro' => 'Per le attività sanitarie i clienti lasciano solo le stelle e compaiono come “Paziente verificato”: non è possibile rispondere.',
        'filter' => 'Filtro',
        'filter_all' => 'Tutte',
        'filter_unanswered' => 'Senza risposta',
        'empty' => 'Ancora nessuna valutazione.',
        'empty_unanswered' => 'Hai risposto a tutte le valutazioni.',
        'reply' => 'Rispondi',
        'edit_reply' => 'Modifica la risposta',
        'delete_reply' => 'Elimina la risposta',
        'reply_label' => 'Risposta pubblica',
        'reply_hint' => 'La risposta è pubblica sotto la valutazione e il cliente riceve un’e-mail. Non inserire dati personali.',
        'reply_save' => 'Pubblica la risposta',
        'reply_cancel' => 'Annulla',
        'reply_saved' => 'Risposta pubblicata.',
        'reply_deleted' => 'Risposta eliminata.',
        'report' => 'Segnala ad Avanti',
        'nav' => 'Valutazioni',
        'dashboard_link' => 'Vedi le valutazioni dei clienti',
    ],

    'mail' => [
        'footer' => 'Ricevi questa e-mail perché hai completato un appuntamento da :shop prenotato con Avanti.',
        'footer_reply' => 'Ricevi questa e-mail perché hai lasciato una valutazione a :shop su Avanti.',
        'preferences' => 'Non vuoi più ricevere e-mail sulle valutazioni?',
        'unsubscribe' => 'Disattivale con un clic',
        'invitation' => [
            'subject' => 'Com’è andata da :shop?',
            'intro' => 'Grazie per la tua visita da :shop del :date.',
            'why' => 'Ti va di lasciare una valutazione? Bastano le stelle, il testo è facoltativo: aiuta altri clienti a scegliere e l’attività a migliorare.',
            'action' => 'Lascia una valutazione',
            'privacy' => 'La valutazione è pubblica con il tuo nome e l’iniziale del cognome. Puoi modificarla o eliminarla quando vuoi da “Le mie valutazioni”.',
        ],
        'replied' => [
            'subject' => ':shop ha risposto alla tua valutazione',
            'intro' => 'Il titolare di :shop ha risposto alla tua valutazione.',
            'action' => 'Leggi la risposta',
        ],
    ],

    'sort' => [
        'label' => 'Ordina per',
        'name' => 'Nome',
        'nearest' => 'Più vicini',
        'top_rated' => 'Più votati',
    ],

    'unsubscribe' => [
        'title' => 'E-mail sulle valutazioni',
        'intro' => 'Vuoi smettere di ricevere gli inviti a valutare le attività dopo una visita e gli avvisi quando un titolare risponde alla tua valutazione?',
        'confirm' => 'Disattiva queste e-mail',
        'done_title' => 'Fatto',
        'done' => 'Non riceverai più e-mail sulle valutazioni. Puoi riattivarle quando vuoi dal tuo profilo, in “Preferenze”.',
        'profile' => 'Vai al profilo',
    ],
];
