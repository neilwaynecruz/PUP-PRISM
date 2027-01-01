import { expect, test as base } from '@playwright/test';
import type { BrowserContext, Page } from '@playwright/test';
import { loginAs, logout } from './fixtures/auth';
import {
    createUnreadNotification,
    getAssetIdByTagCode,
    getLatestRequisitionId,
    getProductIdBySku,
    getProductOnHandQtyBySku,
    getSupplierIdByName,
    getUserIdByEmail,
} from './helpers/db';

const test = base.extend<{ otherSession: BrowserContext }>({
    otherSession: async ({ browser }, use) => {
        const context = await browser.newContext();

        try {
            await use(context);
        } finally {
            await context.close();
        }
    },
});

const admin = 'admin@e2e.test';
const productPath = () =>
    `/inventory/products/${getProductIdBySku('CON-E2E-001')}`;
const productName = (page: Page) => page.getByTestId('product-name-input');
const save = (page: Page) => page.getByTestId('save-product-button').click();

async function xsrfHeaders(page: Page): Promise<Record<string, string>> {
    const cookies = await page.context().cookies();
    const xsrf = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN');

    if (!xsrf?.value) {
        throw new Error('Missing XSRF-TOKEN cookie.');
    }

    return {
        Accept: 'application/json',
        'X-XSRF-TOKEN': decodeURIComponent(xsrf.value),
    };
}

async function openLiveView(page: Page, url: string): Promise<void> {
    await page.goto(url, { waitUntil: 'domcontentloaded' });
    await expect(
        page.getByRole('button', { name: 'Open notifications' }),
    ).toHaveAttribute('data-realtime-status', 'connected');
}

test('another authorized account receives committed updates and catches up after reconnecting', async ({
    page: writer,
    otherSession,
    baseURL,
}, testInfo) => {
    const reader = await otherSession.newPage();
    const productUrl = new URL(productPath(), baseURL).href;
    const frames: string[] = [];
    const writerFrames: string[] = [];
    const requests: string[] = [];
    let inFlight = 0;
    let maxInFlight = 0;
    await loginAs(writer, admin, 'password', { redirectTo: false });
    await loginAs(reader, 'supply@e2e.test', 'password', { redirectTo: false });

    reader.on('websocket', (socket) =>
        socket.on('framereceived', ({ payload }) => {
            if (
                typeof payload === 'string' &&
                payload.includes('inventory.updated')
            ) {
                frames.push(payload);
            }
        }),
    );
    writer.on('websocket', (socket) =>
        socket.on('framereceived', ({ payload }) => {
            if (
                typeof payload === 'string' &&
                payload.includes('inventory.updated') &&
                payload.includes('products')
            ) {
                writerFrames.push(payload);
            }
        }),
    );
    await Promise.all([
        openLiveView(reader, productUrl),
        openLiveView(writer, `${productUrl}/edit`),
    ]);
    reader.on('request', (request) => {
        if (request.headers()['x-prism-realtime']) {
            requests.push(request.headers()['x-inertia-partial-data'] ?? '');
            inFlight++;
            maxInFlight = Math.max(maxInFlight, inFlight);
        }
    });
    const finishRealtimeRequest = (request: {
        headers: () => Record<string, string>;
    }) => {
        if (request.headers()['x-prism-realtime']) {
            inFlight = Math.max(0, inFlight - 1);
        }
    };
    reader.on('requestfinished', finishRealtimeRequest);
    reader.on('requestfailed', finishRealtimeRequest);

    const name = `Live paper ${testInfo.project.name} ${testInfo.repeatEachIndex}`;
    await productName(writer).fill(name);
    const started = Date.now();
    await save(writer);
    await expect(
        reader.getByRole('heading', { name, exact: true }),
    ).toBeVisible();
    const saveToVisibleMs = Date.now() - started;
    expect(frames.length).toBeGreaterThan(0);
    expect(requests.length).toBe(1);
    expect(maxInFlight).toBe(1);
    expect(requests.flatMap((request) => request.split(','))).toEqual(
        expect.arrayContaining([
            'product',
            'stockMovements',
            'can',
            'isDeleted',
        ]),
    );
    expect(requests.every((request) => request.length > 0)).toBe(true);

    const requestsBeforeOffline = requests.length;
    const framesBeforeOffline = frames.length;
    await otherSession.setOffline(true);
    await expect(
        reader.getByRole('button', { name: 'Open notifications' }),
    ).toHaveAttribute('data-realtime-status', 'offline');
    const writerFramesBeforeOfflineSave = writerFrames.length;
    const nextName = `${name} updated`;
    await productName(writer).fill(nextName);
    await save(writer);
    await expect(
        writer.getByText('Product updated.', { exact: true }).last(),
    ).toBeVisible();
    await expect
        .poll(() => writerFrames.length)
        .toBeGreaterThan(writerFramesBeforeOfflineSave);
    expect(frames.length).toBe(framesBeforeOffline);

    const reconnectStarted = Date.now();
    await otherSession.setOffline(false);
    await expect(
        reader.getByRole('heading', { name: nextName, exact: true }),
    ).toBeVisible();
    const reconnectToVisibleMs = Date.now() - reconnectStarted;
    await expect(
        reader.getByRole('button', { name: 'Open notifications' }),
    ).toHaveAttribute('data-realtime-status', 'connected');
    expect(frames.length).toBe(framesBeforeOffline);
    expect(requests.length - requestsBeforeOffline).toBe(1);
    expect(maxInFlight).toBe(1);
    await testInfo.attach('local observation', {
        body: JSON.stringify({
            saveToVisibleMs,
            reconnectToVisibleMs,
            partialRequests: requestsBeforeOffline,
            reconnectPartialRequests: requests.length - requestsBeforeOffline,
            maxInFlight,
        }),
        contentType: 'application/json',
    });
});

