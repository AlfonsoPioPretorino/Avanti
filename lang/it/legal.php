<?php

declare(strict_types=1);

return [

    'in_preparation' => 'Documento in preparazione. La versione definitiva sarà pubblicata prima del lancio.',
    'version' => 'Versione del :date',

    'terms' => [
        'title' => 'Termini e condizioni',
    ],

    'privacy' => [
        'title' => 'Informativa privacy',
        // Draft notes for the final text (docs/09-RATINGS.md §7).
        'ratings' => [
            'title' => 'Valutazioni',
            'text' => 'Se lasci una valutazione a un’attività dopo un appuntamento completato, le stelle e l’eventuale testo sono pubblici insieme al tuo nome e all’iniziale del cognome (es. “Giulia B.”) e alla data della visita. Per le attività sanitarie sono pubbliche solo le stelle, senza testo e senza nome (“Paziente verificato”). Puoi modificare o eliminare la tua valutazione da “Le mie valutazioni”; se elimini l’account, le tue valutazioni e le tue segnalazioni vengono cancellate.',
        ],
        // Draft notes for the final text (docs/10-PILOT-FEEDBACK.md §8).
        'feedback' => [
            'title' => 'Segnalazioni durante la fase pilota',
            'text' => 'Durante la fase pilota puoi segnalarci un problema con il pulsante “Segnala un problema”. Riceviamo la tua descrizione, il nome e l’email (facoltativi se non hai un account), l’eventuale screenshot, la pagina in cui ti trovavi, il browser e le dimensioni dello schermo e, se lo lasci attivo, le tue ultime azioni su Avanti: le pagine aperte e i pulsanti premuti, mai quello che scrivi nei campi. Questi dati restano sul tuo dispositivo e ci vengono inviati solo quando premi “Invia”; puoi escludere le ultime azioni e vedere prima cosa viene inviato. Le segnalazioni sono visibili solo al team di Avanti (non alle attività), servono a correggere il servizio e vengono cancellate dopo 180 giorni. Se elimini l’account, le tue segnalazioni non sono più collegate a te e il tuo nome e la tua email vengono cancellati.',
        ],
    ],

];
