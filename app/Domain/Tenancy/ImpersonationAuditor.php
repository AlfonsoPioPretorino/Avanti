<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Audit\AuditLogger;
use App\Models\AuditLog;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Makes every Eloquent write done while a Super Admin impersonates a shop attributable: each
 * created/updated/deleted model becomes an `impersonation.record_*` audit row (actor = admin,
 * impersonated_shop_id = shop, see AuditLogger). Shop users' own edits are not audited
 * (Decisions log): this only fires when the CurrentShop was entered through impersonation.
 *
 * Registered lazily by the `shop.member` middleware on impersonated requests, once per application
 * instance. Writes through the query builder (mass updates) bypass model events and are not covered.
 */
final class ImpersonationAuditor
{
    private const string LISTENING = 'tenancy.impersonation_auditor.listening';

    private const array EVENTS = ['created', 'updated', 'deleted'];

    public function __construct(
        private readonly Application $app,
        private readonly Dispatcher $events,
    ) {}

    public function listen(): void
    {
        if ($this->app->bound(self::LISTENING)) {
            return;
        }

        $this->app->instance(self::LISTENING, true);

        $this->events->listen(
            array_map(fn (string $event): string => 'eloquent.'.$event.': *', self::EVENTS),
            function (string $eventName, array $payload): void {
                $model = $payload[0] ?? null;

                if ($model instanceof Model) {
                    $this->record(Str::before(Str::after($eventName, 'eloquent.'), ':'), $model);
                }
            },
        );
    }

    private function record(string $event, Model $model): void
    {
        if ($model instanceof AuditLog || ! $this->app->make(CurrentShop::class)->isImpersonated()) {
            return;
        }

        $changes = match ($event) {
            'updated' => AuditLogger::diff($model),
            default => AuditLogger::snapshot($model),
        };

        if ($event === 'updated' && $changes === []) {
            return;
        }

        $this->app->make(AuditLogger::class)->log('impersonation.record_'.$event, $model, $changes);
    }
}