test('a second session on the same account preserves a draft and rejects a stale save', async ({
    page: writer,
    otherSession,
    baseURL,
}, testInfo) => {
    const editor = await otherSession.newPage();
    const editorUrl = new URL(`${productPath()}/edit`, baseURL).href;
    await loginAs(writer, admin, 'password', { redirectTo: false });
    await loginAs(editor, admin, 'password', { redirectTo: false });
    await Promise.all([
        openLiveView(editor, editorUrl),
        writer.goto(editorUrl, { waitUntil: 'domcontentloaded' }),
    ]);

    await productName(editor).fill('Unsaved draft');
    await productName(writer).fill(
        `Updated paper ${testInfo.project.name} ${testInfo.repeatEachIndex}`,
    );
    await save(writer);
    await expect(
        editor.getByRole('status').filter({
            hasText: 'This product changed in another session.',
        }),
    ).toBeVisible();
    await expect(productName(editor)).toHaveValue('Unsaved draft');
    await save(editor);
    await expect(
        editor.getByText(
            'This product changed in another session. Review the latest record before saving again.',
        ),
    ).toBeVisible();
    await expect(productName(editor)).toHaveValue('Unsaved draft');
});

test('enforces channel isolation, syncs notification read state across sessions, cleans up on logout, and revokes deactivated access', async ({
    page: sessionA,
    otherSession,
    baseURL,
}, testInfo) => {
    const sessionB = await otherSession.newPage();
    const adminId = getUserIdByEmail(admin);

    // 1. Unauthorized account cannot subscribe to another user's channel or fetch restricted records.
    await loginAs(sessionB, 'recipient@e2e.test', 'password', {
        redirectTo: '/dashboard',
    });
    const recipientHeaders = await xsrfHeaders(sessionB);
    const channelAuthResponse = await sessionB
        .context()
        .request.post('/broadcasting/auth', {
            headers: recipientHeaders,
            form: {
                socket_id: '1234.5678',
                channel_name: `private-App.Models.User.${adminId}`,
            },
        });
    expect(channelAuthResponse.status()).toBe(403);

    const restrictedUsersResponse = await sessionB
        .context()
        .request.get('/admin/users');
    expect(restrictedUsersResponse.status()).toBe(403);

    const restrictedProductsResponse = await sessionB
        .context()
        .request.get('/inventory/products');
    expect(restrictedProductsResponse.status()).toBe(403);

    // 2. Notification read state syncs across two sessions of the same account without reload.
    createUnreadNotification(
        admin,
        `Realtime notice ${testInfo.project.name}`,
        '/dashboard',
    );
    await loginAs(sessionA, admin, 'password', { redirectTo: false });
    await loginAs(sessionB, admin, 'password', { redirectTo: false });
    const notificationsUrl = new URL('/notifications', baseURL).href;
    await Promise.all([
        openLiveView(sessionA, notificationsUrl),
        openLiveView(sessionB, notificationsUrl),
    ]);
    await expect(
        sessionB.getByText(`Realtime notice ${testInfo.project.name}`, {
            exact: true,
        }),
    ).toBeVisible();
    await expect(
        sessionB.getByRole('button', { name: 'Mark all as read' }),
    ).toBeEnabled();

    await sessionA.getByRole('button', { name: 'Mark all as read' }).click();
    await expect(
        sessionB.getByText(
            'Review updates about your work. You have no unread notifications.',
        ),
    ).toBeVisible();
    await expect(
        sessionB.getByRole('button', { name: 'Mark all as read' }),
    ).toBeDisabled();

    // 3. Logout and account switch clean up the previous channel subscription.
    await logout(sessionB);
    const switchedFrames: string[] = [];
    sessionB.on('websocket', (socket) =>
        socket.on('framereceived', ({ payload }) => {
            if (
                typeof payload === 'string' &&
                payload.includes('inventory.updated')
            ) {
                switchedFrames.push(payload);
            }
        }),
    );
    await loginAs(sessionB, 'recipient@e2e.test', 'password', {
        redirectTo: false,
    });
    const adminFrames: string[] = [];
    sessionA.on('websocket', (socket) =>
        socket.on('framereceived', ({ payload }) => {
            if (
                typeof payload === 'string' &&
                payload.includes('inventory.updated') &&
                payload.includes('products')
            ) {
                adminFrames.push(payload);
            }
        }),
    );
    const productUrl = new URL(productPath(), baseURL).href;
    await Promise.all([
        openLiveView(sessionB, new URL('/dashboard', baseURL).href),
        openLiveView(sessionA, `${productUrl}/edit`),
    ]);
    const adminFramesBefore = adminFrames.length;
    await productName(sessionA).fill(
        `Post-logout paper ${testInfo.project.name}`,
    );
    await save(sessionA);
    await expect
        .poll(() => adminFrames.length)
        .toBeGreaterThan(adminFramesBefore);
    expect(switchedFrames).toEqual([]);

    // 4. Deactivating an account revokes its live session automatically.
    const revokedEmail = `revoked-${testInfo.project.name}-${Date.now()}@e2e.test`;
    const adminHeaders = await xsrfHeaders(sessionA);
    const createUserResponse = await sessionA
        .context()
        .request.post('/admin/users', {
            maxRedirects: 0,
            headers: {
                Accept: 'text/html,application/xhtml+xml',
                'X-XSRF-TOKEN': adminHeaders['X-XSRF-TOKEN'],
            },
            form: {
                name: `Revoked Staff ${testInfo.project.name}`,
                email: revokedEmail,
                password: 'PrismTest!2027',
                password_confirmation: 'PrismTest!2027',
                role: 'Property Custodian',
            },
        });
    expect(createUserResponse.status()).toBeLessThan(400);
    const revokedUserId = getUserIdByEmail(revokedEmail);

    await loginAs(sessionB, revokedEmail, 'PrismTest!2027', {
        redirectTo: false,
    });
    await openLiveView(sessionB, new URL('/dashboard', baseURL).href);

    const deactivateResponse = await sessionA
        .context()
        .request.patch(`/admin/users/${revokedUserId}/deactivate`, {
            maxRedirects: 0,
            headers: {
                Accept: 'text/html,application/xhtml+xml',
                'X-XSRF-TOKEN': (await xsrfHeaders(sessionA))['X-XSRF-TOKEN'],
            },
        });
    expect(deactivateResponse.status()).toBeLessThan(400);
    await expect(sessionB).toHaveURL(/\/login$/);
    await expect(sessionB.getByTestId('login-page')).toBeVisible();
});

