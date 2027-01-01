import { execFileSync } from 'node:child_process';
import { test, expect, type Page } from '@playwright/test';

declare global {
    interface Window {
        recordPolicyViolation(directive: string): Promise<void>;
    }
}

for (const width of [390, 1440]) {
    test(`purchase and recover two keys at ${width}px`, async ({ page }) => {
        test.setTimeout(90000);
        const buyer = { login: '' };
        const violations: string[] = [];
        await page.exposeFunction('recordPolicyViolation', (directive: string) => violations.push(directive));
        await page.addInitScript(() => {
            document.addEventListener('securitypolicyviolation', event => {
                void window.recordPolicyViolation(event.effectiveDirective);
            });
        });
        try {
            await page.setViewportSize({ width, height: 900 });
            await purchase(page, buyer);
            expect(violations).toEqual([]);
        } finally {
            if (buyer.login) execFileSync('php', ['tests/Support/cleanup-browser.php', buyer.login], {
                env: { ...process.env, APP_ENV: 'testing', DB_CONNECTION: 'pgsql',
                    DB_HOST: '127.0.0.1', DB_DATABASE: 'eneba_test', DB_URL: '' },
            });
        }
    });
}

async function checkWidths(page: Page) {
    const original = page.viewportSize()!;
    const widths = original.width === 390 ? [320, 390] : [768, 1024, 1440];
    for (const width of widths) {
        await page.setViewportSize({ width, height: original.height });
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
    }
}

async function purchase(page: Page, buyer: { login: string }) {
    const password = crypto.randomUUID();
    await page.goto('/');
    await expect(page.getByRole('article').first()).toBeVisible();
    if (page.viewportSize()?.width === 390) {
        await page.getByRole('button', { name: 'Categories', exact: true }).click();
        await page.locator('#market-categories').getByText('Steam', { exact: true }).click();
    } else {
        const search = page.getByRole('searchbox');
        await search.fill('Ashn Crown');
        await search.press('Enter');
    }
    await expect(page).toHaveURL(/\/store\?/);
    await page.getByRole('article').first().getByRole('button', { name: /^Favorite Ashen Crown/ }).click();
    await page.getByRole('article').first().getByRole('button', { name: /^Ashen Crown/ }).click();
    await expect(page.getByText('Pixel Market')).toBeVisible();
    await page.getByRole('button', { name: 'Add to cart from Arcade Shop' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('€22.49');
    await dialog.getByLabel('Increase quantity').click();
    await expect(dialog).toContainText('€44.98');
    await page.reload();
    await page.getByLabel('Cart', { exact: true }).click();
    await expect(dialog).toContainText('€44.98');
    await dialog.getByText('Checkout').click();
    await expect(page).toHaveURL(/login\?next=/);
    await page.getByRole('link', { name: 'Create account' }).click();
    await page.getByLabel('Display name').fill('Browser test buyer');
    await expect(page.locator('input[name=email]')).toHaveCount(0);
    await page.getByLabel('Password', { exact: true }).fill(password);
    await page.getByLabel('Confirm password').fill(password);
    await page.getByRole('button', { name: 'Register', exact: true }).click();
    await expect(page).toHaveURL(/\/checkout#welcome$/);
    const profile = await page.request.get('/api/me', { headers: { Accept: 'application/json' } });
    expect(profile.status()).toBe(200);
    buyer.login = (await profile.json()).email;
    const login = page.getByLabel('Save your demo login');
    await expect(login).toHaveValue(/^demo-[a-f0-9-]{36}@example\.test$/);
    const email = await login.inputValue();
    expect(email === buyer.login).toBe(true);
    await page.getByRole('button', { name: 'Copy demo login' }).click();
    await expect(page.locator('.login-details [aria-live]')).toHaveText(/Login copied|Login selected/);
    await page.getByRole('button', { name: 'Favorites', exact: true }).click();
    await expect(dialog).toContainText('Ashen Crown');
    await page.keyboard.press('Escape');
    await expect(page.locator('main')).toContainText('Arcade Shop');
    await checkWidths(page);
    await expect(page.locator('main')).toContainText('€44.98');
    await page.getByRole('button', { name: 'Edit cart' }).click();
    await dialog.getByLabel('Decrease quantity').click();
    await expect(page.locator('main')).toContainText('€22.49');
    await dialog.getByLabel('Increase quantity').click();
    await expect(page.locator('main')).toContainText('€44.98');
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'Simulate decline' }).click();
    await expect(page.getByRole('alert')).toContainText('Your cart is unchanged');
    await expect(page.getByRole('button', { name: 'Simulate successful payment' })).toBeEnabled();
    await page.getByLabel('Account', { exact: true }).click();
    await dialog.getByText('Order history').click();
    await expect(page.getByText('No orders yet.')).toBeVisible();
    await page.goto('/checkout');
    const approval = page.waitForResponse(r => r.url().endsWith('/api/checkout') && r.request().method() === 'POST');
    await page.getByText('Simulate successful payment').click();
    expect((await approval).status()).toBe(201);
    await expect(page).toHaveURL(/\/orders\/\d+$/);
    const receipt = new URL(page.url()).pathname;
    const codes = page.locator('main code');
    await expect(codes).toHaveCount(2);
    const keys = await codes.allTextContents();
    expect(new Set(keys).size).toBe(2);
    expect(keys.every(key => key.startsWith('DEMO-'))).toBe(true);
    await checkWidths(page);
    await page.getByRole('button', { name: 'Copy key 1' }).click();
    await expect(page.locator('.digital-key').first().getByRole('status')).toHaveText(/Copied|copy it manually/);
    await expect(page.locator('main')).toContainText('€44.98');
    await page.getByLabel('Cart', { exact: true }).click();
    await expect(dialog).toContainText('Your cart is empty');
    await page.keyboard.press('Escape');
    await page.getByLabel('Account', { exact: true }).click();
    await expect(dialog.getByLabel('Save your login before signing out')).toHaveValue(email);
    await dialog.getByText('Sign out').click();
    await expect(page).toHaveURL(/:8011\/$/);
    await page.getByRole('button', { name: 'Favorites', exact: true }).click();
    await expect(dialog).toContainText('No favorites yet.');
    await page.keyboard.press('Escape');
    await page.getByLabel('Cart', { exact: true }).click();
    await expect(dialog).toContainText('Your cart is empty');

    expect((await page.request.get('/api' + receipt, { headers: { Accept: 'application/json' } })).status()).toBe(401);
    await page.goto(receipt);
    await expect(page).toHaveURL(/\/login/);
    await page.goto('/login?next=https://example.invalid');
    await page.getByLabel('Demo login', { exact: true }).fill(email);
    await page.getByLabel('Password', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    await expect(page).toHaveURL(/:8011\/$/);
    await page.getByLabel('Account', { exact: true }).click();
    await dialog.getByText('Order history').click();
    const details = page.getByRole('link', { name: 'View digital keys' });
    await expect(details).toBeVisible();
    await checkWidths(page);
    await details.click();
    await expect(codes).toHaveCount(2);
    expect((await codes.allTextContents()).every((key, index) => key === keys[index])).toBe(true);
}
