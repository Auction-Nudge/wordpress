const { test, expect } = require('@playwright/test');
const {
	STUB_LISTING_PRICE,
	STUB_LISTING_TITLE,
	captureScreenshot,
	createPage,
	deletePage,
	stubAuctionNudgeRequests,
	trackConsoleErrors,
} = require('./helpers');

test('block and shortcode render the snippet containers without console errors', async ({
	page,
}, testInfo) => {
	const pageId = createPage({
		title: `AN frontend ${Date.now()}`,
		content: [
			'<!-- wp:your-ebay-listings/block {"SellerID":"an_e2e_seller","siteid":"3","theme":"responsive","MaxEntries":6} /-->',
			'[auction-nudge sellerid="an_e2e_seller" siteid="3"]',
		].join('\n\n'),
	});

	try {
		await stubAuctionNudgeRequests(page);
		const errors = trackConsoleErrors(page);

		const response = await page.goto(`/?page_id=${pageId}`);
		expect(response, 'Frontend page should return a response').not.toBeNull();
		expect(response.status()).toBe(200);

		await expect
			.poll(async () => page.locator('[id^="auction-nudge-"]').count(), {
				timeout: 15_000,
			})
			.toBeGreaterThanOrEqual(2);

		const containers = page.locator('[id^="auction-nudge-"]');
		const containerCount = await containers.count();
		expect(containerCount).toBeGreaterThanOrEqual(2);

		for (let i = 0; i < containerCount; i++) {
			await expect(containers.nth(i)).toBeVisible();
		}

		// The stubbed feed must render a listing inside every container.
		await expect
			.poll(async () => page.locator('.an-test-listing').count(), {
				timeout: 15_000,
			})
			.toBeGreaterThanOrEqual(containerCount);

		expect(await page.locator('.an-test-listing').count()).toBe(containerCount);

		for (let i = 0; i < containerCount; i++) {
			const container = containers.nth(i);

			await expect(container.locator('.an-test-listing')).toBeVisible();
			await expect(container.locator('.an-test-title')).toHaveText(
				STUB_LISTING_TITLE
			);
			await expect(container.locator('.an-test-price')).toHaveText(
				STUB_LISTING_PRICE
			);
		}

		const feedScripts = page.locator('script[src*="/feed/item/js/"]');
		await expect.poll(async () => feedScripts.count()).toBeGreaterThanOrEqual(1);

		const feedSrc = await feedScripts.first().getAttribute('src');
		expect(feedSrc).toContain('an_e2e_seller');

		await captureScreenshot(page, testInfo, 'frontend-block-and-shortcode');
		expect(errors).toEqual([]);
	} finally {
		deletePage(pageId);
	}
});
