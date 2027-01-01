import { test, expect } from '@playwright/test';

for (const width of [320, 390, 768, 1024, 1440]) {
    test(`responsive storefront at ${width}px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/');
        const card = page.getByRole('article').first();
        await expect(card).toBeVisible();
        await expect(page.locator('.promos button')).toHaveCount(4);
        await expect.poll(() => page.evaluate(() => document.body.scrollWidth)).toBe(width);
        await expect(page.locator('.catalog h2')).toHaveText(['Recommended for you', 'Best sellers', 'Deals']);
        await expect(page.locator('.games').first()).toHaveCSS('display', 'grid');
        if (width < 1024) await page.getByRole('button', { name: 'Search', exact: true }).click();
        const search = page.getByRole('searchbox');
        await search.fill('wildlnds');
        await expect(page.getByRole('option', { name: /Wildlands/ }).first()).toBeVisible();
        await search.press('Enter');
        await expect(page.getByRole('article')).toHaveCount(5);
        await expect(card).toContainText('Wildlands');
        if (width < 1024) await page.getByRole('button', { name: 'Search', exact: true }).click();
        await search.fill('unavailable title');
        await search.press('Enter');
        await expect(page.getByText('No games found.', { exact: false })).toBeVisible();
        await expect(page).toHaveURL(/store\?q=/);
        await page.getByRole('button', { name: 'Categories', exact: true }).click();
        await page.locator('#market-categories').getByText('Steam', { exact: true }).click();
        await expect(page.getByRole('article')).toHaveCount(15);
        await expect(page.getByRole('article').filter({ hasText: 'Sold out' }).getByRole('button', { name: /^Add / })).toBeDisabled();
        await card.getByRole('button', { name: /^Ashen Crown/ }).click();
        await expect(page).toHaveURL(/products\/ashen-crown/);
        await expect(page.getByText('Pixel Market')).toBeVisible();
        await page.getByRole('button', { name: 'Add to cart from Arcade Shop' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText('€22.49');
        await dialog.getByRole('button', { name: /^Remove/ }).click();
        await expect(dialog).toContainText('Your cart is empty');
        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
    });
}

test('favorites and keyboard navigation', async ({ page }) => {
    await page.goto('/');
    const save = page.getByRole('button', { name: /^Favorite Block Rush/ });
    await save.first().press('Enter');
    await expect(save.first()).toHaveAttribute('aria-pressed', 'true');
    await page.reload();
    await expect(save.first()).toHaveAttribute('aria-pressed', 'true');
    await page.getByRole('button', { name: 'Favorites', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Block Rush');
    await page.getByRole('button', { name: /^Remove favorite Block Rush/ }).click();
    await expect(page.getByRole('dialog')).toContainText('No favorites yet.');
});

test('mobile filters preserve search, sorting and price edits across navigation', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 900 });
    await page.goto('/store?q=Ashen');
    await expect(page.getByRole('article').first()).toBeVisible();
    await page.getByRole('button', { name: 'Filters', exact: true }).click();
    await page.getByLabel('Maximum price').fill('21.24');
    await page.getByRole('combobox', { name: 'Platform' }).selectOption('Steam');
    await page.getByRole('combobox', { name: 'Region' }).selectOption('Global');
    await page.getByLabel('Sort games').selectOption('price_asc');
    await expect(page.getByLabel('Maximum price')).toHaveValue('21.24');
    await page.getByRole('button', { name: 'Apply price' }).click();
    await expect(page.getByRole('article')).toHaveCount(1);
    await expect(page).toHaveURL(/max=2124/);
    await page.getByRole('button', { name: 'Remove filter Up to €21.24' }).click();
    await expect(page).not.toHaveURL(/max=/);
    await page.goBack();
    await expect(page.getByLabel('Maximum price')).toHaveValue('21.24');
    await page.getByRole('button', { name: 'Clear filters' }).click();
    await expect(page).toHaveURL(/store\?q=Ashen&sort=price_asc$/);
    await expect(page.getByRole('article')).toHaveCount(5);
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);
});

test('failed homepage can be retried', async ({ page }) => {
    await page.route('**/api/home', route => route.fulfill({ status: 503 }), { times: 1 });
    await page.goto('/');
    await page.getByRole('button', { name: 'Retry' }).click();
    await expect(page.getByRole('article').first()).toBeVisible();
});

test('homepage follows the server order and renamed category filters', async ({ page }) => {
    await page.route('**/api/home', async route => {
        const response = await route.fetch();
        const data = await response.json();
        const deals = data.blocks.find((block: { type: string }) => block.type === 'deals');
        const platform = data.filters.find((filter: { name: string }) => filter.name === 'Steam');
        await route.fulfill({ json: {
            ...data,
            blocks: [{ ...deals, heading: 'Selected offers' }, ...data.blocks.filter(
                (block: { type: string }) => block.type === 'recommended')],
            categories: ['Desktop picks'],
            filters: [{ ...platform, name: 'Desktop picks' }],
        } });
    });
    await page.goto('/');
    await expect(page.locator('.catalog h2')).toHaveText(['Selected offers', 'Recommended for you']);
    await expect(page.locator('.promos')).toHaveCount(0);
    await page.getByRole('button', { name: 'Desktop picks' }).click();
    await expect(page.getByRole('article')).toHaveCount(15);
});
