import { usePage } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    BarChart3,
    Bell,
    BookOpen,
    Boxes,
    Briefcase,
    Building2,
    ClipboardCheck,
    FileText,
    History,
    LayoutGrid,
    MapPin,
    Package,
    Radar,
    ReceiptText,
    PackageOpen,
    Settings,
    ShieldCheck,
    Tags,
    Truck,
    UserCog,
    Users,
} from 'lucide-vue-next';
import { computed } from 'vue';
import { dashboard } from '@/routes';
import { index as adminAlertsIndex } from '@/routes/admin/alerts';
import { index as categoriesIndex } from '@/routes/admin/categories';
import { index as departmentsIndex } from '@/routes/admin/departments';
import { index as locationsIndex } from '@/routes/admin/locations';
import { health as operationsHealthIndex } from '@/routes/admin/operations';
import { index as originsIndex } from '@/routes/admin/origins';
import { index as positionsIndex } from '@/routes/admin/positions';
import { index as adminUsersIndex } from '@/routes/admin/users';
import { index as assetsIndex } from '@/routes/inventory/assets';
import { index as auditLogsIndex } from '@/routes/inventory/audit-logs';
import { index as bookingsIndex } from '@/routes/inventory/bookings';
import { index as countsIndex } from '@/routes/inventory/counts';
import { index as forecastingIndex } from '@/routes/inventory/forecasting';
import {
    index as handoverIndex,
    mine as myHandovers,
} from '@/routes/inventory/handover';
import { index as movementsIndex } from '@/routes/inventory/movements';
import {
    create as productsCreate,
    index as productsIndex,
} from '@/routes/inventory/products';
import {
    create as purchaseOrdersCreate,
    index as purchaseOrdersIndex,
} from '@/routes/inventory/purchase-orders';
import { index as receivingIndex } from '@/routes/inventory/receiving';
import { index as requisitionsIndex } from '@/routes/inventory/requisitions';
import {
    create as suppliersCreate,
    index as suppliersIndex,
} from '@/routes/inventory/suppliers';
import { index as notificationsIndex } from '@/routes/notifications';
import { edit as profileEdit } from '@/routes/profile';
import type { Auth, AuthPermissions, NavItem } from '@/types';

type InventoryNavItem = NavItem & {
    permission?: keyof AuthPermissions;
};

export type InventorySearchItem = InventoryNavItem & {
    description: string;
    keywords: string[];
};

const defaultPermissions: AuthPermissions = {
    viewProducts: false,
    createProducts: false,
    viewAssets: false,
    viewCounts: false,
    viewHandover: false,
    viewBookings: false,
    viewRequisitions: false,
    viewReceiving: false,
    viewSuppliers: false,
    createSuppliers: false,
    viewPurchaseOrders: false,
    createPurchaseOrders: false,
    viewMovements: false,
    viewAuditLogs: false,
    viewUsers: false,
    viewForecasting: false,
    viewAlerts: false,
    viewOperationsHealth: false,
    viewMasterData: false,
    viewLocations: false,
};

