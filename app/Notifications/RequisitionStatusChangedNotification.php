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

class RequisitionStatusChangedNotification extends Notification implements ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;
    use ResolvesViaNotificationPreferences;

    public int $tries = 0;

    public function __construct(
        public Requisition $requisition,
        public string $action,
    ) {
        $this->initializeMailDelivery();
    }

    public function notificationEventType(): string
    {
        return NotificationEventType::RequisitionStatusChanged->value;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = isset($notifiable->name) && is_string($notifiable->name) && trim($notifiable->name) !== ''
            ? $notifiable->name
            : __('Requester');

        [$subject, $headline, $statusLabel, $tone, $intro] = match ($this->action) {
            'approved' => [
                __('Supply request #:id approved', ['id' => $this->requisition->id]),
                __('Your supply request has been approved'),
                __('Approved'),
                'success',
                __('Your supply request has been reviewed and approved. The Property & Supply Office will notify you again once your items are ready for pickup.'),
            ],
            'rejected' => [
                __('Supply request #:id not approved', ['id' => $this->requisition->id]),
                __('Your supply request was not approved'),
                __('Not Approved'),
                'warning',
                __('Your supply request could not be approved at this time. Please review the office notes below or contact the Property & Supply Office for assistance.'),
            ],
            'issued' => [
                __('Supply request #:id is ready for pickup', ['id' => $this->requisition->id]),
                __('Your supplies are ready for pickup'),
                __('Released / Ready for Pickup'),
                'success',
                __('Your requested supplies have been processed and released by the Property & Supply Office. Please coordinate pickup at your earliest convenience.'),
            ],
            default => [
                __('Update on supply request #:id', ['id' => $this->requisition->id]),
                __('Your supply request was updated'),
                __('Updated'),
                'info',
                __('There has been a status update on your supply request in PRISM.'),
            ],
        };

        $url = route('inventory.requisitions.show', $this->requisition);

        return (new MailMessage)
            ->subject($subject)
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('View Supply Request'), $url)
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Request Update'),
                'tone' => $tone,
                'preheader' => __('Supply request #:id status: :status.', ['id' => $this->requisition->id, 'status' => $statusLabel]),
                'headline' => $headline,
                'introLines' => [$intro],
                'detailsHeading' => __('Request Details'),
                'details' => [
                    __('Request Number') => '#'.$this->requisition->id,
                    __('Current Status') => $statusLabel,
                    __('Updated On') => now()->format('M d, Y · g:i A T'),
                ],
                'noticeTitle' => $this->action === 'rejected' && filled($this->requisition->notes)
                    ? __('Reason / Remarks')
                    : null,
                'notice' => $this->action === 'rejected' && filled($this->requisition->notes)
                    ? $this->requisition->notes
                    : null,
                'preferencesUrl' => route('notification-preferences.edit'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $_notifiable): array
    {
        $url = route('inventory.requisitions.show', $this->requisition, absolute: false);
        $severity = match ($this->action) {
            'rejected' => 'warning',
            'issued' => 'success',
            default => 'info',
        };

        return [
            'event_type' => $this->notificationEventType(),
            'type' => 'requisition.status-changed',
            'category' => 'requisition',
            'severity' => $severity,
            'title' => __('Request status updated'),
            'message' => __('Request #:id was :action.', [
                'id' => $this->requisition->id,
                'action' => $this->action === 'issued' ? __('released') : $this->action,
            ]),
            'url' => $url,
            'requisition_id' => $this->requisition->id,
            'action' => $this->action,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
