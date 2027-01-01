import type { Page } from '@playwright/test';
import { loginAs } from './fixtures/auth';
import { expect, test } from './fixtures/test';
import { getProductIdBySku } from './helpers/db';

type ModuleLink = {
    name: string;
    href: string;
    region: 'main' | 'footer';
    testId?: string;
    url?: RegExp;
};

const adminModules: ModuleLink[] = [
    {
        name: 'Dashboard',
        href: '/dashboard',
        region: 'main',
        url: /\/dashboard$/,
        testId: 'dashboard-page',
    },
    {
        name: 'Products',
        href: '/inventory/products',
        region: 'main',
        url: /\/inventory\/products$/,
        testId: 'products-index-page',
    },
    {
        name: 'Suppliers',
        href: '/inventory/suppliers',
        region: 'main',
        url: /\/inventory\/suppliers$/,
        testId: 'suppliers-index-page',
    },
    {
        name: 'Purchase orders',
        href: '/inventory/purchase-orders',
        region: 'main',
        url: /\/inventory\/purchase-orders$/,
        testId: 'purchase-orders-index-page',
    },
    {
        name: 'Handover',
        href: '/inventory/handover',
        region: 'main',
        url: /\/inventory\/handover$/,
        testId: 'handover-initiate-page',
    },
    {
        name: 'Bookings',
        href: '/inventory/bookings',
        region: 'main',
        url: /\/inventory\/bookings$/,
        testId: 'bookings-page',
    },
    {
        name: 'Requests',
        href: '/inventory/requisitions',
        region: 'main',
        url: /\/inventory\/requisitions$/,
        testId: 'requisitions-index-page',
    },
    {
        name: 'Receiving',
        href: '/inventory/receiving',
        region: 'main',
        url: /\/inventory\/receiving$/,
        testId: 'receiving-page',
    },
    {
        name: 'Stock history',
        href: '/inventory/movements',
        region: 'main',
        url: /\/inventory\/movements$/,
        testId: 'movements-index-page',
    },
    {
        name: 'Activity log',
        href: '/inventory/audit-logs',
        region: 'main',
        url: /\/inventory\/audit-logs$/,
        testId: 'audit-logs-page',
    },
    {
        name: 'Settings',
        href: '/settings/profile',
        region: 'main',
        url: /\/settings\/profile$/,
        testId: 'profile-settings-page',
    },
];

function moduleLink(page: Page, module: ModuleLink) {
    const region =
        module.region === 'main'
            ? page.locator('[data-slot="sidebar-content"]')
            : page.locator('[data-slot="sidebar-footer"]');

    return region.getByRole('link', { name: module.name, exact: true });
}

