<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Legal documents
    |--------------------------------------------------------------------------
    |
    | Versions of the documents a user consents to. Stored on every `consents` row
    | (document_version), so bump them whenever the text changes materially.
    |
    */
    'legal' => [
        'terms_version' => '2026-12-01',
        'privacy_version' => '2026-12-01',
        'marketing_version' => '2026-12-01',
    ],

];
