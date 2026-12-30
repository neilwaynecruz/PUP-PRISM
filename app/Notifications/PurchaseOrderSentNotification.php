<?php

namespace App\Notifications;

use App\Models\PurchaseOrder;
use App\Notifications\Concerns\HasReliableMailDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PurchaseOrderSentNotification extends Notification implements ShouldQueue
{
    use HasReliableMailDelivery;
    use Queueable;

    public int $tries = 0;

    public function __construct(public PurchaseOrder $purchaseOrder)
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

    public function toMail(object $_notifiable): MailMessage
    {
        $this->purchaseOrder->loadMissing(['supplier:id,name', 'lines.product:id,sku,name']);

        $supplierName = $this->purchaseOrder->supplier->name ?? __('Valued Supplier');
        $poNumber = $this->purchaseOrder->po_number;
        $formattedTotal = '₱'.number_format((float) $this->purchaseOrder->total_amount, 2);

        $lineRows = $this->purchaseOrder->lines
            ->map(fn ($line): array => [
                $line->product->sku ?? '—',
                $line->product->name ?? __('Item'),
                (string) $line->qty_ordered,
                '₱'.number_format((float) $line->unit_price, 2),
                '₱'.number_format((float) $line->subtotal, 2),
            ])
            ->values()
            ->all();

        return (new MailMessage)
            ->subject(__('Purchase Order :po — PUP San Juan Campus', ['po' => $poNumber]))
            ->greeting(__('Dear :supplier,', ['supplier' => $supplierName]))
            ->view(['mail.prism-message', 'mail.prism-message-text'], [
                'eyebrow' => __('Purchase Order'),
                'tone' => 'brand',
                'preheader' => __('Purchase Order :po (:total) from PUP San Juan Campus Property & Supply Office.', ['po' => $poNumber, 'total' => $formattedTotal]),
                'headline' => __('Purchase Order :po', ['po' => $poNumber]),
                'introLines' => [
                    __('The Property & Supply Office of Polytechnic University of the Philippines — San Juan Campus has issued a purchase order to your organization.'),
                    __('Please review the order summary below and coordinate delivery scheduling and documentation with our office.'),
                ],
                'detailsHeading' => __('Order Overview'),
                'details' => [
                    __('Purchase Order Number') => $poNumber,
                    __('Supplier') => $supplierName,
                    __('Expected Delivery') => $this->purchaseOrder->expected_delivery_at?->format('M d, Y · g:i A T') ?? __('To be coordinated'),
                    __('Total Order Amount') => $formattedTotal,
                ],
                'table' => $lineRows !== [] ? [
                    'headers' => [__('SKU'), __('Item Description'), __('Qty'), __('Unit Price'), __('Subtotal')],
                    'alignRight' => [2 => true, 3 => true, 4 => true],
                    'rows' => $lineRows,
                    'footnote' => __('All amounts are stated in Philippine Pesos (₱).'),
                ] : null,
                'noticeTitle' => filled($this->purchaseOrder->notes) ? __('Delivery & Order Notes') : null,
                'notice' => filled($this->purchaseOrder->notes) ? $this->purchaseOrder->notes : null,
                'outroLines' => [
                    __('Please reference Purchase Order :po on all delivery receipts, packing lists, and invoices.', ['po' => $poNumber]),
                ],
                'footerNote' => __('Issued via PRISM — Polytechnic University of the Philippines, San Juan Campus (Property & Supply Office).'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $_notifiable): array
    {
        return [
            'type' => 'procurement.purchase-order.sent',
            'category' => 'procurement',
            'severity' => 'info',
            'title' => __('Purchase order sent'),
            'message' => __(':po has been sent to :supplier.', [
                'po' => $this->purchaseOrder->po_number,
                'supplier' => $this->purchaseOrder->supplier->name ?? __('supplier'),
            ]),
            'url' => route('inventory.purchase-orders.show', $this->purchaseOrder, absolute: false),
            'purchase_order_id' => $this->purchaseOrder->id,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
