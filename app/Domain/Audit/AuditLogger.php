<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Domain\Tenancy\CurrentShop;
use App\Models\AuditLog;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Writes append-only audit rows (docs/02-ARCHITECTURE.md §7: admin actions and impersonation).
 *
 * Actor, IP and user agent are taken from the current request/auth at call time, so the logger works
 * the same from HTTP, Livewire and console (where they are all null). Secrets are always stripped from
 * `changes`; for updates pass {@see self::diff()} so only changed fields are stored as {field: [old, new]}.
 * `impersonated_shop_id` is filled automatically when the request acts inside an impersonated shop.
 */
final class AuditLogger
{
    /** Attribute names (or fragments) never written to the audit log. */
    private const array SECRET_FRAGMENTS = ['password', 'token', 'secret', 'two_factor', 'recovery_code', 'api_key'];

    /** Bookkeeping columns not worth recording in a diff. */
    private const array IGNORED_ATTRIBUTES = ['created_at', 'updated_at'];

    private const int USER_AGENT_MAX = 255;

    public function __construct(
        private readonly Application $app,
        private readonly AuthFactory $auth,
    ) {}

    /**
     * @param  array<string, mixed>  $changes
     */
    public function log(string $action, ?Model $subject = null, array $changes = [], ?int $impersonatedShopId = null): AuditLog
    {
        $request = $this->currentRequest();
        $actorId = $this->auth->guard()->id();
        $changes = self::sanitize($changes);
        $userAgent = $request?->userAgent();

        return AuditLog::create([
            'actor_user_id' => is_numeric($actorId) ? (int) $actorId : null,
            'impersonated_shop_id' => $impersonatedShopId ?? $this->impersonatedShopId(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'changes' => $changes === [] ? null : $changes,
            'ip' => $request?->ip(),
            'user_agent' => $userAgent === null ? null : Str::limit($userAgent, self::USER_AGENT_MAX - 3),
        ]);
    }

    /**
     * Changed attributes of a just-saved model as {field: [old, new]}, secrets and timestamps excluded.
     *
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function diff(Model $model): array
    {
        // Compare cast/serialised values (booleans, dates…), not raw DB values.
        $before = (clone $model)->setRawAttributes($model->getPrevious())->attributesToArray();
        $after = $model->attributesToArray();
        $diff = [];

        foreach (array_keys($model->getChanges()) as $attribute) {
            // Hidden attributes (password, remember_token…) are absent from attributesToArray(): never logged.
            if (in_array($attribute, self::IGNORED_ATTRIBUTES, true) || ! array_key_exists($attribute, $after)) {
                continue;
            }

            $old = $before[$attribute] ?? null;
            $new = $after[$attribute];

            // JSON columns come back from MySQL with reordered keys: arrays compare by content, not order.
            if (is_array($old) && is_array($new) ? $old == $new : $old === $new) {
                continue;
            }

            $diff[$attribute] = [$old, $new];
        }

        /** @var array<string, array{0: mixed, 1: mixed}> */
        return self::sanitize($diff);
    }

    /**
     * Snapshot of a model's attributes (for created/deleted), secrets and timestamps excluded.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(Model $model): array
    {
        $attributes = array_diff_key($model->attributesToArray(), array_flip([...self::IGNORED_ATTRIBUTES, $model->getKeyName()]));

        return self::sanitize($attributes);
    }

    /**
     * @param  array<array-key, mixed>  $changes
     * @return array<array-key, mixed>
     */
    public static function sanitize(array $changes): array
    {
        foreach ($changes as $key => $value) {
            if (is_string($key) && self::isSecret($key)) {
                unset($changes[$key]);

                continue;
            }

            if (is_array($value) && is_string($key) && ! array_is_list($value)) {
                $changes[$key] = self::sanitize($value);
            }
        }

        return $changes;
    }

    private static function isSecret(string $key): bool
    {
        return Str::contains(Str::lower($key), self::SECRET_FRAGMENTS);
    }

    /**
     * The shop being impersonated by the current request, when it runs inside `/gestione/{shop}` through
     * impersonation (CurrentShop entered with a virtual owner membership). Admin-panel requests made
     * while an impersonation session is open are not tagged: they are not acting on behalf of the shop.
     */
    private function impersonatedShopId(): ?int
    {
        $currentShop = $this->app->make(CurrentShop::class);

        return $currentShop->isImpersonated() ? $currentShop->id() : null;
    }

    /**
     * The HTTP request being handled, or null from the console. On the CLI Laravel binds a synthetic,
     * unrouted request (REMOTE_ADDR 127.0.0.1, UA "Symfony") that must not end up in the log.
     */
    private function currentRequest(): ?Request
    {
        if (! $this->app->bound('request')) {
            return null;
        }

        /** @var Request $request */
        $request = $this->app->make('request');

        if ($this->app->runningInConsole() && $request->route() === null) {
            return null;
        }

        return $request;
    }
}
