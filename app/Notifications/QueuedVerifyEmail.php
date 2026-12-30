<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\HasReliableMailDelivery;
use App\Services\Operations\EmailDeliveryService;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class QueuedVerifyEmail extends VerifyEmail implements ShouldBeEncrypted, ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;

    public int $tries = 0;

    private string $url;

    public function __construct(private string $email, User $user)
    {
        $this->initializeMailDelivery();
        $this->url = parent::verificationUrl($user);
        $this->mailDeadline = now()->addMinutes((int) config('auth.verification.expire', 60))->subMinute()->getTimestamp();
    }

    public function toMail($notifiable): MailMessage
    {
        $recipientName = $notifiable instanceof User && filled($notifiable->name)
            ? $notifiable->name
            : __('User');
        $expireMinutes = (int) config('auth.verification.expire', 60);
        $url = $this->verificationUrl($notifiable);

        return (new MailMessage)
            ->subject(__('Verify your email address — PRISM'))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('Verify Email Address'), $url)
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Account Security'),
                'tone' => 'brand',
                'preheader' => __('Confirm your email address to activate full access to PRISM.'),
                'headline' => __('Verify your email address'),
                'introLines' => [
                    __('Please confirm that this email address belongs to your PRISM account at PUP San Juan Campus.'),
                    __('Verifying your email ensures you can securely sign in, receive important property and supply updates, and confirm asset handovers.'),
                ],
                'detailsHeading' => __('Verification Summary'),
                'details' => [
                    __('Account Email') => $this->email,
                    __('Link Valid For') => trans_choice('{1} :count minute|[2,*] :count minutes', $expireMinutes, ['count' => $expireMinutes]),
                ],
                'noticeTitle' => __('Did not request this?'),
                'notice' => __('If you did not create a PRISM account or update your email address, no further action is required and you may safely ignore this message.'),
                'outroLines' => [
                    __('If the verification link expires, sign in to PRISM and request a new verification email at any time.'),
                ],
            ]);
    }

    protected function verificationUrl($notifiable): string
    {
        return $this->url;
    }

    protected function mailQueue(): string
    {
        return 'security';
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        if (now()->getTimestamp() >= $this->mailDeadline) {
            return app(EmailDeliveryService::class)->skip($notifiable, $this, 'expired');
        }

        if (! $notifiable->is_active || $notifiable->hasVerifiedEmail() || $notifiable->getEmailForVerification() !== $this->email) {
            return app(EmailDeliveryService::class)->skip($notifiable, $this, 'superseded');
        }

        return true;
    }
}
