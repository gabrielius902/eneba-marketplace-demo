import { test, expect } from '@playwright/test';

test('direct navigation reaches PostgreSQL through Laravel', async ({ page }) => {
    await page.goto('/system/status');
    await expect(page.getByRole('status')).toHaveText('API and database connected');
});

test('reports downtime', async ({ page }) => {
    await page.route('**/api/health', route => route.fulfill({ status: 503 }));
    await page.goto('/system/status');
    await expect(page.getByRole('status')).toHaveText('Service unavailable');
});