test('syncs partial PO receiving balances across sessions', async ({
    page: sessionA,
    otherSession,
    baseURL,
}, testInfo) => {
    const sessionB = await otherSession.newPage();
    const productId = getProductIdBySku('CON-E2E-001');
    const supplierName = `Realtime Supplier ${testInfo.project.name} ${Date.now()}`;

    await loginAs(sessionA, admin, 'password', { redirectTo: '/dashboard' });
    const adminToken = (await xsrfHeaders(sessionA))['X-XSRF-TOKEN'];

    // Create supplier + sent purchase order with 10 ordered units of CON-E2E-001.
    const supplierRes = await sessionA
        .context()
        .request.post('/inventory/suppliers', {
            maxRedirects: 0,
            headers: {
                Accept: 'text/html,application/xhtml+xml',
                'X-XSRF-TOKEN': adminToken,
            },
            form: {
                name: supplierName,
                is_active: '1',
            },
        });
    expect(supplierRes.status()).toBeLessThan(400);
    const supplierId = getSupplierIdByName(supplierName);

    const poRes = await sessionA
        .context()
        .request.post('/inventory/purchase-orders', {
            maxRedirects: 0,
            headers: {
                Accept: 'text/html,application/xhtml+xml',
                'X-XSRF-TOKEN': adminToken,
            },
            data: {
                supplier_id: supplierId,
                lines: [
                    {
                        product_id: productId,
                        qty_ordered: 10,
                        unit_price: 250,
                    },
                ],
            },
        });
    expect(poRes.status()).toBeLessThan(400);
    const poLocation = poRes.headers()['location'] ?? '';
    const poIdMatch = poLocation.match(/\/inventory\/purchase-orders\/(\d+)/);
    expect(poIdMatch).not.toBeNull();
    const poUrl = new URL(
        `/inventory/purchase-orders/${poIdMatch![1]}`,
        baseURL,
    ).href;

    const sendRes = await sessionA.context().request.put(`${poUrl}/send`, {
        maxRedirects: 0,
        headers: {
            Accept: 'text/html,application/xhtml+xml',
            'X-XSRF-TOKEN': adminToken,
        },
    });
    expect(sendRes.status()).toBeLessThan(400);

    // Partial PO receipt in Session A updates remaining balance live in Session B (supply head).
    await loginAs(sessionB, 'supply@e2e.test', 'password', {
        redirectTo: false,
    });
    await Promise.all([
        openLiveView(sessionA, poUrl),
        openLiveView(sessionB, poUrl),
    ]);
    await expect(
        sessionB.getByRole('button', { name: 'Fill remaining (10)' }),
    ).toBeVisible();

    await sessionA.locator('#receive-qty-0').fill('4');
    await sessionA.getByRole('button', { name: 'Receive items' }).click();

    await expect(
        sessionB.getByRole('button', { name: 'Fill remaining (6)' }),
    ).toBeVisible();
    await sessionB.getByRole('button', { name: 'Fill remaining (6)' }).click();
    await expect(sessionB.locator('#receive-qty-0')).toHaveValue('6');
});

