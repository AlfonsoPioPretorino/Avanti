<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FeedbackReporterRole;
use App\Enums\FeedbackStatus;
use App\Enums\FeedbackType;
use Carbon\CarbonImmutable;
use Database\Factories\FeedbackReportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A pilot feedback report (docs/10-PILOT-FEEDBACK.md): sent from the floating button by anyone, seen by Super
 * Admins only. Platform table: `shop_id` is only the context (no BelongsToShop, shops never see reports).
 *
 * Nothing is mass-assignable: reports are created by App\Actions\Feedback\SubmitFeedbackReport and changed by
 * the other Feedback actions. Pruned `avanti.feedback.retention_days` after creation (screenshot included).
 *
 * Trail shapes (validated before storage, see App\Domain\Feedback):
 * - server: list of {at: int (unix), method, path, route: ?string, status: int, rid: string, calls: list<string>, n: int}
 * - browser: list of {at: int (unix ms), type: view|click|error|http, …, n: int}
 *
 * @property int $id
 * @property string $ulid
 * @property FeedbackType $type
 * @property FeedbackStatus $status
 * @property string $description
 * @property string|null $reporter_name
 * @property string|null $reporter_email
 * @property int|null $user_id
 * @property FeedbackReporterRole $reporter_role
 * @property int|null $shop_id
 * @property string|null $page_url
 * @property string|null $user_agent
 * @property string|null $viewport
 * @property string|null $language
 * @property string|null $app_version
 * @property bool $include_trail
 * @property list<array<string, mixed>>|null $server_trail
 * @property list<array<string, mixed>>|null $browser_trail
 * @property string|null $screenshot_path
 * @property string|null $admin_notes
 * @property CarbonImmutable|null $status_changed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class FeedbackReport extends Model
{
    /** @use HasFactory<FeedbackReportFactory> */
    use HasFactory, HasUlids, Prunable;

    /** Disk for screenshots: private (never served by the web server). */
    public const string DISK = 'local';

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'new',
        'include_trail' => true,
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FeedbackType::class,
            'status' => FeedbackStatus::class,
            'reporter_role' => FeedbackReporterRole::class,
            'include_trail' => 'boolean',
            'server_trail' => 'array',
            'browser_trail' => 'array',
            'status_changed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Shop, $this>
     */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }

    /**
     * Reports older than the retention period (docs/10-PILOT-FEEDBACK.md §8), run by `model:prune`.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $days = (int) config('avanti.feedback.retention_days', 180);

        return static::query()->where('created_at', '<', CarbonImmutable::now('UTC')->subDays($days));
    }

    /** Called by `model:prune` before each delete: the screenshot goes too. */
    protected function pruning(): void
    {
        $this->deleteScreenshot();
    }

    public function deleteScreenshot(): void
    {
        if (is_string($this->screenshot_path) && $this->screenshot_path !== '') {
            Storage::disk(self::DISK)->delete($this->screenshot_path);
        }
    }
}
