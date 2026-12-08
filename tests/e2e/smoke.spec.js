const { test, expect } = require('@playwright/test');
const { captureScreenshot, trackConsoleErrors } = require('./helpers');

test('homepage loads without console errors', async ({ page }, testInfo) => {
	const errors = trackConsoleErrors(page);

	const response = await page.goto('/');

	expect(response, 'Homepage should return a response').not.toBeNull();
	expect(response.status()).toBe(200);
	await expect(page.locator('body')).toBeVisible();
	expect((await page.title()).length).toBeGreaterThan(0);

	await captureScreenshot(page, testInfo, 'smoke-homepage');

	expect(errors).toEqual([]);
});