test('syncs requisition issuance with requester view and stock history across sessions', async ({
    page: sessionA,
    otherSession,
    browser,
    baseURL,
}) => {
    const sessionB = await otherSession.newPage();
    const requesterContext = await browser.newContext();

    try {
        const requesterPage = await requesterContext.newPage();
        await Promise.all([
            loginAs(sessionA, admin, 'password', { redirectTo: false }),
            loginAs(sessionB, 'supply@e2e.test', 'password', {
                redirectTo: false,
            }),
            loginAs(requesterPage, 'requester@e2e.test', 'password', {
                redirectTo: '/inventory/requisitions',
            }),
        ]);

        await requesterPage
            .getByRole('button', { name: 'Browse products', exact: true })
            .click();
        const productDialog = requesterPage.getByRole('dialog', {
            name: 'Browse products for this request',
        });
        await productDialog
            .getByRole('searchbox', { name: 'Search products' })
            .fill('CON-E2E-001');
        await expect(productDialog.getByLabel('Quantity')).toHaveCount(1);
        await productDialog.getByLabel('Quantity').fill('2');
        await productDialog.getByRole('button', { name: 'Add' }).click();
        await productDialog.getByRole('button', { name: 'Done' }).click();
        await expect(
            requesterPage.getByTestId('submit-requisition-button'),
        ).toBeEnabled();
        await Promise.all([
            requesterPage.waitForResponse(
                (response) =>
                    new URL(response.url()).pathname ===
                        '/inventory/requisitions' &&
                    response.request().method() === 'POST' &&
                    response.status() < 400,
            ),
            requesterPage.getByTestId('submit-requisition-button').click(),
        ]);
        const requisitionId = getLatestRequisitionId('requester@e2e.test');
        const requisitionUrl = new URL(
            `/inventory/requisitions/${requisitionId}`,
            baseURL,
        ).href;

        await Promise.all([
            openLiveView(requesterPage, requisitionUrl),
            openLiveView(
                sessionA,
                new URL('/inventory/movements', baseURL).href,
            ),
            openLiveView(sessionB, requisitionUrl),
        ]);

        await sessionB.getByLabel('Approval notes (optional)').press('Enter');
        await sessionB
            .getByRole('dialog', { name: 'Approve this request?' })
            .getByRole('button', { name: 'Approve' })
            .click();
        await expect(
            requesterPage.getByTestId('requisition-status-value'),
        ).toHaveText('Approved');

        const stockBeforeRelease = getProductOnHandQtyBySku('CON-E2E-001');
        await sessionB.getByTestId('issue-requisition-button').click();
        await expect(
            requesterPage.getByTestId('requisition-status-value'),
        ).toHaveText('Released');
        await expect(sessionA.locator('body')).toContainText(
            `${stockBeforeRelease} → ${stockBeforeRelease - 2}`,
        );
    } finally {
        await requesterContext.close();
    }
});

