<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Hours\Concerns;

use App\Domain\Hours\TimeRange;
use App\Domain\Hours\WeeklySchedule;
use Illuminate\Validation\ValidationException;

/**
 * Shared state and actions of the weekly hours editor (opening hours and staff working hours),
 * rendered by resources/views/livewire/shop/hours/partials/weekly-editor.blade.php.
 *
 * `$days` is plain form state: ISO day (1 … 7) => list of ['start' => 'HH:MM', 'end' => 'HH:MM'].
 * Nothing is persisted here: the component's save() calls validatedSchedule() and an Action.
 * Every action re-authorises through authorizeScheduleEdit().
 */
trait EditsWeeklySchedule
{
    /**
     * Client-controlled form state: keys may be missing or non-sequential until validated.
     *
     * @var array<int, array<int, array{start?: string, end?: string}>>
     */
    public array $days = [];

    /** Throws when the current user may not edit this schedule. */
    abstract protected function authorizeScheduleEdit(): void;

    protected function fillDays(WeeklySchedule $schedule): void
    {
        $this->days = $schedule->toArray();
    }

    public function addRange(int $day): void
    {
        $this->authorizeScheduleEdit();
        $this->ensureDay($day);

        $ranges = $this->days[$day] ?? [];
        $last = $ranges === [] ? null : $ranges[array_key_last($ranges)];

        // Suggest a sensible next range: 09:00–13:00 for an empty day, otherwise one hour after the
        // last range ends, for three hours (left blank if that would run past the end of the day).
        $range = ['start' => '09:00', 'end' => '13:00'];

        if ($last !== null) {
            $lastEnd = (string) ($last['end'] ?? '');
            $start = TimeRange::isValidTime($lastEnd) ? TimeRange::parse($lastEnd) + 60 : null;
            $range = $start !== null && $start + 180 <= 23 * 60 + 55
                ? ['start' => self::formatMinutes($start), 'end' => self::formatMinutes($start + 180)]
                : ['start' => '', 'end' => ''];
        }

        $ranges[] = $range;
        $this->days[$day] = $ranges;
    }

    public function removeRange(int $day, int $index): void
    {
        $this->authorizeScheduleEdit();
        $this->ensureDay($day);

        $ranges = $this->days[$day] ?? [];
        unset($ranges[$index]);
        $this->days[$day] = array_values($ranges);
        $this->resetErrorBag();
    }

    /** Copies Monday's ranges to Tuesday … Friday (weekend untouched). */
    public function copyMondayToWeekdays(): void
    {
        $this->authorizeScheduleEdit();

        foreach (range(2, 5) as $day) {
            $this->days[$day] = $this->days[1] ?? [];
        }

        $this->resetErrorBag();
    }

    /**
     * Validates the form (inline messages keyed `days.{day}.{index}.start|end`) and builds the schedule.
     *
     * @throws ValidationException
     */
    protected function validatedSchedule(): WeeklySchedule
    {
        $errors = [];
        $input = [];

        foreach (range(1, 7) as $day) {
            $valid = [];

            foreach (array_values($this->days[$day] ?? []) as $index => $range) {
                $key = "days.{$day}.{$index}";
                $start = (string) ($range['start'] ?? '');
                $end = (string) ($range['end'] ?? '');

                foreach (['start' => $start, 'end' => $end] as $field => $value) {
                    if (! TimeRange::isValidTime($value)) {
                        $errors["{$key}.{$field}"] = __('hours.validation.time_format');
                    } elseif (TimeRange::parse($value) % 5 !== 0) {
                        $errors["{$key}.{$field}"] = __('hours.validation.time_step');
                    }
                }

                if (isset($errors["{$key}.start"]) || isset($errors["{$key}.end"])) {
                    continue;
                }

                if (TimeRange::parse($start) >= TimeRange::parse($end)) {
                    $errors["{$key}.end"] = __('hours.validation.order');

                    continue;
                }

                $valid[$index] = TimeRange::fromStrings($start, $end);
            }

            // Overlaps: compare every pair, flag the later-starting range.
            foreach ($valid as $i => $a) {
                foreach ($valid as $j => $b) {
                    if ($i < $j && $a->overlaps($b)) {
                        $flag = $a->startMinutes <= $b->startMinutes ? $j : $i;
                        $errors["days.{$day}.{$flag}.start"] = __('hours.validation.overlap');
                    }
                }
            }

            $input[$day] = array_values($valid);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return new WeeklySchedule($input);
    }

    private function ensureDay(int $day): void
    {
        abort_unless($day >= 1 && $day <= 7, 422);
    }

    private static function formatMinutes(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
