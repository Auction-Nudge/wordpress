const { test, expect } = require('@playwright/test');
const {
	captureScreenshot,
	login,
	trackConsoleErrors,
} = require('./helpers');

test('admin settings page loads and tabs work without console errors', async ({
	page,
}, testInfo) => {
	const errors = trackConsoleErrors(page);

	await login(page);

	await page.goto('/wp-admin/options-general.php?page=an_options_page&tab=general', {
		waitUntil: 'domcontentloaded',
	});

	await expect(page.locator('#an-options-container h1')).toHaveText(
		'Auction Nudge'
	);
	await expect(page.locator('a.nav-tab-general')).toBeVisible();
	await expect(page.locator('a.nav-tab-embed')).toBeVisible();
	await expect(page.locator('#an-settings-general')).toBeVisible();

	await captureScreenshot(page, testInfo, 'admin-settings-general');

	await Promise.all([
		page.waitForURL(/tab=embed/),
		page.locator('a.nav-tab-embed').click(),
	]);

	await expect(page.locator('#an-shortcode-form')).toBeVisible();

	// The admin tab switch fades the panels; wait for it to settle.
	await page.waitForTimeout(500);
	await captureScreenshot(page, testInfo, 'admin-settings-embed');

	await Promise.all([
		page.waitForURL(/tab=general/),
		page.locator('a.nav-tab-general').click(),
	]);

	await expect(page.locator('#an-settings-general')).toBeVisible();

	expect(errors).toEqual([]);
});