const mainNavigationItems: InventoryNavItem[] = [
    {
        title: 'My handovers',
        href: myHandovers(),
        icon: ArrowLeftRight,
    },
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Products',
        href: productsIndex(),
        icon: Package,
        permission: 'viewProducts',
    },
    {
        title: 'Assets',
        href: assetsIndex(),
        icon: Boxes,
        permission: 'viewAssets',
    },
    {
        title: 'Physical counts',
        href: countsIndex(),
        icon: ClipboardCheck,
        permission: 'viewCounts',
    },
    {
        title: 'Handover',
        href: handoverIndex(),
        icon: ArrowLeftRight,
        permission: 'viewHandover',
    },
    {
        title: 'Bookings',
        href: bookingsIndex(),
        icon: BookOpen,
        permission: 'viewBookings',
    },
    {
        title: 'Requests',
        href: requisitionsIndex(),
        icon: FileText,
        permission: 'viewRequisitions',
    },
    {
        title: 'Suppliers',
        href: suppliersIndex(),
        icon: ShieldCheck,
        permission: 'viewSuppliers',
    },
    {
        title: 'Purchase orders',
        href: purchaseOrdersIndex(),
        icon: ReceiptText,
        permission: 'viewPurchaseOrders',
    },
    {
        title: 'Receiving',
        href: receivingIndex(),
        icon: Truck,
        permission: 'viewReceiving',
    },
    {
        title: 'Stock history',
        href: movementsIndex(),
        icon: BarChart3,
        permission: 'viewMovements',
    },
    {
        title: 'Forecasting',
        href: forecastingIndex(),
        icon: Radar,
        permission: 'viewForecasting',
    },
    {
        title: 'Activity log',
        href: auditLogsIndex(),
        icon: History,
        permission: 'viewAuditLogs',
    },
    {
        title: 'Users',
        href: adminUsersIndex(),
        icon: Users,
        permission: 'viewUsers',
    },
    {
        title: 'Alerts',
        href: adminAlertsIndex(),
        icon: Radar,
        permission: 'viewAlerts',
    },
    {
        title: 'System status',
        href: operationsHealthIndex(),
        icon: BarChart3,
        permission: 'viewOperationsHealth',
    },
    {
        title: 'Departments',
        href: departmentsIndex(),
        icon: Building2,
        permission: 'viewMasterData',
    },
    {
        title: 'Positions',
        href: positionsIndex(),
        icon: Briefcase,
        permission: 'viewMasterData',
    },
    {
        title: 'Categories',
        href: categoriesIndex(),
        icon: Tags,
        permission: 'viewMasterData',
    },
    {
        title: 'Sources',
        href: originsIndex(),
        icon: PackageOpen,
        permission: 'viewMasterData',
    },
];

const footerNavigationItems: NavItem[] = [
    {
        title: 'Settings',
        href: profileEdit(),
        icon: Settings,
    },
];

