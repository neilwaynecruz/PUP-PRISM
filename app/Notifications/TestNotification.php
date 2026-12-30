<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TestNotification extends Notification
{
    /**
     * @param  array<int, string>  $channels
     */
    public function __construct(
        private readonly array $channels = ['database', 'broadcast'],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = isset($notifiable->name) && is_string($notifiable->name) && trim($notifiable->name) !== ''
            ? $notifiable->name
            : __('PRISM User');

        return (new MailMessage)
            ->subject(__('PRISM test notification'))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('Open Notification Settings'), route('notification-preferences.edit'))
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('System Check'),
                'tone' => 'info',
                'preheader' => __('Your PRISM email notifications are working properly.'),
                'headline' => __('Your notification settings are working'),
                'introLines' => [
                    __('This is a test email requested from your PRISM notification settings.'),
                    __('No action is needed. You can adjust how and when you receive alerts at any time from your account settings.'),
                ],
                'detailsHeading' => __('Delivery Check'),
                'details' => [
                    __('Account') => $recipientName,
                    __('Status') => __('Email delivery active'),
                    __('Sent At') => now()->format('M d, Y · g:i A'),
                ],
                'preferencesUrl' => route('notification-preferences.edit'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $_notifiable): array
    {
        return [
            'event_type' => 'system_test',
            'type' => 'system.test',
            'category' => 'system',
            'severity' => 'info',
            'title' => __('Test notification'),
            'message' => __('Your PRISM notifications are working properly.'),
            'url' => route('notification-preferences.edit', absolute: false),
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
