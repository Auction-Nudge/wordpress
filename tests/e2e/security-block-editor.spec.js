const { test, expect } = require('@playwright/test');
const {
	STUB_LISTING_PRICE,
	STUB_LISTING_TITLE,
	captureScreenshot,
	createPage,
	deletePage,
	login,
	stubAuctionNudgeRequests,
	trackConsoleErrors,
	waitForBlockPreviewFrame,
	waitForBlockPreviewSrc,
} = require('./helpers');

test('authenticated block preview carries a nonce and renders safely', async ({
	page,
}, testInfo) => {
	test.setTimeout(120_000);

	const errors = trackConsoleErrors(page);

	/*
	 * The page is created with the block already in its content, rather than
	 * through the inserter UI, so the test does not depend on editor chrome.
	 * Opening it in the block editor still renders the real ServerSideRender
	 * preview and exposes the preview iframe's nonce.
	 */
	const pageId = createPage({
		title: `AN security preview ${Date.now()}`,
		status: 'draft',
		content:
			'<!-- wp:your-ebay-listings/block {"SellerID":"an_security_test","siteid":"3","theme":"responsive","MaxEntries":6} /-->',
	});

	try {
		await stubAuctionNudgeRequests(page);
		await login(page);

		await page.goto(`/wp-admin/post.php?post=${pageId}&action=edit`, {
			waitUntil: 'domcontentloaded',
		});

		const src = await waitForBlockPreviewSrc(page);
		expect(src).toBeTruthy();

		const previewUrl = new URL(src);
		expect(previewUrl.searchParams.get('an_action')).toBe('block_preview');

		const nonce = previewUrl.searchParams.get('an_nonce');
		expect(nonce, 'Block preview URL should include an_nonce').toBeTruthy();
		expect(nonce.length).toBeGreaterThan(5);

		const response = await page.request.get(previewUrl.toString());
		expect(response.status()).toBe(200);

		const body = await response.text();
		expect(body).toContain('auction-nudge-');
		expect(body).not.toContain('<svg');
		expect(body).not.toContain('onload');
		expect(body).not.toContain('alert(1)');

		// The same authenticated request without the nonce must be rejected.
		const withoutNonce = new URL(previewUrl);
		withoutNonce.searchParams.delete('an_nonce');
		const rejected = await page.request.get(withoutNonce.toString());
		expect(rejected.status()).toBe(403);

		// A valid nonce must not make the parser reflect a malicious request.
		const tampered = new URL(previewUrl);
		tampered.searchParams.set(
			'an_request',
			'item_target/x"><svg onload=alert(1)>'
		);
		const tamperedResponse = await page.request.get(tampered.toString());
		expect(tamperedResponse.status()).toBeLessThan(500);

		const tamperedBody = await tamperedResponse.text();
		expect(tamperedBody).not.toContain('<svg');
		expect(tamperedBody).not.toContain('onload');
		expect(tamperedBody).not.toContain('alert(1)');

		// Dismiss the first-run editor guide so the canvas is visible in the
		// screenshot evidence.
		const guideClose = page.locator(
			'.components-modal__header button[aria-label="Close"]'
		);
		if (await guideClose.isVisible().catch(() => false)) {
			await guideClose.click();
			await page.waitForTimeout(300);
		}

		// The real preview iframe must render the stubbed listing content.
		const previewFrame = await waitForBlockPreviewFrame(page);
		await expect(previewFrame.locator('.an-test-listing')).toBeVisible();
		await expect(previewFrame.locator('.an-test-title')).toHaveText(
			STUB_LISTING_TITLE
		);
		await expect(previewFrame.locator('.an-test-price')).toHaveText(
			STUB_LISTING_PRICE
		);

		await captureScreenshot(page, testInfo, 'security-block-editor', {
			fullPage: false,
		});

		expect(errors).toEqual([]);
	} finally {
		deletePage(pageId);
	}
});
