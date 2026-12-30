<?php

namespace App\Notifications;

use App\Enums\NotificationEventType;
use App\Models\StockLot;
use App\Notifications\Concerns\HasReliableMailDelivery;
use App\Notifications\Concerns\ResolvesViaNotificationPreferences;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExpiringStockAlertNotification extends Notification implements ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;
    use ResolvesViaNotificationPreferences;

    public int $tries = 0;

    public function __construct(
        public StockLot $lot,
        public int $daysUntilExpiration,
    ) {
        $this->initializeMailDelivery();
    }

    public function notificationEventType(): string
    {
        return NotificationEventType::ExpiringStock->value;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = isset($notifiable->name) && is_string($notifiable->name) && trim($notifiable->name) !== ''
            ? $notifiable->name
            : __('Supply Officer');
        $product = $this->lot->product;
        $productName = $product->name ?? __('Unknown product');
        $sku = $product->sku ?? 'N/A';
        $ref = $this->lot->reference_no ?? "#{$this->lot->id}";
        $url = route('inventory.forecasting.show', $this->lot->product_id);
        $expiresAt = $this->lot->expires_at !== null
            ? CarbonImmutable::parse((string) $this->lot->expires_at)
            : null;
        $qty = (int) $this->lot->qty_remaining;
        $isExpired = $this->daysUntilExpiration <= 0;

        $statusText = $isExpired
            ? __('Expired')
            : trans_choice(
                '{1} Expires in 1 day|[2,*] Expires in :count days',
                $this->daysUntilExpiration,
                ['count' => $this->daysUntilExpiration],
            );

        return (new MailMessage)
            ->subject(__('Stock expiry alert: :name (:sku)', ['name' => $productName, 'sku' => $sku]))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('Review Expiry & Forecast'), $url)
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => $isExpired ? __('Expired Stock') : __('Expiry Warning'),
                'tone' => $this->daysUntilExpiration <= 7 ? 'danger' : 'warning',
                'preheader' => __('Batch :ref of :name (:sku) — :status.', ['ref' => $ref, 'name' => $productName, 'sku' => $sku, 'status' => $statusText]),
                'headline' => $isExpired
                    ? __('Stock batch has expired')
                    : __('Stock batch is nearing expiration'),
                'introLines' => [
                    $isExpired
                        ? __('Batch :ref of :name (:sku) has passed its expiration date and still shows remaining stock on hand.', ['ref' => $ref, 'name' => $productName, 'sku' => $sku])
                        : __('Batch :ref of :name (:sku) is approaching its expiration date. Please prioritize issuing it first (FEFO) or record an adjustment to avoid waste.', ['ref' => $ref, 'name' => $productName, 'sku' => $sku]),
                ],
                'detailsHeading' => __('Batch Details'),
                'details' => [
                    __('Item Name') => $productName,
                    __('Product Code (SKU)') => $sku,
                    __('Batch / Lot Reference') => $ref,
                    __('Remaining Quantity') => trans_choice('{0} 0 units|{1} 1 unit|[2,*] :count units', $qty, ['count' => $qty]),
                    __('Expiration Date') => $expiresAt?->format('M d, Y') ?? '—',
                    __('Expiry Status') => $statusText,
                ],
                'preferencesUrl' => route('notification-preferences.edit'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $_notifiable): array
    {
        $product = $this->lot->product;
        $sku = $product->sku ?? 'N/A';
        $ref = $this->lot->reference_no ?? "#{$this->lot->id}";
        $url = route('inventory.forecasting.show', $this->lot->product_id, absolute: false);

        $urgencyText = $this->daysUntilExpiration <= 0
            ? __('already expired')
            : __(':days day(s) left', ['days' => $this->daysUntilExpiration]);

        return [
            'event_type' => $this->notificationEventType(),
            'type' => 'inventory.expiring-stock',
            'category' => 'inventory',
            'severity' => $this->daysUntilExpiration <= 7 ? 'danger' : 'warning',
            'title' => __('Expiring stock alert'),
            'message' => __('Batch :ref (:sku), :qty unit(s): :urgency.', [
                'ref' => $ref,
                'sku' => $sku,
                'qty' => $this->lot->qty_remaining,
                'urgency' => $urgencyText,
            ]),
            'url' => $url,
            'stock_lot_id' => $this->lot->id,
            'product_id' => $this->lot->product_id,
            'days_until_expiration' => $this->daysUntilExpiration,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
