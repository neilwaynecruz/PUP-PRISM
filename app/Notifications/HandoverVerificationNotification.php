<?php

namespace App\Notifications;

use App\Enums\NotificationEventType;
use App\Models\HandoverLog;
use App\Models\User;
use App\Notifications\Concerns\HasReliableMailDelivery;
use App\Notifications\Concerns\ResolvesViaNotificationPreferences;
use App\Services\Operations\EmailDeliveryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class HandoverVerificationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;
    use ResolvesViaNotificationPreferences { via as preferredChannels; }

    public int $tries = 0;

    public function __construct(
        public int $handoverLogId,
        public string $token,
    ) {
        $this->initializeMailDelivery();
    }

    public function notificationEventType(): string
    {
        return NotificationEventType::HandoverVerification->value;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return array_values(array_unique(['mail', ...$this->preferredChannels($notifiable)]));
    }

    protected function mailQueue(): string
    {
        return 'security';
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        if ($channel !== 'mail') {
            return true;
        }

        if (now()->getTimestamp() >= $this->mailDeadline) {
            return app(EmailDeliveryService::class)->skip($notifiable, $this, 'expired');
        }

        $handover = HandoverLog::query()->find($this->handoverLogId);
        if (! $notifiable->is_active || $handover === null || ! $handover->isPending()
            || $handover->to_user_id !== $notifiable->id
            || ! hash_equals((string) $handover->verification_token_hash, hash('sha256', $this->token))) {
            return app(EmailDeliveryService::class)->skip($notifiable, $this, 'superseded');
        }

        return true;
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        /** @var string $url */
        $url = route('inventory.handover.verify', [
            'handoverLog' => $this->handoverLogId,
            'token' => $this->token,
        ]);

        $recipientName = $notifiable instanceof User && filled($notifiable->name)
            ? $notifiable->name
            : __('Recipient');

        $handover = HandoverLog::query()
            ->with([
                'asset:id,tag_code,product_id',
                'asset.product:id,name',
                'fromUser:id,name',
                'toPosition:id,title,department_id',
                'toPosition.department:id,name',
            ])
            ->find($this->handoverLogId);

        $assetName = $handover?->asset?->product?->name;
        $assetTag = $handover?->asset?->tag_code;
        $senderName = $handover?->fromUser?->name;
        $targetPosition = $handover?->toPosition
            ? trim($handover->toPosition->title.($handover->toPosition->department ? ' — '.$handover->toPosition->department->name : ''))
            : null;

        $subject = $assetTag
            ? __('Action required: Verify property handover (:tag)', ['tag' => $assetTag])
            : __('Action required: Verify your property handover');

        return (new MailMessage)
            ->subject($subject)
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('Review & Verify Handover'), $url)
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Action Required'),
                'tone' => 'brand',
                'preheader' => __('Please review and sign your pending campus property handover in PRISM.'),
                'headline' => __('Property handover awaiting your verification'),
                'introLines' => [
                    __('A Property Custodian has initiated a property handover assigning a campus asset to you in PRISM.'),
                    __('Please review the item details below and sign in with your own verified PRISM account to confirm receipt and accept custody. You can also open "My Handovers" directly after signing in.'),
                ],
                'detailsHeading' => __('Handover Details'),
                'details' => [
                    __('Reference Number') => '#'.$this->handoverLogId,
                    __('Asset') => $assetName,
                    __('Asset Tag') => $assetTag,
                    __('Released By') => $senderName,
                    __('Assigned Position') => $targetPosition,
                ],
                'noticeTitle' => __('Important Accountability Notice'),
                'notice' => __('Only the named recipient may sign and accept this handover. If a newer verification email is sent, always use the latest email. Cancelled handovers cannot be accepted. This record is for internal PUP San Juan Campus property accountability only and does not replace external legal contracts.'),
                'preferencesUrl' => route('notification-preferences.edit'),
            ]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $_notifiable): array
    {
        return [
            'event_type' => $this->notificationEventType(),
            'type' => 'handover.verification-required',
            'category' => 'handover',
            'severity' => 'info',
            'title' => __('Handover needs your verification'),
            'message' => __('An asset handover is waiting for your review. Open My handovers to review it. The email may be delayed.'),
            'url' => route('inventory.handover.mine'),
            'handover_log_id' => $this->handoverLogId,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
