const { test, expect } = require('@playwright/test');
const {
	getPluginSettings,
	login,
	resetPluginSettings,
} = require('./helpers');

test.afterAll(() => {
	resetPluginSettings();
});

test.beforeEach(async ({ page }) => {
	// The plugin stores its settings in the an_options option. The browser
	// tests target the development site (11100), so the reset runs through
	// the "cli" container, not "tests-cli" (which targets the PHPUnit DB).
	resetPluginSettings();
	await login(page);
});

test('settings preview POST without a nonce does not change protected settings', async ({
	page,
}) => {
	const response = await page.request.post(
		'/wp-admin/options-general.php?page=an_options_page&tab=embed',
		{
			form: {
				item_SellerID: 'csrf_attacker',
				item_siteid: '3',
				preview_tools: 'Preview',
			},
			maxRedirects: 0,
		}
	);

	const body = await response.text();
	const settings = getPluginSettings();

	// Either the request is rejected outright, or it must not have written
	// the attacker-controlled value. The rejection must not reflect it either.
	const rejected = response.status() >= 400 || response.status() === 302;
	expect(rejected || !settings.an_ebay_user).toBeTruthy();
	expect(settings.an_ebay_user || '').toBe('');
	expect(settings.an_ebay_site || '').toBe('');
	expect(body).not.toContain('csrf_attacker');

	// Confirm through the settings UI as well as the stored option.
	await page.goto(
		'/wp-admin/options-general.php?page=an_options_page&tab=general',
		{ waitUntil: 'domcontentloaded' }
	);
	await expect(page.locator('#an_ebay_user')).toHaveValue('');
});

test('settings preview form with its nonce saves the settings', async ({
	page,
}) => {
	await page.goto(
		'/wp-admin/options-general.php?page=an_options_page&tab=embed',
		{ waitUntil: 'domcontentloaded' }
	);

	const form = page.locator('#an-shortcode-form');
	await expect(form).toBeVisible();

	const nonceField = form.locator('input[type="hidden"][name*="nonce"]');
	await expect(nonceField.first()).toHaveValue(/.+/);

	await form
		.locator('input[name="item_SellerID"]')
		.fill('csrf_legit_user');
	await form.locator('select[name="item_siteid"]').selectOption('3');

	await Promise.all([
		page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
		form.locator('input[name="preview_tools"]').click(),
	]);

	const settings = getPluginSettings();
	expect(settings.an_ebay_user).toBe('csrf_legit_user');
	expect(String(settings.an_ebay_site)).toBe('3');

	// Confirm the saved settings are rendered back through the public UI.
	await page.goto(
		'/wp-admin/options-general.php?page=an_options_page&tab=general',
		{ waitUntil: 'domcontentloaded' }
	);
	await expect(page.locator('#an_ebay_user')).toHaveValue('csrf_legit_user');
	await expect(page.locator('#an_ebay_site')).toHaveValue('3');
});
