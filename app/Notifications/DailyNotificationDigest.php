<?php

namespace App\Notifications;

use App\Notifications\Concerns\HasReliableMailDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class DailyNotificationDigest extends Notification implements ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;

    public int $tries = 0;

    /**
     * @param  Collection<int, DatabaseNotification>  $entries
     */
    public function __construct(public Collection $entries)
    {
        $this->initializeMailDelivery();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $_notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = isset($notifiable->name) && is_string($notifiable->name) && trim($notifiable->name) !== ''
            ? $notifiable->name
            : __('User');
        $totalCount = $this->entries->count();
        $digestDate = now()->format('M d, Y');

        $digestItems = $this->entries
            ->take(25)
            ->map(function (DatabaseNotification $entry): array {
                $data = $entry->getAttribute('data');
                $data = is_array($data) ? $data : [];
                $rawUrl = is_string($data['url'] ?? null) ? $data['url'] : null;
                $resolvedUrl = $rawUrl !== null && $rawUrl !== ''
                    ? (str_starts_with($rawUrl, 'http://') || str_starts_with($rawUrl, 'https://') ? $rawUrl : url($rawUrl))
                    : null;

                return [
                    'title' => (string) ($data['title'] ?? __('Notification')),
                    'body' => (string) ($data['message'] ?? ''),
                    'severity' => (string) ($data['severity'] ?? 'info'),
                    'url' => $resolvedUrl,
                    'timestamp' => $entry->created_at?->format('M d, Y · g:i A T'),
                ];
            })
            ->values()
            ->all();

        $overflowCount = max(0, $totalCount - count($digestItems));

        return (new MailMessage)
            ->subject(__('Your PRISM daily summary — :date', ['date' => $digestDate]))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->action(__('Open PRISM Dashboard'), route('dashboard'))
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Daily Summary'),
                'tone' => 'brand',
                'preheader' => trans_choice('{0} Your daily PRISM activity summary.|{1} You have 1 update in your daily PRISM summary.|[2,*] You have :count updates in your daily PRISM summary.', $totalCount, ['count' => $totalCount]),
                'headline' => __('Your daily PRISM notification digest'),
                'introLines' => [
                    $totalCount > 0
                        ? trans_choice(
                            '{1} Here is a summary of 1 notification recorded in PRISM over the past 24 hours.|[2,*] Here is a summary of :count notifications recorded in PRISM over the past 24 hours.',
                            $totalCount,
                            ['count' => $totalCount],
                        )
                        : __('There were no new notifications recorded in PRISM over the past 24 hours.'),
                ],
                'digestItems' => $digestItems,
                'noticeTitle' => $overflowCount > 0 ? __('Additional Updates Available') : null,
                'notice' => $overflowCount > 0
                    ? trans_choice(
                        '{1} Showing the latest 25 notifications. Open your PRISM Notification Center to view 1 more update.|[2,*] Showing the latest 25 notifications. Open your PRISM Notification Center to view :count more updates.',
                        $overflowCount,
                        ['count' => $overflowCount],
                    )
                    : null,
                'outroLines' => [
                    __('Select any item above or open your dashboard to review details and take action.'),
                ],
                'preferencesUrl' => route('notification-preferences.edit'),
            ]);
    }
}
