const { test, expect } = require('@playwright/test');
const { captureScreenshot } = require('./helpers');

const PAYLOAD = 'item_target/x"><svg onload=alert(1)>';

test('unauthenticated block preview returns 403 and never reflects the payload', async ({
	page,
}, testInfo) => {
	const dialogs = [];
	page.on('dialog', async (dialog) => {
		dialogs.push(dialog.message());
		await dialog.dismiss();
	});

	const url = `/?an_action=block_preview&an_request=${encodeURIComponent(
		PAYLOAD
	)}`;
	const response = await page.goto(url);

	expect(response, 'Block preview should return a response').not.toBeNull();
	expect(response.status()).toBe(403);

	const body = await response.text();
	expect(body).not.toContain('<svg');
	expect(body).not.toContain('onload');
	expect(body).not.toContain('alert(1)');
	expect(body).not.toContain('item_target');

	await captureScreenshot(page, testInfo, 'security-block-preview-403');

	// Give any attempted script execution a chance to raise a dialog.
	await page.waitForTimeout(250);
	expect(dialogs).toEqual([]);
});

test('unauthenticated block preview is gated even with a benign request', async ({
	request,
}) => {
	const response = await request.get(
		'/?an_action=block_preview&an_request=theme/grid'
	);

	expect(response.status()).toBe(403);
});
