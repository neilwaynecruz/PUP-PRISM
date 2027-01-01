<?php

namespace App\Services;

use App\Events\InventoryRealtimeMessage;
use App\Models\Attachment;
use App\Models\Booking;
use App\Models\HandoverLog;
use App\Models\InventoryAlert;
use App\Models\InventoryCountLine;
use App\Models\InventoryCountSession;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Requisition;
use App\Models\RequisitionTemplate;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class InventoryRealtimeService
{
    private const ROLE_ADMIN = 'admin';

    private const ROLE_SUPPLY_HEAD = 'supply-head';

    private const ROLE_PROPERTY_CUSTODIAN = 'property-custodian';

    public function requisitionSubmitted(Requisition $requisition): void
    {
        $this->dispatch(
            entity: 'requisition',
            action: 'submitted',
            title: __('New request submitted'),
            message: __('Request #:id is ready for review.', ['id' => $requisition->id]),
            roles: [self::ROLE_ADMIN, self::ROLE_SUPPLY_HEAD],
            modules: ['dashboard', 'requisitions', 'audit-logs'],
            userIds: [(int) $requisition->requester_id],
            url: route('inventory.requisitions.show', $requisition, absolute: false),
            context: [
                'requisition_id' => $requisition->id,
                'requester_id' => $requisition->requester_id,
                'status' => $requisition->status->value,
            ],
        );
    }

    public function requisitionStatusChanged(Requisition $requisition, string $action): void
    {
        $this->dispatch(
            entity: 'requisition',
            action: $action,
            title: __('Request updated'),
            message: __('Request #:id was :action.', ['id' => $requisition->id, 'action' => $action === 'issued' ? __('released') : $action]),
            roles: [self::ROLE_ADMIN, self::ROLE_SUPPLY_HEAD],
            modules: ['dashboard', 'requisitions', 'audit-logs'],
            userIds: [(int) $requisition->requester_id],
            url: route('inventory.requisitions.show', $requisition, absolute: false),
            context: [
                'requisition_id' => $requisition->id,
                'requester_id' => $requisition->requester_id,
                'status' => $requisition->status->value,
            ],
        );
    }

    public function bookingSubmitted(Booking $booking): void
    {
        $this->dispatch(
            entity: 'booking',
            action: 'submitted',
            title: __('New booking request'),
            message: __('Booking #:id is waiting for review.', ['id' => $booking->id]),
            roles: [self::ROLE_ADMIN, self::ROLE_PROPERTY_CUSTODIAN],
            modules: ['dashboard', 'bookings', 'assets', 'handover', 'audit-logs'],
            userIds: [(int) $booking->requester_id],
            url: route('inventory.bookings.show', $booking->id, absolute: false),
            context: [
                'booking_id' => $booking->id,
                'requester_id' => $booking->requester_id,
                'status' => $booking->status->value,
            ],
        );
    }

    public function bookingStatusChanged(Booking $booking, string $action): void
    {
        $this->dispatch(
            entity: 'booking',
            action: $action,
            title: __('Booking updated'),
            message: __('Booking #:id was :action.', ['id' => $booking->id, 'action' => $action]),
            roles: [self::ROLE_ADMIN, self::ROLE_PROPERTY_CUSTODIAN],
            modules: ['dashboard', 'bookings', 'assets', 'handover', 'audit-logs'],
            userIds: [(int) $booking->requester_id],
            url: route('inventory.bookings.show', $booking->id, absolute: false),
            context: [
                'booking_id' => $booking->id,
                'requester_id' => $booking->requester_id,
                'status' => $booking->status->value,
            ],
        );
    }

    public function stockReceived(Product $product, ?int $onHandQuantity, int $delta): void
    {
        $this->invalidate(['assets', 'products', 'bookings'], [self::ROLE_PROPERTY_CUSTODIAN]);
        $this->dispatch(
            entity: 'stock',
            action: 'received',
            title: __('Stock received'),
            message: __('Stock for :sku increased.', ['sku' => $product->sku]),
            roles: [self::ROLE_ADMIN, self::ROLE_SUPPLY_HEAD],
            modules: ['dashboard', 'products', 'receiving', 'purchase-orders', 'assets', 'requisitions', 'movements', 'forecasting', 'audit-logs'],
            url: route('inventory.products.show', $product, absolute: false),
            context: [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'delta' => $delta,
                'on_hand_qty' => $onHandQuantity,
            ],
        );
    }

    public function stockIssued(Product $product, int $onHandQuantity, int $delta, ?int $requisitionId = null): void
    {
        $this->invalidate(['products', 'requisitions'], [self::ROLE_PROPERTY_CUSTODIAN]);
        $this->dispatch(
            entity: 'stock',
            action: 'issued',
            title: __('Stock released'),
            message: __('Stock for :sku decreased.', ['sku' => $product->sku]),
            roles: [self::ROLE_ADMIN, self::ROLE_SUPPLY_HEAD],
            modules: ['dashboard', 'products', 'requisitions', 'receiving', 'movements', 'forecasting', 'audit-logs'],
            url: route('inventory.products.show', $product, absolute: false),
            context: [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'delta' => $delta,
                'on_hand_qty' => $onHandQuantity,
                'requisition_id' => $requisitionId,
            ],
        );
    }

    public function handoverInitiated(HandoverLog $handoverLog): void
    {
        $this->dispatch(
            entity: 'handover',
            action: 'initiated',
            title: __('Asset handover started'),
            message: __('A handover verification request was sent.'),
            roles: [self::ROLE_ADMIN, self::ROLE_PROPERTY_CUSTODIAN],
            modules: ['dashboard', 'handover', 'audit-logs'],
            url: route('inventory.handover.index', absolute: false),
            context: [
                'handover_log_id' => $handoverLog->id,
                'asset_id' => $handoverLog->asset_id,
                'to_user_id' => $handoverLog->to_user_id,
            ],
        );
    }

    public function handoverVerified(HandoverLog $handoverLog): void
    {
        $this->dispatch(
            entity: 'handover',
            action: 'verified',
            title: __('Asset handover completed'),
            message: __('A handover was completed and custody was updated.'),
            roles: [self::ROLE_ADMIN, self::ROLE_PROPERTY_CUSTODIAN],
            modules: ['dashboard', 'handover', 'movements', 'audit-logs'],
            url: route('inventory.handover.receipt', $handoverLog, absolute: false),
            context: [
                'handover_log_id' => $handoverLog->id,
                'asset_id' => $handoverLog->asset_id,
                'verified_by' => $handoverLog->verified_by,
            ],
        );
    }

    public function handoverReturned(HandoverLog $handoverLog): void
    {
        $this->dispatch(
            entity: 'handover',
            action: 'returned',
            title: __('Asset returned'),
            message: __('A handed-over asset was returned to the Property & Supply Office.'),
            roles: [self::ROLE_ADMIN, self::ROLE_PROPERTY_CUSTODIAN],
            modules: ['dashboard', 'handover', 'assets', 'movements', 'audit-logs'],
            url: route('inventory.handover.receipt', $handoverLog, absolute: false),
            context: [
                'handover_log_id' => $handoverLog->id,
                'asset_id' => $handoverLog->asset_id,
                'returned_by' => $handoverLog->returned_by,
            ],
        );
    }

    public function purchaseOrderUpdated(PurchaseOrder $purchaseOrder, string $action): void
    {
        $this->dispatch(
            entity: 'purchase_order',
            action: $action,
            title: __('Purchase order updated'),
            message: __('Purchase order :po was :action.', ['po' => $purchaseOrder->po_number, 'action' => $action]),
            roles: [self::ROLE_ADMIN, self::ROLE_SUPPLY_HEAD],
            modules: ['dashboard', 'purchase-orders', 'forecasting', 'products', 'receiving', 'audit-logs'],
            url: route('inventory.purchase-orders.show', $purchaseOrder, absolute: false),
            context: [
                'purchase_order_id' => $purchaseOrder->id,
                'po_number' => $purchaseOrder->po_number,
                'status' => $purchaseOrder->status->value,
            ],
        );
    }

    public function assetOperationUpdated(int $assetId, string $action, ?string $message = null): void
    {
        $this->dispatch(
            entity: 'asset',
            action: $action,
            title: __('Asset status updated'),
            message: $message ?? __('A change to an asset was recorded.'),
            roles: [self::ROLE_ADMIN, self::ROLE_PROPERTY_CUSTODIAN],
            modules: ['dashboard', 'assets', 'movements', 'audit-logs'],
            url: route('inventory.assets.show', $assetId, absolute: false),
            context: [
                'asset_id' => $assetId,
            ],
        );
    }

    public function physicalCountUpdated(InventoryCountSession $session, string $action): void
    {
        $this->dispatch(
            entity: 'physical_count',
            action: $action,
            title: __('Physical count updated'),
            message: __('Physical count :ref was :action.', ['ref' => $session->reference_no, 'action' => $action]),
            roles: [self::ROLE_ADMIN],
            modules: ['counts', 'audit-logs'],
            userIds: $this->countParticipants($session),
            url: route('inventory.counts.show', $session, absolute: false),
            context: [
                'session_id' => $session->id,
                'reference_no' => $session->reference_no,
                'status' => $session->status->value,
            ],
        );
    }

    public function supplierUpdated(Supplier $supplier, string $action): void
    {
        $this->dispatch(
            entity: 'supplier',
            action: $action,
            title: __('Supplier updated'),
            message: __('Supplier :name was :action.', ['name' => $supplier->name, 'action' => $action]),
            roles: [self::ROLE_ADMIN, self::ROLE_SUPPLY_HEAD],
            modules: ['suppliers', 'purchase-orders', 'audit-logs'],
            url: route('inventory.suppliers.index', absolute: false),
            context: [
                'supplier_id' => $supplier->id,
            ],
        );
    }

    public function alertUpdated(InventoryAlert $alert, string $action): void
    {
        $this->dispatch(
            entity: 'alert',
            action: $action,
            title: __('Alert updated'),
            message: __('Alert #:id was :action.', ['id' => $alert->id, 'action' => $action]),
            roles: [self::ROLE_ADMIN, self::ROLE_SUPPLY_HEAD],
            modules: ['dashboard', 'admin-alerts', 'forecasting', 'audit-logs'],
            url: route('admin.alerts.index', absolute: false),
            context: [
                'alert_id' => $alert->id,
                'type' => $alert->type,
            ],
        );
    }

    /**
     * @param  list<string>  $modules
     * @param  list<string>  $roles
     * @param  list<int>  $userIds
     */
    public function invalidate(array $modules, array $roles = [], array $userIds = []): void
    {
        $this->dispatch('inventory', 'changed', '', '', $roles, $modules, userIds: $userIds);
    }

    /** @param list<Model|null> $models */
    public function auditedChanges(array $models): void
    {
        $admin = [self::ROLE_ADMIN];
        $supply = [self::ROLE_ADMIN, self::ROLE_SUPPLY_HEAD];
        $custody = [self::ROLE_ADMIN, self::ROLE_PROPERTY_CUSTODIAN];
        $staff = [self::ROLE_ADMIN, self::ROLE_SUPPLY_HEAD, self::ROLE_PROPERTY_CUSTODIAN];
        $audiences = [];

        foreach ($models as $model) {
            if ($model instanceof Attachment) {
                $model = $model->attachable;
            }

            [$modules, $roles] = match ($model ? class_basename($model) : '') {
                'Product' => [['products', 'dashboard', 'receiving', 'purchase-orders', 'requisitions', 'forecasting', 'trash', 'search'], $staff],
                'Asset', 'AssetMaintenance', 'AssetTransfer', 'AssetLifecycleEvent' => [['assets', 'dashboard', 'bookings', 'handover', 'movements', 'search'], $staff],
                'Supplier' => [['suppliers', 'products', 'purchase-orders', 'dashboard', 'search'], $supply],
                'PurchaseOrder' => [['purchase-orders', 'receiving', 'dashboard', 'suppliers'], $supply],
                'Booking' => [['bookings', 'dashboard', 'trash'], $custody],
                'Requisition' => [['requisitions', 'dashboard', 'trash'], $staff],
                'RequisitionTemplate' => [['requisitions'], []],
                'HandoverLog' => [['handover', 'dashboard', 'assets', 'bookings'], $custody],
                'InventoryCountSession', 'InventoryCountLine' => [['counts'], $admin],
                'StockMovement' => [['movements', 'dashboard', 'products', 'receiving', 'requisitions', 'forecasting'], $supply],
                'InventoryAlert', 'ForecastProfile', 'ForecastSnapshot' => [['admin-alerts', 'forecasting', 'dashboard'], $supply],
                'Category', 'Origin', 'UnitOfMeasurement' => [['master-data', 'products', 'purchase-orders', 'search'], $staff],
                'Department', 'Position', 'Location' => [['master-data', 'assets', 'counts', 'handover', 'movements', 'admin-users', 'search'], $staff],
                'User' => [['admin-users'], $admin],
                default => [[], []],
            };

            $userIds = match (true) {
                $model instanceof InventoryCountSession => $this->countParticipants($model),
                $model instanceof InventoryCountLine && $model->session instanceof InventoryCountSession => $this->countParticipants($model->session),
                $model instanceof HandoverLog && $model->to_user_id !== null => [(int) $model->to_user_id],
                ($model instanceof Booking || $model instanceof Requisition) && $model->requester_id !== null => [(int) $model->requester_id],
                $model instanceof RequisitionTemplate => [(int) $model->user_id],
                default => [],
            };

            if ($model instanceof User) {
                $audiences['user:'.$model->id] = [['account', 'settings'], [], [(int) $model->id]];
            }

            if ($modules !== [] && ($roles !== [] || $userIds !== [])) {
                sort($userIds);
                $key = implode(',', $roles).'|'.implode(',', $userIds);
                $audiences[$key] ??= [[], $roles, $userIds];
                $audiences[$key][0] = array_values(array_unique([...$audiences[$key][0], ...$modules]));
            }
        }

        if (collect($audiences)->contains(static fn (array $audience): bool => in_array('dashboard', $audience[0], true))) {
            app(DashboardStatsCache::class)->invalidate();
        }

        foreach ($audiences as [$modules, $roles, $userIds]) {
            $this->invalidate($modules, $roles, $userIds);
        }

        $this->invalidate(['audit-logs'], $admin);
    }

    /** @return list<int> */
    private function countParticipants(InventoryCountSession $session): array
    {
        return array_values(array_unique(array_map('intval', array_filter([$session->created_by, $session->assigned_to]))));
    }

    /**
     * @param  list<string>  $roles
     * @param  list<string>  $modules
     * @param  array<string, mixed>  $context
     */
    private function dispatch(
        string $entity,
        string $action,
        string $title,
        string $message,
        array $roles,
        array $modules,
        ?string $url = null,
        array $context = [],
        array $userIds = [],
    ): void {
        event(new InventoryRealtimeMessage(
            entity: $entity,
            action: $action,
            title: $title,
            message: $message,
            roles: $roles,
            modules: $modules,
            url: $url,
            context: $context,
            userIds: $userIds,
        ));
    }
}
