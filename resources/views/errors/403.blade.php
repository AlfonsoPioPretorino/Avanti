{{-- Only translated domain messages (e.g. the suspended shop) are shown; anything else gets the generic copy. --}}
@include('errors.layout', [
    'code' => 403,
    'title' => __('errors.403.title'),
    'message' => \App\Support\ErrorPage::domainMessage($exception ?? null) ?? __('errors.403.message'),
    'actions' => ['home', 'back'],
])