const searchNavigationItems: InventorySearchItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
        description:
            'See stock levels, alerts, and tasks that need your attention',
        keywords: ['dashboard', 'overview', 'alerts'],
    },
    {
        title: 'Products',
        href: productsIndex(),
        icon: Package,
        description: 'Find products and check how much stock is available',
        keywords: ['products', 'inventory', 'stock', 'catalog'],
        permission: 'viewProducts',
    },
    {
        title: 'Assets',
        href: assetsIndex(),
        icon: Boxes,
        description:
            'Find assets and check their location, condition, and maintenance',
        keywords: [
            'assets',
            'property',
            'maintenance',
            'location',
            'lifecycle',
            'equipment',
        ],
        permission: 'viewAssets',
    },
    {
        title: 'Physical counts',
        href: countsIndex(),
        icon: ClipboardCheck,
        description: 'Count the items you have and correct any differences',
        keywords: ['count', 'physical inventory', 'reconciliation', 'variance'],
        permission: 'viewCounts',
    },
    {
        title: 'Add product',
        href: productsCreate(),
        icon: Package,
        description: 'Add a new product to the inventory',
        keywords: ['add', 'new', 'create', 'product'],
        permission: 'createProducts',
    },
    {
        title: 'Bookings',
        href: bookingsIndex(),
        icon: BookOpen,
        description:
            'Reserve assets for specific dates and track your bookings',
        keywords: ['bookings', 'calendar', 'schedule', 'reserve'],
        permission: 'viewBookings',
    },
    {
        title: 'Handover',
        href: handoverIndex(),
        icon: ArrowLeftRight,
        description: 'Pass responsibility for an asset to another person',
        keywords: ['handover', 'transfer', 'asset', 'verification'],
        permission: 'viewHandover',
    },
    {
        title: 'Requests',
        href: requisitionsIndex(),
        icon: FileText,
        description: 'Ask for supplies and follow their approval and release',
        keywords: ['requisitions', 'issue', 'requests', 'supplies', 'release'],
        permission: 'viewRequisitions',
    },
    {
        title: 'Suppliers',
        href: suppliersIndex(),
        icon: ShieldCheck,
        description:
            'Manage the suppliers you buy from and their contact details',
        keywords: ['suppliers', 'vendors', 'contacts', 'procurement'],
        permission: 'viewSuppliers',
    },
    {
        title: 'Add supplier',
        href: suppliersCreate(),
        icon: ShieldCheck,
        description: 'Add a new supplier and their contact details',
        keywords: ['add', 'new', 'create', 'supplier', 'vendor'],
        permission: 'createSuppliers',
    },
    {
        title: 'Purchase orders',
        href: purchaseOrdersIndex(),
        icon: ReceiptText,
        description: 'Create orders for suppliers and track their delivery',
        keywords: ['purchase orders', 'po', 'procurement', 'receiving'],
        permission: 'viewPurchaseOrders',
    },
    {
        title: 'New purchase order',
        href: purchaseOrdersCreate(),
        icon: ReceiptText,
        description: 'Prepare a draft order for a supplier',
        keywords: ['new', 'create', 'purchase order', 'po'],
        permission: 'createPurchaseOrders',
    },
    {
        title: 'Receiving',
        href: receivingIndex(),
        icon: Truck,
        description:
            'Record delivered items and check them against purchase orders',
        keywords: ['receiving', 'deliveries', 'stock in'],
        permission: 'viewReceiving',
    },
    {
        title: 'Stock history',
        href: movementsIndex(),
        icon: BarChart3,
        description:
            'See when items were received, released, moved, or adjusted',
        keywords: ['movements', 'stock', 'audit', 'history', 'reports'],
        permission: 'viewMovements',
    },
    {
        title: 'Forecasting',
        href: forecastingIndex(),
        icon: Radar,
        description: 'See expected usage and plan when to restock',
        keywords: [
            'forecasting',
            'demand',
            'stockout',
            'reorder',
            'predictive',
        ],
        permission: 'viewForecasting',
    },
    {
        title: 'Activity log',
        href: auditLogsIndex(),
        icon: History,
        description: 'See who made changes and approvals, and when',
        keywords: ['audit', 'logs', 'activity', 'history', 'changes'],
        permission: 'viewAuditLogs',
    },
    {
        title: 'Notifications',
        href: notificationsIndex(),
        icon: Bell,
        description: 'View all your notifications in one place',
        keywords: ['notifications', 'history', 'alerts', 'inbox'],
    },
    {
        title: 'Settings',
        href: profileEdit(),
        icon: UserCog,
        description:
            'Manage your profile, password, appearance, and notifications',
        keywords: ['settings', 'profile', 'security', 'appearance'],
    },
    {
        title: 'Users',
        href: adminUsersIndex(),
        icon: Users,
        description: 'Add and manage user accounts',
        keywords: ['users', 'accounts', 'admin', 'roles'],
        permission: 'viewUsers',
    },
];

function filterByPermission<T extends InventoryNavItem>(
    items: T[],
    permissions: AuthPermissions,
): T[] {
    return items.filter((item) => {
        if (!item.permission) {
            return true;
        }

        return permissions[item.permission];
    });
}

