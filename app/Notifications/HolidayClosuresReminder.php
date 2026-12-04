<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Shop;
use App\Notifications\Mail\BrandedMail;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Yearly e-mail to shop owners (avanti:holiday-reminders): next year's Italian public holidays not yet
 * accepted as closures, with a link to the closures page where they are accepted in one click.
 * Only plain data is queued.
 */
class HolidayClosuresReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public string $shopName;

    public string $closuresUrl;

    /** @var list<array{date: string, name: string}> */
    public array $holidays;

    /**
     * @param  list<array{date: CarbonImmutable, key: string, name: string}>  $holidays
     */
    public function __construct(Shop $shop, public int $year, array $holidays)
    {
        $this->shopName = $shop->name;
        $this->closuresUrl = route('shop.closures.index', $shop);
        $this->holidays = array_map(fn (array $holiday): array => [
            'date' => $holiday['date']->toDateString(),
            'name' => $holiday['name'],
        ], $holidays);

        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $details = [];
        foreach ($this->holidays as $holiday) {
            // Holidays are calendar dates: format them as such, without any timezone shift.
            $day = DateFormat::weekdayDate(CarbonImmutable::parse($holiday['date'], 'UTC'), 'UTC');
            // Two holidays can share a date (e.g. Easter and 25 April in 2038): list both names.
            $details[$day] = isset($details[$day]) ? $details[$day].' · '.$holiday['name'] : $holiday['name'];
        }

        $mail = BrandedMail::make(
            reason: __('notifications.footer.owner', ['shop' => $this->shopName]),
            details: $details,
        )
            ->subject(__('notifications.holidays.subject', ['year' => $this->year, 'shop' => $this->shopName]));

        if (isset($notifiable->first_name) && is_string($notifiable->first_name) && trim($notifiable->first_name) !== '') {
            $mail->greeting(__('notifications.shop.greeting', ['name' => trim($notifiable->first_name)]));
        }

        return $mail
            ->line(__('notifications.holidays.intro', ['year' => $this->year, 'shop' => $this->shopName]))
            ->action(__('notifications.holidays.action'), $this->closuresUrl)
            ->line(__('notifications.holidays.hint'));
    }
}
