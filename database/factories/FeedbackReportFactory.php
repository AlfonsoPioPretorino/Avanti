<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FeedbackReporterRole;
use App\Enums\FeedbackStatus;
use App\Enums\FeedbackType;
use App\Models\FeedbackReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A new bug report from a guest, with a short server and browser trail.
 *
 * @extends Factory<FeedbackReport>
 */
class FeedbackReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $now = CarbonImmutable::now('UTC');

        return [
            'type' => FeedbackType::Bug,
            'status' => FeedbackStatus::New,
            'description' => 'Ho premuto "Conferma" ma non è successo niente.',
            'reporter_name' => fake()->firstName(),
            'reporter_email' => null,
            'user_id' => null,
            'reporter_role' => FeedbackReporterRole::Guest,
            'shop_id' => null,
            'page_url' => '/cerca?q=barbiere',
            'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1',
            'viewport' => '390x844',
            'language' => 'it-IT',
            'app_version' => 'abc1234',
            'include_trail' => true,
            'server_trail' => [
                ['at' => $now->subMinute()->getTimestamp(), 'method' => 'GET', 'path' => '/cerca', 'route' => 'search', 'status' => 200, 'rid' => 'r1a2b3c4d5e6f7g8', 'calls' => [], 'n' => 1],
            ],
            'browser_trail' => [
                ['at' => $now->subSeconds(30)->getTimestampMs(), 'type' => 'click', 'tag' => 'button', 'wire' => 'searchArea', 'n' => 1],
            ],
        ];
    }

    public function fromUser(?User $user = null): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user === null ? User::factory() : $user->id,
            'reporter_role' => FeedbackReporterRole::User,
            'reporter_email' => $user === null ? fake()->safeEmail() : $user->email,
        ]);
    }

    public function status(FeedbackStatus $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }

    public function withoutTrail(): static
    {
        return $this->state(fn (array $attributes) => ['include_trail' => false, 'server_trail' => null, 'browser_trail' => null]);
    }
}