export function useInventoryNavigation() {
    const page = usePage();

    const permissions = computed<AuthPermissions>(() => {
        const auth = page.props.auth as Auth | undefined;

        return auth?.permissions ?? defaultPermissions;
    });

    const mainNavItems = computed(() =>
        filterByPermission(mainNavigationItems, permissions.value),
    );

    const searchItems = computed(() =>
        filterByPermission(searchNavigationItems, permissions.value),
    );

    const groupedNavItems = computed<
        Array<{ group: string; items: NavItem[] }>
    >(() => {
        const perms = permissions.value;

        return [
            {
                group: 'Overview',
                items: filterByPermission<InventoryNavItem>(
                    [
                        {
                            title: 'My handovers',
                            href: myHandovers(),
                            icon: ArrowLeftRight,
                        },
                        {
                            title: 'Dashboard',
                            href: dashboard(),
                            icon: LayoutGrid,
                        },
                    ],
                    perms,
                ),
            },
            {
                group: 'Inventory',
                items: filterByPermission(
                    [
                        {
                            title: 'Products',
                            href: productsIndex(),
                            icon: Package,
                            permission: 'viewProducts',
                        },
                        {
                            title: 'Assets',
                            href: assetsIndex(),
                            icon: Boxes,
                            permission: 'viewAssets',
                        },
                        {
                            title: 'Physical counts',
                            href: countsIndex(),
                            icon: ClipboardCheck,
                            permission: 'viewCounts',
                        },
                        {
                            title: 'Suppliers',
                            href: suppliersIndex(),
                            icon: ShieldCheck,
                            permission: 'viewSuppliers',
                        },
                        {
                            title: 'Purchase orders',
                            href: purchaseOrdersIndex(),
                            icon: ReceiptText,
                            permission: 'viewPurchaseOrders',
                        },
                        {
                            title: 'Receiving',
                            href: receivingIndex(),
                            icon: Truck,
                            permission: 'viewReceiving',
                        },
                        {
                            title: 'Stock history',
                            href: movementsIndex(),
                            icon: BarChart3,
                            permission: 'viewMovements',
                        },
                        {
                            title: 'Forecasting',
                            href: forecastingIndex(),
                            icon: Radar,
                            permission: 'viewForecasting',
                        },
                    ],
                    perms,
                ),
            },
            {
                group: 'Daily work',
                items: filterByPermission(
                    [
                        {
                            title: 'Handover',
                            href: handoverIndex(),
                            icon: ArrowLeftRight,
                            permission: 'viewHandover',
                        },
                        {
                            title: 'Bookings',
                            href: bookingsIndex(),
                            icon: BookOpen,
                            permission: 'viewBookings',
                        },
                        {
                            title: 'Requests',
                            href: requisitionsIndex(),
                            icon: FileText,
                            permission: 'viewRequisitions',
                        },
                    ],
                    perms,
                ),
            },
            {
                group: 'Monitoring',
                items: filterByPermission(
                    [
                        {
                            title: 'Activity log',
                            href: auditLogsIndex(),
                            icon: History,
                            permission: 'viewAuditLogs',
                        },
                        {
                            title: 'Alerts',
                            href: adminAlertsIndex(),
                            icon: Radar,
                            permission: 'viewAlerts',
                        },
                        {
                            title: 'System status',
                            href: operationsHealthIndex(),
                            icon: BarChart3,
                            permission: 'viewOperationsHealth',
                        },
                    ],
                    perms,
                ),
            },
            {
                group: 'Administration',
                items: filterByPermission(
                    [
                        {
                            title: 'Users',
                            href: adminUsersIndex(),
                            icon: Users,
                            permission: 'viewUsers',
                        },
                        {
                            title: 'Departments',
                            href: departmentsIndex(),
                            icon: Building2,
                            permission: 'viewMasterData',
                        },
                        {
                            title: 'Positions',
                            href: positionsIndex(),
                            icon: Briefcase,
                            permission: 'viewMasterData',
                        },
                        {
                            title: 'Categories',
                            href: categoriesIndex(),
                            icon: Tags,
                            permission: 'viewMasterData',
                        },
                        {
                            title: 'Sources',
                            href: originsIndex(),
                            icon: PackageOpen,
                            permission: 'viewMasterData',
                        },
                        {
                            title: 'Locations',
                            href: locationsIndex(),
                            icon: MapPin,
                            permission: 'viewLocations',
                        },
                    ],
                    perms,
                ),
            },
            {
                group: 'My account',
                items: [
                    {
                        title: 'Settings',
                        href: profileEdit(),
                        icon: UserCog,
                    },
                ],
            },
        ].filter((g) => g.items.length > 0);
    });

    return {
        footerNavItems: footerNavigationItems,
        mainNavItems,
        groupedNavItems,
        permissions,
        searchItems,
    };
}
