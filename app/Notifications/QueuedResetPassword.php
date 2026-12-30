<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\HasReliableMailDelivery;
use App\Services\Operations\EmailDeliveryService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Password;

class QueuedResetPassword extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;

    public int $tries = 0;

    private string $url;

    public function __construct(string $token, private string $email, User $user)
    {
        parent::__construct($token);
        $this->initializeMailDelivery();
        $this->url = parent::resetUrl($user);
        $broker = config('auth.defaults.passwords');
        $this->mailDeadline = now()->addMinutes((int) config("auth.passwords.{$broker}.expire", 60))->subMinute()->getTimestamp();
    }

    public function toMail($notifiable): MailMessage
    {
        $recipientName = $notifiable instanceof User && filled($notifiable->name)
            ? $notifiable->name
            : __('User');
        $broker = config('auth.defaults.passwords');
        $expireMinutes = (int) config("auth.passwords.{$broker}.expire", 60);
        $url = $this->resetUrl($notifiable);

        return (new MailMessage)
            ->subject(__('Reset your PRISM password'))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('Reset Password'), $url)
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Password Reset'),
                'tone' => 'warning',
                'preheader' => __('Use this secure link to choose a new password for your PRISM account.'),
                'headline' => __('Reset your password'),
                'introLines' => [
                    __('We received a request to reset the password for your PRISM account.'),
                    __('Select the button below to choose a new password. For your security, this link can only be used once and expires automatically.'),
                ],
                'detailsHeading' => __('Request Details'),
                'details' => [
                    __('Account Email') => $this->email,
                    __('Link Expires In') => trans_choice('{1} :count minute|[2,*] :count minutes', $expireMinutes, ['count' => $expireMinutes]),
                ],
                'noticeTitle' => __('Security Notice'),
                'notice' => __('If you did not request a password reset, you can safely ignore this email. Your current password will remain unchanged.'),
                'outroLines' => [
                    __('If the link has already expired, return to the PRISM sign-in page and select "Forgot password?" to request a fresh link.'),
                ],
            ]);
    }

    protected function resetUrl($notifiable): string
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

        if (! $notifiable->is_active || $notifiable->getEmailForPasswordReset() !== $this->email || ! Password::tokenExists($notifiable, $this->token)) {
            return app(EmailDeliveryService::class)->skip($notifiable, $this, 'superseded');
        }

        return true;
    }
}
