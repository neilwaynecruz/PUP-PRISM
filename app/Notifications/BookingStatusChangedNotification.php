<?php

namespace App\Notifications;

use App\Enums\NotificationEventType;
use App\Models\Booking;
use App\Notifications\Concerns\HasReliableMailDelivery;
use App\Notifications\Concerns\ResolvesViaNotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingStatusChangedNotification extends Notification implements ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;
    use ResolvesViaNotificationPreferences;

    public int $tries = 0;

    public function __construct(
        public Booking $booking,
        public string $action,
    ) {
        $this->initializeMailDelivery();
    }

    public function notificationEventType(): string
    {
        return NotificationEventType::BookingStatusChanged->value;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->booking->loadMissing(['asset.product:id,name']);

        $recipientName = isset($notifiable->name) && is_string($notifiable->name) && trim($notifiable->name) !== ''
            ? $notifiable->name
            : __('Requester');
        $assetTag = $this->booking->asset->tag_code ?? __('Unknown asset');
        $assetName = $this->booking->asset?->product?->name;
        $url = route('inventory.bookings.show', $this->booking->id);

        [$subject, $headline, $statusLabel, $tone, $intro] = match ($this->action) {
            'approved' => [
                __('Booking approved — :tag', ['tag' => $assetTag]),
                __('Your equipment booking is approved'),
                __('Approved'),
                'success',
                __('Your equipment reservation has been approved. Please coordinate pickup and return according to your scheduled dates below.'),
            ],
            'rejected' => [
                __('Booking not approved — :tag', ['tag' => $assetTag]),
                __('Your equipment booking was not approved'),
                __('Not Approved'),
                'warning',
                __('Your equipment booking request could not be approved for the requested schedule. You may submit a new request for another available date or contact the Property Office.'),
            ],
            default => [
                __('Booking status updated — :tag', ['tag' => $assetTag]),
                __('Your equipment booking was updated'),
                __('Updated'),
                'info',
                __('There has been an update to your equipment booking in PRISM.'),
            ],
        };

        $schedule = $this->booking->start_at && $this->booking->end_at
            ? sprintf(
                '%s to %s',
                $this->booking->start_at->format('M d, Y · g:i A'),
                $this->booking->end_at->format('M d, Y · g:i A T'),
            )
            : null;

        return (new MailMessage)
            ->subject($subject)
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('View Booking Details'), $url)
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Booking Update'),
                'tone' => $tone,
                'preheader' => __('Booking #:id for :tag is now :status.', ['id' => $this->booking->id, 'tag' => $assetTag, 'status' => $statusLabel]),
                'headline' => $headline,
                'introLines' => [$intro],
                'detailsHeading' => __('Booking Details'),
                'details' => [
                    __('Booking Number') => '#'.$this->booking->id,
                    __('Asset') => $assetName ? "{$assetName} ({$assetTag})" : $assetTag,
                    __('Status') => $statusLabel,
                    __('Schedule') => $schedule,
                ],
                'noticeTitle' => $this->action === 'rejected' && filled($this->booking->purpose)
                    ? __('Submitted Purpose')
                    : null,
                'notice' => $this->action === 'rejected' && filled($this->booking->purpose)
                    ? $this->booking->purpose
                    : null,
                'preferencesUrl' => route('notification-preferences.edit'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $_notifiable): array
    {
        $assetTag = $this->booking->asset->tag_code ?? 'Unknown asset';
        $url = route('inventory.bookings.show', $this->booking->id, absolute: false);

        return [
            'event_type' => $this->notificationEventType(),
            'type' => 'booking.status-changed',
            'category' => 'booking',
            'severity' => $this->action === 'rejected' ? 'warning' : 'success',
            'title' => __('Booking status updated'),
            'message' => __('Your booking for asset :tag was :action.', [
                'tag' => $assetTag,
                'action' => $this->action,
            ]),
            'url' => $url,
            'booking_id' => $this->booking->id,
            'action' => $this->action,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