test('syncs physical count observations across sessions while preserving unsaved line drafts', async ({
    page: sessionA,
    otherSession,
    browser,
    baseURL,
}, testInfo) => {
    const sessionB = await otherSession.newPage();
    const productId = getProductIdBySku('CON-E2E-001');
    const assetId = getAssetIdByTagCode('AST-E2E-0001');
    const custodianId = getUserIdByEmail('custodian@e2e.test');

    await loginAs(sessionA, admin, 'password', { redirectTo: '/dashboard' });
    const adminToken = (await xsrfHeaders(sessionA))['X-XSRF-TOKEN'];
    const countRes = await sessionA
        .context()
        .request.post('/inventory/counts', {
            maxRedirects: 0,
            headers: {
                Accept: 'text/html,application/xhtml+xml',
                'X-XSRF-TOKEN': adminToken,
            },
            data: {
                counting_date: '2027-01-01',
                scope: `Realtime Count ${testInfo.project.name}`,
                assigned_to: custodianId,
                product_ids: [productId],
                asset_ids: [assetId],
            },
        });
    expect(countRes.status()).toBeLessThan(400);
    const countLocation = countRes.headers()['location'] ?? '';
    const countIdMatch = countLocation.match(/\/inventory\/counts\/(\d+)/);
    expect(countIdMatch).not.toBeNull();
    const countUrl = new URL(`/inventory/counts/${countIdMatch![1]}`, baseURL)
        .href;

    const custodianDraftContext = await browser.newContext();

    try {
        const custodianDraftPage = await custodianDraftContext.newPage();
        await Promise.all([
            loginAs(sessionB, 'custodian@e2e.test', 'password', {
                redirectTo: false,
            }),
            loginAs(custodianDraftPage, 'custodian@e2e.test', 'password', {
                redirectTo: false,
            }),
        ]);
        await Promise.all([
            openLiveView(sessionA, countUrl),
            openLiveView(sessionB, countUrl),
            openLiveView(custodianDraftPage, countUrl),
        ]);

        const draftInputs = custodianDraftPage.getByLabel('Counted quantity');
        await expect.poll(() => draftInputs.count()).toBeGreaterThanOrEqual(2);
        await draftInputs.nth(0).fill('77');
        await draftInputs.last().fill('1');

        await sessionB.getByLabel('Counted quantity').nth(0).fill('95');
        await sessionB
            .getByRole('button', { name: 'Save count' })
            .nth(0)
            .click();

        await expect(sessionA.locator('body')).toContainText('95');
        await expect(
            custodianDraftPage.getByRole('status').filter({
                hasText: 'This line changed in another session.',
            }),
        ).toBeVisible();
        await expect(draftInputs.nth(0)).toHaveValue('77');
        await expect(draftInputs.last()).toHaveValue('1');
    } finally {
        await custodianDraftContext.close();
    }
});

