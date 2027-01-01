// Only server-owned props belong here. Keep form defaults, tokens and print snapshots out.
const pageProps: Record<string, Record<string, string[]>> = {
    Dashboard: {
        dashboard: [
            'alerts',
            'forecastSummary',
            'lowStock',
            'unserviceableAssets',
            'kpiSummary',
            'nearExpiryLots',
            'expiredLots',
            'custodianSummary',
            'assetStatusCounts',
            'receivingTrends',
            'issuingTrends',
            'requisitionSummary',
            'bookingSummary',
            'purchaseOrderSummary',
            'supplierPerformance',
            'assetConditionSummary',
            'recentlyDeleted',
        ],
    },
    'inventory/products/Index': {
        products: ['products'],
        'master-data': ['categories', 'origins', 'unitsOfMeasurement'],
        suppliers: ['suppliers'],
    },
    'inventory/products/Show': {
        products: ['product', 'stockMovements', 'can', 'isDeleted'],
        forecasting: ['forecast'],
    },
    'inventory/products/Create': {
        'master-data': ['categories', 'origins', 'unitsOfMeasurement'],
        suppliers: ['suppliers'],
    },
    'inventory/products/Edit': {
        products: ['productVersion'],
        'master-data': ['categories', 'origins', 'unitsOfMeasurement'],
        suppliers: ['suppliers'],
    },
    'inventory/products/Trash': { trash: ['products', 'deleters'] },
    'inventory/assets/Index': {
        assets: ['assets'],
        'master-data': ['locations'],
    },
    'inventory/assets/Show': {
        assets: ['asset', 'can'],
        'master-data': ['locations', 'positions'],
        'admin-users': ['users'],
    },
    'inventory/suppliers/Index': { suppliers: ['suppliers', 'can'] },
    'inventory/suppliers/Show': {
        suppliers: ['supplier', 'can'],
        products: ['products'],
        'purchase-orders': ['recentPurchaseOrders'],
    },
    'inventory/purchase-orders/Index': {
        'purchase-orders': ['purchaseOrders', 'can'],
        suppliers: ['suppliers'],
    },
    'inventory/purchase-orders/Create': {
        products: ['products'],
        suppliers: ['suppliers'],
    },
    'inventory/purchase-orders/Show': {
        'purchase-orders': ['purchaseOrder', 'can'],
    },
    'inventory/receiving/Index': {
        products: ['products'],
        'purchase-orders': ['purchaseOrders'],
        receiving: ['products', 'purchaseOrders'],
    },
    'inventory/requisitions/Index': {
        requisitions: ['requisitions', 'statusCounts', 'templates', 'can'],
    },
    'inventory/requisitions/Show': {
        requisitions: ['requisition', 'can', 'isDeleted'],
    },
    'inventory/requisitions/Trash': { trash: ['requisitions', 'deleters'] },
    'inventory/bookings/Index': {
        bookings: [
            'assets',
            'calendar_events',
            'approval_queue',
            'bookings',
            'can',
        ],
    },
    'inventory/bookings/Show': { bookings: ['booking', 'can', 'isDeleted'] },
    'inventory/bookings/Trash': { trash: ['bookings', 'deleters'] },
    'inventory/handover/Initiate': {
        handover: [
            'recent',
            'counts',
            'assetOptions',
            'selectedAsset',
            'selectedAssetMissing',
            'manualRecipientSuggestions',
        ],
        'admin-users': ['users'],
        assets: ['assetOptions', 'selectedAsset', 'selectedAssetMissing'],
    },
    'inventory/handover/Mine': { handover: ['handovers', 'can_manage'] },
    'inventory/counts/Index': {
        counts: ['sessions'],
        'master-data': ['locations'],
        products: ['products'],
        assets: ['assets'],
        'admin-users': ['users'],
    },
    'inventory/counts/Show': {
        counts: ['session', 'can', 'observationVersions'],
    },
    'inventory/movements/Index': {
        movements: ['movements'],
        products: ['products'],
        'admin-users': ['users'],
    },
    'inventory/AuditLog': { 'audit-logs': ['logs', 'alerts', 'filterOptions'] },
    'inventory/forecasting/Index': {
        forecasting: [
            'forecastSummary',
            'products',
            'optimization',
            'expiringLots',
        ],
    },
    'inventory/forecasting/Show': {
        forecasting: [
            'product',
            'forecast',
            'profile',
            'optimization',
            'backtest',
            'confidenceExplanation',
        ],
    },
    'inventory/Trash': { trash: ['items'] },
    'admin/alerts/Index': {
        'admin-alerts': ['alerts', 'types', 'summary'],
        'admin-users': ['operators'],
    },
    'admin/categories/Index': { 'master-data': ['categories', 'can'] },
    'admin/departments/Index': { 'master-data': ['departments', 'can'] },
    'admin/Locations/Index': {
        'master-data': ['locations', 'departments', 'parentLocations'],
    },
    'admin/origins/Index': { 'master-data': ['origins', 'can'] },
    'admin/positions/Index': {
        'master-data': ['positions', 'departments', 'can'],
    },
    'admin/positions/Create': { 'master-data': ['departments'] },
    'admin/positions/Edit': {
        'master-data': ['departments', 'usage', 'impactWarnings'],
    },
    'admin/categories/Edit': { 'master-data': ['usage', 'impactWarnings'] },
    'admin/departments/Edit': { 'master-data': ['usage', 'impactWarnings'] },
    'admin/origins/Edit': { 'master-data': ['usage', 'impactWarnings'] },
    'admin/users/Index': {
        'admin-users': ['users', 'roles', 'can'],
        'master-data': ['departments'],
    },
    'admin/users/Create': { 'master-data': ['positions'] },
    'admin/users/Edit': { 'master-data': ['positions'] },
    'notifications/Index': {
        notifications: ['notificationPage', 'unreadCount', 'categories'],
    },
    'settings/Profile': { account: ['accountSummary', 'deletionGuard'] },
    'settings/NotificationPreferences': { settings: ['preferences'] },
    'settings/ApiTokens': { settings: ['tokens'] },
};

export function realtimeProps(component: string, modules: string[]): string[] {
    const all = modules.includes('*');
    const props = new Set<string>();

    if (all || modules.includes('notifications')) {
        props.add('notifications');
    }

    if (all || modules.includes('account')) {
        props.add('auth');
    }

    for (const [module, moduleProps] of Object.entries(
        pageProps[component] ?? {},
    )) {
        if (all || modules.includes(module)) {
            moduleProps.forEach((prop) => props.add(prop));
        }
    }

    return [...props];
}
