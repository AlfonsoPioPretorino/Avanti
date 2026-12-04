<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Product;
use App\Models\Shop;
use App\Notifications\Mail\BrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * Daily e-mail to shop owners (avanti:low-stock-digest) listing the products at or below their
 * low-stock threshold, with a link to the filtered product list. Only plain data is queued.
 */
class LowStockDigest extends Notification implements ShouldQueue
{
    use Queueable;

    public string $shopName;

    public string $productsUrl;

    /** @var list<array{name: string, stock: int, threshold: int}> */
    public array $products;

    /**
     * @param  Collection<int, Product>  $products  the first products to list
     */
    public function __construct(Shop $shop, public int $count, Collection $products)
    {
        $this->shopName = $shop->name;
        $this->productsUrl = route('shop.inventory.index', ['shop' => $shop, 'scorte' => 'basse']);
        $this->products = $products->map(fn (Product $product): array => [
            'name' => $product->name,
            'stock' => $product->stock_quantity,
            'threshold' => (int) $product->low_stock_threshold,
        ])->values()->all();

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
        foreach ($this->products as $product) {
            // The mail template escapes labels and values; same-named products get a counter to stay listed.
            $label = $product['name'];
            for ($n = 2; isset($details[$label]); $n++) {
                $label = $product['name'].' ('.$n.')';
            }
            $details[$label] = trans_choice('inventory.digest.stock', $product['stock'], [
                'count' => $product['stock'],
                'threshold' => $product['threshold'],
            ]);
        }

        $mail = BrandedMail::make(
            reason: __('notifications.footer.owner', ['shop' => $this->shopName]),
            details: $details,
        )->subject(trans_choice('inventory.digest.subject', $this->count, ['count' => $this->count, 'shop' => $this->shopName]));

        if (isset($notifiable->first_name) && is_string($notifiable->first_name) && trim($notifiable->first_name) !== '') {
            $mail->greeting(__('notifications.shop.greeting', ['name' => trim($notifiable->first_name)]));
        }

        $mail->line(trans_choice('inventory.digest.intro', $this->count, ['count' => $this->count, 'shop' => $this->shopName]));

        if ($this->count > count($this->products)) {
            $mail->line(trans_choice('inventory.digest.more', $this->count - count($this->products), ['count' => $this->count - count($this->products)]));
        }

        return $mail
            ->action(__('inventory.digest.action'), $this->productsUrl)
            ->line(__('inventory.digest.hint'));
    }
}
