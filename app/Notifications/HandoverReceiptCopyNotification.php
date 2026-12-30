<?php

namespace App\Notifications;

use App\Models\HandoverLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class HandoverReceiptCopyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(public int $handoverLogId) {}

    /**
     * @return list<string>
     */
    public function via(object $_notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $_notifiable): MailMessage
    {
        $handover = HandoverLog::query()
            ->with([
                'asset:id,tag_code,product_id',
                'asset.product:id,name,sku',
                'fromUser:id,name',
                'toUser:id,name,email',
                'fromPosition:id,title,department_id',
                'fromPosition.department:id,name',
                'toPosition:id,title,department_id',
                'toPosition.department:id,name',
            ])
            ->find($this->handoverLogId);

        $recipientName = $handover?->recipientDisplayName() ?? __('Recipient');
        $assetName = $handover !== null && $handover->asset !== null && $handover->asset->product !== null
            ? $handover->asset->product->name
            : __('Campus Property');
        $assetTag = $handover !== null && $handover->asset !== null ? $handover->asset->tag_code : null;
        $releasedBy = $handover !== null && $handover->fromUser !== null
            ? $handover->fromUser->name
            : __('Property & Supply Office');
        $officeOrDepartment = $handover?->recipientDisplayDepartment();
        $roleOrTitle = $handover?->recipientDisplayPosition();
        $recipientRoleLine = collect([$roleOrTitle, $officeOrDepartment])->filter()->implode(' — ') ?: null;
        $recordedAt = $handover?->verified_at?->timezone(config('app.timezone'))->format('M d, Y · g:i A') ?? now()->format('M d, Y · g:i A');
        $proofLabel = $handover?->proofLabel() ?? 'Quick Record (No Signature)';

        $subject = $assetTag
            ? __('Handover Confirmation Receipt (:tag) — PUP San Juan PRISM', ['tag' => $assetTag])
            : __('Handover Confirmation Receipt — PUP San Juan PRISM');

        $details = [
            __('Reference Number') => '#'.$this->handoverLogId,
            __('Item') => $assetName,
            __('Asset Tag') => $assetTag,
            __('Received By') => $recipientName,
            __('Office / Role') => $recipientRoleLine,
            __('Released By') => $releasedBy,
            __('Date & Time Recorded') => $recordedAt,
            __('Proof of Receipt') => $proofLabel,
        ];

        if (filled($handover?->notes)) {
            $details[__('Notes')] = (string) $handover->notes;
        }

        return (new MailMessage)
            ->subject($subject)
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Handover Confirmation'),
                'tone' => 'success',
                'preheader' => __('Your copy of the PUP San Juan Campus property handover receipt.'),
                'headline' => __('Property handover receipt copy'),
                'introLines' => [
                    __('This email confirms that the campus property item listed below has been handed over to you by the PUP San Juan Campus Property & Supply Office.'),
                    __('No action or sign-in is required. Please keep this confirmation for your personal records and coordinate with the Property & Supply Office when returning the item.'),
                ],
                'detailsHeading' => __('Handover Summary'),
                'details' => $details,
                'noticeTitle' => __('Internal Accountability Notice'),
                'notice' => __('For internal responsibility only. This confirmation records internal property custody within PUP San Juan Campus and does not replace external legal contracts or formal Property Acknowledgement Receipt (PAR) filings.'),
                'outroLines' => [
                    __('If any detail above looks incorrect, please contact the Property & Supply Office right away so we can update the record.'),
                ],
            ]);
    }
}