test.describe('Inventory Navigation', () => {
    test('admin sees every allowed module link', async ({ page }) => {
        await loginAs(page, 'admin@e2e.test');

        await expect(
            page.getByRole('link', {
                name: 'My handovers',
                exact: true,
            }),
        ).toHaveAttribute('href', '/inventory/handover/mine');

        for (const module of adminModules) {
            await expect(moduleLink(page, module)).toHaveCount(1);
        }
    });

    test('supply head sees only allowed modules and module content matches the current URL', async ({
        page,
    }) => {
        await loginAs(page, 'supply@e2e.test');

        await expect(
            page.getByRole('link', {
                name: 'My handovers',
                exact: true,
            }),
        ).toHaveAttribute('href', '/inventory/handover/mine');

        await expect(moduleLink(page, adminModules[9])).toHaveCount(0);
        await expect(moduleLink(page, adminModules[8])).toHaveCount(0);
        await expect(moduleLink(page, adminModules[4])).toHaveCount(0);

        await moduleLink(page, adminModules[1]).click();
        await page.waitForURL(/\/inventory\/products$/);
        await expect(page.getByTestId('products-index-page')).toBeVisible();

        await moduleLink(page, adminModules[5]).click();
        await page.waitForURL(/\/inventory\/bookings$/);
        await expect(page.getByTestId('bookings-page')).toBeVisible();

        await moduleLink(page, adminModules[6]).click();
        await page.waitForURL(/\/inventory\/requisitions$/);
        await expect(page.getByTestId('requisitions-index-page')).toBeVisible();

        await moduleLink(page, adminModules[7]).click();
        await page.waitForURL(/\/inventory\/receiving$/);
        await expect(page.getByTestId('receiving-page')).toBeVisible();
    });

    test('property custodian only sees modules they are allowed to access', async ({
        page,
    }) => {
        await loginAs(page, 'custodian@e2e.test');

        await expect(
            page.getByRole('link', {
                name: 'My handovers',
                exact: true,
            }),
        ).toHaveAttribute('href', '/inventory/handover/mine');

        await expect(moduleLink(page, adminModules[2])).toHaveCount(0);
        await expect(moduleLink(page, adminModules[3])).toHaveCount(0);
        await expect(moduleLink(page, adminModules[7])).toHaveCount(0);
        await expect(moduleLink(page, adminModules[8])).toHaveCount(0);
        await expect(moduleLink(page, adminModules[9])).toHaveCount(0);

        for (const module of [
            adminModules[0],
            adminModules[1],
            adminModules[4],
            adminModules[5],
            adminModules[6],
            adminModules[10],
        ]) {
            await expect(moduleLink(page, module)).toHaveCount(1);
        }
    });

    test('assets with a trashed product do not interrupt module navigation', async ({
        page,
    }) => {
        const errors: string[] = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await loginAs(page, 'admin@e2e.test', 'password', {
            redirectTo: false,
        });
        const productId = getProductIdBySku('AST-E2E-001');
        await page.goto(`/inventory/products/${productId}/edit`, {
            waitUntil: 'domcontentloaded',
        });
        await page.getByTestId('delete-product-button').click();
        await page
            .getByRole('dialog')
            .getByRole('button', { name: 'Move to trash' })
            .click();
        await expect(page.getByTestId('products-index-page')).toBeVisible();

        const sidebar = page.locator('[data-slot="sidebar-content"]');
        await sidebar.evaluate((element) =>
            element.setAttribute('data-navigation-test-instance', 'original'),
        );
        await sidebar
            .getByRole('link', { name: 'Assets', exact: true })
            .click();
        const asset = page
            .getByTestId('assets-index-page')
            .getByRole('link', { name: /AST-E2E-0001/ });
        await expect(asset).toContainText('Product unavailable');
        await asset.click();
        await expect(
            page.getByRole('heading', { name: 'AST-E2E-0001' }),
        ).toBeVisible();
        await expect(
            page.getByText('Product unavailable', { exact: true }),
        ).toBeVisible();

        await sidebar
            .getByRole('link', { name: 'Physical counts', exact: true })
            .click();
        await expect(
            page.getByRole('heading', { name: 'Physical counts', exact: true }),
        ).toBeVisible();
        await sidebar
            .getByRole('link', { name: 'Products', exact: true })
            .click();
        await expect(page.getByTestId('products-index-page')).toBeVisible();
        await expect(page).toHaveURL(/\/inventory\/products$/);
        await expect(sidebar).toHaveAttribute(
            'data-navigation-test-instance',
            'original',
        );
        expect(errors).toEqual([]);
    });

    test('admin can switch rapidly across modules without stale content or client errors', async ({
        page,
    }) => {
        test.slow();

        const pageErrors: string[] = [];
        const consoleErrors: string[] = [];
        const websocketUrls: string[] = [];

        page.on('websocket', (socket) => {
            websocketUrls.push(socket.url());
        });

        page.on('pageerror', (error) => {
            pageErrors.push(error.message);
        });

        page.on('console', (message) => {
            const text = message.text();

            if (
                message.type() !== 'error' ||
                text.includes('fonts.googleapis.com') ||
                message
                    .location()
                    .url.startsWith('https://fonts.googleapis.com/') ||
                text.includes('ERR_NETWORK_ACCESS_DENIED') ||
                text.includes(
                    'InvalidStateError: An attempt was made to use an object that is not, or is no longer, usable',
                ) ||
                (text.includes('localhost:8080') &&
                    (text.includes('WebSocket connection to') ||
                        text.includes(
                            'establish a connection to the server at ws',
                        )))
            ) {
                return;
            }

            consoleErrors.push(
                `${text} (${message.location().url || 'unknown source'})`,
            );
        });

        await loginAs(page, 'admin@e2e.test');
        const sidebar = page.locator('[data-slot="sidebar-content"]');
        await sidebar.evaluate((element) => {
            element.setAttribute('data-navigation-test-instance', 'original');
        });

        for (let round = 0; round < 2; round++) {
            for (const module of adminModules) {
                await test.step(`Round ${round + 1}: ${module.name}`, async () => {
                    const link = moduleLink(page, module);
                    await link.scrollIntoViewIfNeeded();
                    await link.click();
                    await expect(
                        page.getByTestId(module.testId!),
                    ).toBeVisible();
                    await expect(page).toHaveURL(module.url!);
                    await expect(
                        page
                            .getByRole('status')
                            .filter({ hasText: /Loading page/ }),
                    ).toBeHidden();
                    await expect(sidebar).toHaveAttribute(
                        'data-navigation-test-instance',
                        'original',
                    );
                });
            }
        }

        expect(pageErrors).toEqual([]);
        expect(consoleErrors).toEqual([]);
        expect(
            websocketUrls,
            'The isolated E2E environment disables broadcasting; build assets with --mode=e2e.',
        ).toEqual([]);
    });
});
