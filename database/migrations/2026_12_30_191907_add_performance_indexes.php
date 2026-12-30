<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Targeted composite and partial indexes for high-frequency queries across
     * notifications, stock movements, assets, bookings, requisitions, handovers,
     * purchase orders, alerts, audit logs, and forecasting.
     *
     * @var list<array{name: string, table: string, sql: string}>
     */
    private const INDEXES = [
        [
            'name' => 'notifications_notifiable_created_at_idx',
            'table' => 'notifications',
            'sql' => 'CREATE INDEX IF NOT EXISTS notifications_notifiable_created_at_idx ON notifications (notifiable_type, notifiable_id, created_at DESC)',
        ],
        [
            'name' => 'notifications_notifiable_unread_idx',
            'table' => 'notifications',
            'sql' => 'CREATE INDEX IF NOT EXISTS notifications_notifiable_unread_idx ON notifications (notifiable_type, notifiable_id) WHERE read_at IS NULL',
        ],
        [
            'name' => 'stock_movements_type_performed_at_idx',
            'table' => 'stock_movements',
            'sql' => 'CREATE INDEX IF NOT EXISTS stock_movements_type_performed_at_idx ON stock_movements (movement_type, performed_at)',
        ],
        [
            'name' => 'stock_movements_accountable_position_idx',
            'table' => 'stock_movements',
            'sql' => 'CREATE INDEX IF NOT EXISTS stock_movements_accountable_position_idx ON stock_movements (accountable_position_id)',
        ],
        [
            'name' => 'requisition_lines_product_id_idx',
            'table' => 'requisition_lines',
            'sql' => 'CREATE INDEX IF NOT EXISTS requisition_lines_product_id_idx ON requisition_lines (product_id)',
        ],
        [
            'name' => 'assets_status_tag_code_idx',
            'table' => 'assets',
            'sql' => 'CREATE INDEX IF NOT EXISTS assets_status_tag_code_idx ON assets (status, tag_code)',
        ],
        [
            'name' => 'assets_position_status_idx',
            'table' => 'assets',
            'sql' => 'CREATE INDEX IF NOT EXISTS assets_position_status_idx ON assets (position_id, status)',
        ],
        [
            'name' => 'stock_lots_active_expires_at_idx',
            'table' => 'stock_lots',
            'sql' => 'CREATE INDEX IF NOT EXISTS stock_lots_active_expires_at_idx ON stock_lots (expires_at) WHERE qty_remaining > 0 AND expires_at IS NOT NULL',
        ],
        [
            'name' => 'stock_lots_product_fefo_idx',
            'table' => 'stock_lots',
            'sql' => 'CREATE INDEX IF NOT EXISTS stock_lots_product_fefo_idx ON stock_lots (product_id, expires_at, received_at) WHERE qty_remaining > 0',
        ],
        [
            'name' => 'bookings_approved_asset_end_at_idx',
            'table' => 'bookings',
            'sql' => "CREATE INDEX IF NOT EXISTS bookings_approved_asset_end_at_idx ON bookings (asset_id, end_at) WHERE status = 'approved' AND deleted_at IS NULL",
        ],
        [
            'name' => 'bookings_requester_status_end_at_idx',
            'table' => 'bookings',
            'sql' => 'CREATE INDEX IF NOT EXISTS bookings_requester_status_end_at_idx ON bookings (requester_id, status, end_at)',
        ],
        [
            'name' => 'bookings_created_at_desc_idx',
            'table' => 'bookings',
            'sql' => 'CREATE INDEX IF NOT EXISTS bookings_created_at_desc_idx ON bookings (created_at DESC)',
        ],
        [
            'name' => 'requisitions_requester_status_idx',
            'table' => 'requisitions',
            'sql' => 'CREATE INDEX IF NOT EXISTS requisitions_requester_status_idx ON requisitions (requester_id, status)',
        ],
        [
            'name' => 'requisitions_created_at_desc_idx',
            'table' => 'requisitions',
            'sql' => 'CREATE INDEX IF NOT EXISTS requisitions_created_at_desc_idx ON requisitions (created_at DESC)',
        ],
        [
            'name' => 'purchase_orders_status_created_at_idx',
            'table' => 'purchase_orders',
            'sql' => 'CREATE INDEX IF NOT EXISTS purchase_orders_status_created_at_idx ON purchase_orders (status, created_at DESC)',
        ],
        [
            'name' => 'handover_logs_initiated_at_id_desc_idx',
            'table' => 'handover_logs',
            'sql' => 'CREATE INDEX IF NOT EXISTS handover_logs_initiated_at_id_desc_idx ON handover_logs (initiated_at DESC, id DESC)',
        ],
        [
            'name' => 'handover_logs_pending_to_user_idx',
            'table' => 'handover_logs',
            'sql' => 'CREATE INDEX IF NOT EXISTS handover_logs_pending_to_user_idx ON handover_logs (to_user_id) WHERE verified_at IS NULL AND cancelled_at IS NULL',
        ],
        [
            'name' => 'inventory_alerts_active_detected_at_idx',
            'table' => 'inventory_alerts',
            'sql' => 'CREATE INDEX IF NOT EXISTS inventory_alerts_active_detected_at_idx ON inventory_alerts (detected_at DESC) WHERE resolved_at IS NULL',
        ],
        [
            'name' => 'audit_logs_created_at_id_desc_idx',
            'table' => 'audit_logs',
            'sql' => 'CREATE INDEX IF NOT EXISTS audit_logs_created_at_id_desc_idx ON audit_logs (created_at DESC, id DESC)',
        ],
        [
            'name' => 'forecast_snapshots_product_latest_idx',
            'table' => 'forecast_snapshots',
            'sql' => 'CREATE INDEX IF NOT EXISTS forecast_snapshots_product_latest_idx ON forecast_snapshots (product_id, forecast_date DESC, generated_at DESC)',
        ],
        [
            'name' => 'products_origin_id_idx',
            'table' => 'products',
            'sql' => 'CREATE INDEX IF NOT EXISTS products_origin_id_idx ON products (origin_id)',
        ],
        [
            'name' => 'users_position_id_idx',
            'table' => 'users',
            'sql' => 'CREATE INDEX IF NOT EXISTS users_position_id_idx ON users (position_id)',
        ],
    ];

    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            return;
        }

        foreach (self::INDEXES as $index) {
            if (Schema::hasTable($index['table'])) {
                DB::statement($index['sql']);
            }
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            return;
        }

        foreach (self::INDEXES as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index['name']}");
        }
    }
};
