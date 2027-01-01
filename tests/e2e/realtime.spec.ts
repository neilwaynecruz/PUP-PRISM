import { expect, test as base } from '@playwright/test';
import type { BrowserContext, Page } from '@playwright/test';
import { loginAs } from './fixtures/auth';
import { getProductIdBySku } from './helpers/db';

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

async function openLiveView(page: Page, url: string): Promise<void> {
    await Promise.all([
        page.waitForResponse(
            (response) =>
                response.url() === url &&
                response.ok() &&
                response.request().headers()['x-prism-realtime'] === '1',
        ),
        page.goto(url, { waitUntil: 'domcontentloaded' }),
    ]);
}

test('another authorized account receives committed updates and catches up after reconnecting', async ({
    page: writer,
    otherSession,
    baseURL,
}, testInfo) => {
    const reader = await otherSession.newPage();
    const productUrl = new URL(productPath(), baseURL).href;
    const frames: string[] = [];
    const requests: string[] = [];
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
    await Promise.all([
        openLiveView(reader, productUrl),
        writer.goto(`${productUrl}/edit`, { waitUntil: 'domcontentloaded' }),
    ]);
    reader.on('request', (request) => {
        if (request.headers()['x-prism-realtime']) {
            requests.push(request.headers()['x-inertia-partial-data'] ?? '');
        }
    });

    const name = `Live paper ${testInfo.project.name}`;
    await productName(writer).fill(name);
    const started = Date.now();
    await save(writer);
    await expect(
        reader.getByRole('heading', { name, exact: true }),
    ).toBeVisible();
    expect(frames.length).toBeGreaterThan(0);
    expect(requests.flatMap((request) => request.split(','))).toEqual(
        expect.arrayContaining([
            'product',
            'stockMovements',
            'can',
            'isDeleted',
        ]),
    );
    expect(requests.every((request) => request.length > 0)).toBe(true);
    await testInfo.attach('local observation', {
        body: JSON.stringify({
            saveToVisibleMs: Date.now() - started,
            partialRequests: requests.length,
        }),
        contentType: 'application/json',
    });

    await otherSession.setOffline(true);
    const nextName = `${name} updated`;
    await productName(writer).fill(nextName);
    await save(writer);
    await expect(
        writer.getByText('Product updated.', { exact: true }),
    ).toBeVisible();
    await otherSession.setOffline(false);
    await expect(
        reader.getByRole('heading', { name: nextName, exact: true }),
    ).toBeVisible();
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
    await productName(writer).fill(`Updated paper ${testInfo.project.name}`);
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
