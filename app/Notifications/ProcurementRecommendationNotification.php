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

class ProcurementRecommendationNotification extends Notification implements ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;
    use ResolvesViaNotificationPreferences;

    public int $tries = 0;

    public function __construct(
        public Product $product,
        public int $predictedDaysUntilStockout,
        public int $recommendedReorderQty,
    ) {
        $this->initializeMailDelivery();
    }

    public function notificationEventType(): string
    {
        return NotificationEventType::ProcurementRecommendation->value;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = isset($notifiable->name) && is_string($notifiable->name) && trim($notifiable->name) !== ''
            ? $notifiable->name
            : __('Supply Officer');
        $url = route('inventory.forecasting.show', $this->product);
        $daysLabel = trans_choice(
            '{1} 1 day|[2,*] :count days',
            $this->predictedDaysUntilStockout,
            ['count' => $this->predictedDaysUntilStockout],
        );
        $qtyLabel = trans_choice(
            '{1} 1 unit|[2,*] :count units',
            $this->recommendedReorderQty,
            ['count' => $this->recommendedReorderQty],
        );

        return (new MailMessage)
            ->subject(__('Restocking suggestion: :name (:sku)', [
                'name' => $this->product->name,
                'sku' => $this->product->sku,
            ]))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('Review Demand Forecast'), $url)
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Demand Forecast'),
                'tone' => $this->predictedDaysUntilStockout <= 7 ? 'danger' : 'warning',
                'preheader' => __(':name (:sku) is projected to run out in :days.', ['name' => $this->product->name, 'sku' => $this->product->sku, 'days' => $daysLabel]),
                'headline' => __('Early restocking recommended'),
                'introLines' => [
                    __('Based on recent campus usage trends, :name (:sku) is still above its reorder threshold but is projected to run out of stock in :days.', [
                        'name' => $this->product->name,
                        'sku' => $this->product->sku,
                        'days' => $daysLabel,
                    ]),
                    __('Consider creating a draft purchase order now so replacement stock arrives before current supplies are depleted.'),
                ],
                'detailsHeading' => __('Forecast Summary'),
                'details' => [
                    __('Item Name') => $this->product->name,
                    __('Product Code (SKU)') => $this->product->sku,
                    __('Projected Days Until Stockout') => $daysLabel,
                    __('Recommended Order Quantity') => $qtyLabel,
                ],
                'preferencesUrl' => route('notification-preferences.edit'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $_notifiable): array
    {
        $url = route('inventory.forecasting.show', $this->product, absolute: false);

        return [
            'event_type' => $this->notificationEventType(),
            'type' => 'inventory.procurement-recommendation',
            'category' => 'inventory',
            'severity' => 'warning',
            'title' => __('Restocking suggestion'),
            'message' => __(':sku may run out of stock in :days day(s). Reorder :qty unit(s).', [
                'sku' => $this->product->sku,
                'days' => $this->predictedDaysUntilStockout,
                'qty' => $this->recommendedReorderQty,
            ]),
            'url' => $url,
            'product_id' => $this->product->id,
            'predicted_days_until_stockout' => $this->predictedDaysUntilStockout,
            'recommended_reorder_qty' => $this->recommendedReorderQty,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