test('syncs booking availability and handover custody across sessions', async ({
    page: sessionA,
    otherSession,
    baseURL,
}, testInfo) => {
    const sessionB = await otherSession.newPage();
    const bookingsUrl = new URL('/inventory/bookings', baseURL).href;
    await Promise.all([
        loginAs(sessionA, admin, 'password', { redirectTo: false }),
        loginAs(sessionB, 'requester@e2e.test', 'password', {
            redirectTo: false,
        }),
    ]);
    await Promise.all([
        openLiveView(sessionA, bookingsUrl),
        openLiveView(sessionB, bookingsUrl),
    ]);

    const projectOffset =
        testInfo.project.name === 'chromium'
            ? 10
            : testInfo.project.name === 'firefox'
              ? 20
              : 30;
    const bookingDate = new Date();
    bookingDate.setDate(bookingDate.getDate() + projectOffset);
    const datePart = bookingDate.toISOString().slice(0, 10);
    const bookingPurpose = `Realtime booking ${testInfo.project.name} ${Date.now()}`;

    await sessionB
        .getByTestId('booking-asset-search-input')
        .fill('AST-E2E-0002');
    await expect(sessionB).toHaveURL(/asset_search=AST-E2E-0002$/);
    await expect(sessionB.getByTestId('booking-asset-select')).toHaveValue(
        /\d+/,
    );
    await sessionB.getByTestId('booking-start-input').fill(`${datePart}T09:00`);
    await sessionB.getByTestId('booking-end-input').fill(`${datePart}T11:00`);
    await sessionB.getByTestId('booking-purpose-input').fill(bookingPurpose);
    await sessionB.getByTestId('request-booking-button').click();

    await expect(
        sessionA.getByTestId('approve-booking-button').first(),
    ).toBeVisible();
    await expect(sessionA.locator('body')).toContainText('1 pending');
    await sessionA.getByTestId('approve-booking-button').first().click();
    await expect(sessionB.locator('body')).toContainText(
        'Business Laptop, 14-inch - Approved',
    );

    const handoverUrl = new URL('/inventory/handover', baseURL).href;
    await loginAs(sessionB, 'custodian@e2e.test', 'password', {
        redirectTo: false,
    });
    await Promise.all([
        openLiveView(sessionA, handoverUrl),
        openLiveView(sessionB, handoverUrl),
    ]);

    const manualRecipient = `Prof. Realtime ${testInfo.project.name}`;
    await sessionB.getByTestId('handover-asset-tag-input').fill('AST-E2E-0001');
    await sessionB.getByTestId('handover-asset-tag-input').press('Enter');
    await expect(sessionB.getByTestId('handover-selected-asset')).toContainText(
        'AST-E2E-0001',
    );
    await sessionB.getByTestId('handover-recipient-type-manual').click();
    await sessionB.getByTestId('handover-manual-name').fill(manualRecipient);
    await sessionB.getByTestId('handover-proof-none').click();
    await sessionB.getByTestId('complete-direct-handover-button').click();

    const adminRow = sessionA
        .getByTestId('handover-history-row')
        .filter({ hasText: manualRecipient })
        .first();
    await expect(adminRow).toBeVisible();
    await expect(adminRow).toContainText('With Recipient');

    const custodianRow = sessionB
        .getByTestId('handover-history-row')
        .filter({ hasText: manualRecipient })
        .first();
    await custodianRow.getByTestId('handover-mark-returned-button').click();
    await expect(sessionB.getByTestId('handover-return-dialog')).toBeVisible();
    await sessionB.getByTestId('handover-return-confirm').click();

    await expect(adminRow).toContainText('Returned');
});

