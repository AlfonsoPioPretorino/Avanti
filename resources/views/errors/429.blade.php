@php($retryMinutes = \App\Support\ErrorPage::retryAfterMinutes($exception ?? null))
@include('errors.layout', [
    'code' => 429,
    'title' => __('errors.429.title'),
    'message' => __('errors.429.message'),
    'detail' => $retryMinutes === null ? null : ($retryMinutes === 1 ? __('errors.429.retry_one') : __('errors.429.retry', ['minutes' => $retryMinutes])),
    'actions' => ['back', 'home'],
])
