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

class BookingSubmittedNotification extends Notification implements ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;
    use ResolvesViaNotificationPreferences;

    public int $tries = 0;

    public function __construct(
        public Booking $booking,
    ) {
        $this->initializeMailDelivery();
    }

    public function notificationEventType(): string
    {
        return NotificationEventType::BookingSubmitted->value;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->booking->loadMissing(['asset.product:id,name', 'requester:id,name,email']);

        $recipientName = isset($notifiable->name) && is_string($notifiable->name) && trim($notifiable->name) !== ''
            ? $notifiable->name
            : __('Reviewer');
        $requesterName = $this->booking->requester->name ?? __('A staff member');
        $assetTag = $this->booking->asset->tag_code ?? __('Unknown asset');
        $assetName = $this->booking->asset?->product?->name;
        $url = route('inventory.bookings.show', $this->booking->id);

        $schedule = trim(sprintf(
            '%s to %s',
            $this->booking->start_at?->format('M d, Y · g:i A') ?? '—',
            $this->booking->end_at?->format('M d, Y · g:i A T') ?? '—',
        ));

        return (new MailMessage)
            ->subject(__('New equipment booking request — :tag', ['tag' => $assetTag]))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('Review Booking Request'), $url)
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Equipment Booking'),
                'tone' => 'info',
                'preheader' => __(':name requested to reserve :tag.', ['name' => $requesterName, 'tag' => $assetTag]),
                'headline' => __('New equipment booking request'),
                'introLines' => [
                    __(':name has requested to book a campus asset in PRISM. Please review the schedule and approve or decline the request.', ['name' => $requesterName]),
                ],
                'detailsHeading' => __('Booking Summary'),
                'details' => [
                    __('Booking Number') => '#'.$this->booking->id,
                    __('Asset') => $assetName ? "{$assetName} ({$assetTag})" : $assetTag,
                    __('Requested By') => $requesterName,
                    __('Schedule') => $schedule,
                    __('Purpose') => filled($this->booking->purpose) ? $this->booking->purpose : null,
                ],
                'preferencesUrl' => route('notification-preferences.edit'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $_notifiable): array
    {
        $requesterName = $this->booking->requester->name ?? 'A user';
        $assetTag = $this->booking->asset->tag_code ?? 'Unknown asset';
        $url = route('inventory.bookings.show', $this->booking->id, absolute: false);

        return [
            'event_type' => $this->notificationEventType(),
            'type' => 'booking.submitted',
            'category' => 'booking',
            'severity' => 'info',
            'title' => __('New booking request'),
            'message' => __(':name asked to book asset :tag.', [
                'name' => $requesterName,
                'tag' => $assetTag,
            ]),
            'url' => $url,
            'booking_id' => $this->booking->id,
            'requester_id' => $this->booking->requester_id,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