test('preserves focus, unsaved text, and readable status across phone, tablet, and desktop viewports in light and dark themes', async ({
    page: writer,
    otherSession,
    baseURL,
}, testInfo) => {
    const editor = await otherSession.newPage();
    const editorUrl = new URL(`${productPath()}/edit`, baseURL).href;
    await loginAs(writer, admin, 'password', { redirectTo: false });
    await loginAs(editor, admin, 'password', { redirectTo: false });
    await Promise.all([
        openLiveView(editor, editorUrl),
        writer.goto(editorUrl, { waitUntil: 'domcontentloaded' }),
    ]);

    const viewports = [
        { label: 'phone', width: 375, height: 812 },
        { label: 'tablet', width: 768, height: 1024 },
        { label: 'desktop', width: 1280, height: 900 },
    ];

    for (const viewport of viewports) {
        await editor.setViewportSize({
            width: viewport.width,
            height: viewport.height,
        });
        await editor.evaluate(() => {
            document.documentElement.classList.remove('dark');
        });

        const draftValue = `Draft ${testInfo.project.name} ${viewport.label}`;
        const input = productName(editor);
        await input.click();
        await input.fill(draftValue);
        await expect(input).toBeFocused();

        await productName(writer).fill(
            `Remote ${testInfo.project.name} ${viewport.label}`,
        );
        await save(writer);

        const statusBanner = editor.getByRole('status').filter({
            hasText: 'This product changed in another session.',
        });
        await expect(statusBanner).toBeVisible();
        await expect(input).toBeFocused();
        await expect(input).toHaveValue(draftValue);

        for (const isDark of [false, true]) {
            await editor.evaluate((dark) => {
                document.documentElement.classList.toggle('dark', dark);
            }, isDark);

            const metrics = await statusBanner.evaluate((el) => {
                const rect = el.getBoundingClientRect();
                const style = window.getComputedStyle(el);

                return {
                    width: rect.width,
                    height: rect.height,
                    right: rect.right,
                    viewportWidth: window.innerWidth,
                    opacity: style.opacity,
                    color: style.color,
                    backgroundColor: style.backgroundColor,
                };
            });
            expect(metrics.width).toBeGreaterThan(0);
            expect(metrics.height).toBeGreaterThan(0);
            expect(metrics.right).toBeLessThanOrEqual(
                metrics.viewportWidth + 1,
            );
            expect(metrics.opacity).toBe('1');
            expect(metrics.color).not.toBe(metrics.backgroundColor);
        }

        await expect(input).toBeFocused();
        await expect(input).toHaveValue(draftValue);
    }
});
