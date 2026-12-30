<?php

namespace App\Notifications;

use App\Enums\NotificationEventType;
use App\Models\Product;
use App\Notifications\Concerns\HasReliableMailDelivery;
use App\Notifications\Concerns\ResolvesViaNotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LowStockAlertNotification extends Notification implements ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;
    use ResolvesViaNotificationPreferences;

    public int $tries = 0;

    public function __construct(
        public Product $product,
        public int $currentStock,
    ) {
        $this->initializeMailDelivery();
    }

    public function notificationEventType(): string
    {
        return NotificationEventType::LowStock->value;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = isset($notifiable->name) && is_string($notifiable->name) && trim($notifiable->name) !== ''
            ? $notifiable->name
            : __('Supply Officer');
        $threshold = (int) ($this->product->reorder_threshold ?? 0);
        $url = route('inventory.products.show', $this->product);

        $stockLabel = trans_choice('{0} 0 units|{1} 1 unit|[2,*] :count units', $this->currentStock, ['count' => $this->currentStock]);
        $thresholdLabel = trans_choice('{0} 0 units|{1} 1 unit|[2,*] :count units', $threshold, ['count' => $threshold]);

        return (new MailMessage)
            ->subject(__('Low stock alert: :name (:sku)', [
                'name' => $this->product->name,
                'sku' => $this->product->sku,
            ]))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('View Product Stock'), $url)
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Low Stock Alert'),
                'tone' => $this->currentStock <= 0 ? 'danger' : 'warning',
                'preheader' => __(':name (:sku) has :stock remaining.', ['name' => $this->product->name, 'sku' => $this->product->sku, 'stock' => $stockLabel]),
                'headline' => $this->currentStock <= 0
                    ? __('Supply item is out of stock')
                    : __('Supply item reached its reorder level'),
                'introLines' => [
                    __(':name (:sku) has reached or fallen below its configured reorder threshold in PRISM.', [
                        'name' => $this->product->name,
                        'sku' => $this->product->sku,
                    ]),
                    __('Please review current inventory levels and consider creating a purchase order to prevent a stockout.'),
                ],
                'detailsHeading' => __('Stock Level Summary'),
                'details' => [
                    __('Item Name') => $this->product->name,
                    __('Product Code (SKU)') => $this->product->sku,
                    __('Current Stock On Hand') => $stockLabel,
                    __('Reorder Threshold') => $thresholdLabel,
                ],
                'preferencesUrl' => route('notification-preferences.edit'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $_notifiable): array
    {
        $url = route('inventory.products.show', $this->product, absolute: false);

        return [
            'event_type' => $this->notificationEventType(),
            'type' => 'inventory.low-stock',
            'category' => 'inventory',
            'severity' => 'warning',
            'title' => __('Low stock alert'),
            'message' => __(':sku is down to :current in stock.', [
                'sku' => $this->product->sku,
                'current' => $this->currentStock,
            ]),
            'url' => $url,
            'product_id' => $this->product->id,
            'current_stock' => $this->currentStock,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
