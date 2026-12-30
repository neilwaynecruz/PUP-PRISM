<?php

namespace App\Notifications;

use App\Enums\NotificationEventType;
use App\Models\Requisition;
use App\Notifications\Concerns\HasReliableMailDelivery;
use App\Notifications\Concerns\ResolvesViaNotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RequisitionSubmittedNotification extends Notification implements ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;
    use ResolvesViaNotificationPreferences;

    public int $tries = 0;

    public function __construct(
        public Requisition $requisition,
    ) {
        $this->initializeMailDelivery();
    }

    public function notificationEventType(): string
    {
        return NotificationEventType::RequisitionSubmitted->value;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->requisition->loadMissing([
            'requester:id,name,email',
            'requesterPosition:id,title,department_id',
            'requesterPosition.department:id,name',
            'lines.product:id,sku,name',
        ]);

        $recipientName = isset($notifiable->name) && is_string($notifiable->name) && trim($notifiable->name) !== ''
            ? $notifiable->name
            : __('Reviewer');
        $requesterName = $this->requisition->requester->name ?? __('A staff member');
        $positionText = $this->requisition->requesterPosition
            ? trim($this->requisition->requesterPosition->title.($this->requisition->requesterPosition->department ? ' — '.$this->requisition->requesterPosition->department->name : ''))
            : null;
        $url = route('inventory.requisitions.show', $this->requisition);

        $lineRows = $this->requisition->lines
            ->take(6)
            ->map(fn ($line): array => [
                $line->product->sku ?? '—',
                $line->product->name ?? __('Item'),
                (string) $line->qty_requested,
            ])
            ->values()
            ->all();

        $totalLines = $this->requisition->lines->count();
        $extraCount = max(0, $totalLines - count($lineRows));

        return (new MailMessage)
            ->subject(__('New supply request #:id awaiting review', ['id' => $this->requisition->id]))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('Review Supply Request'), $url)
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Supply Request'),
                'tone' => 'info',
                'preheader' => __(':name submitted supply request #:id for review.', ['name' => $requesterName, 'id' => $this->requisition->id]),
                'headline' => __('New supply request submitted'),
                'introLines' => [
                    __(':name has submitted a supply request in PRISM that requires your review and approval.', ['name' => $requesterName]),
                ],
                'detailsHeading' => __('Request Summary'),
                'details' => [
                    __('Request Number') => '#'.$this->requisition->id,
                    __('Requested By') => $requesterName,
                    __('Position / Office') => $positionText,
                    __('Total Line Items') => $totalLines > 0
                        ? trans_choice('{1} :count item|[2,*] :count items', $totalLines, ['count' => $totalLines])
                        : null,
                    __('Submitted On') => $this->requisition->created_at?->format('M d, Y · g:i A T'),
                ],
                'table' => $lineRows !== [] ? [
                    'headers' => [__('SKU'), __('Item'), __('Qty')],
                    'alignRight' => [2 => true],
                    'rows' => $lineRows,
                    'footnote' => $extraCount > 0
                        ? trans_choice(
                            '{1} Showing the first :shown items. Open PRISM to view 1 additional item.|[2,*] Showing the first :shown items. Open PRISM to view :count additional items.',
                            $extraCount,
                            ['shown' => count($lineRows), 'count' => $extraCount],
                        )
                        : null,
                ] : null,
                'notice' => filled($this->requisition->notes) ? $this->requisition->notes : null,
                'noticeTitle' => filled($this->requisition->notes) ? __('Requester Notes') : null,
                'preferencesUrl' => route('notification-preferences.edit'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $_notifiable): array
    {
        $requesterName = $this->requisition->requester->name ?? 'A user';
        $url = route('inventory.requisitions.show', $this->requisition, absolute: false);

        return [
            'event_type' => $this->notificationEventType(),
            'type' => 'requisition.submitted',
            'category' => 'requisition',
            'severity' => 'info',
            'title' => __('New request submitted'),
            'message' => __(':name submitted request #:id.', [
                'name' => $requesterName,
                'id' => $this->requisition->id,
            ]),
            'url' => $url,
            'requisition_id' => $this->requisition->id,
            'requester_id' => $this->requisition->requester_id,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
