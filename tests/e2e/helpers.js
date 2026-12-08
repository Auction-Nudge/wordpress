const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const pluginRoot = path.resolve(__dirname, '../..');

// Deterministic content rendered by the stubbed Auction Nudge feed.
const STUB_LISTING_TITLE = 'Auction Nudge Test Listing';
const STUB_LISTING_PRICE = '£12.34';

/**
 * Build the deterministic feed stub script.
 *
 * The same script runs on the public frontend (where the snippet enqueues the
 * feed in the footer) and inside the block-editor preview iframe (where the
 * inline script appears before the container). It therefore renders on
 * DOMContentLoaded as well as immediately, and populates every Auction Nudge
 * container in its document.
 *
 * @return {string} JavaScript body.
 */
function buildFeedStubBody() {
	return `
(function () {
	var title = ${JSON.stringify(STUB_LISTING_TITLE)};
	var price = ${JSON.stringify(STUB_LISTING_PRICE)};

	function render() {
		var containers = document.querySelectorAll('[id^="auction-nudge-"]');

		for (var i = 0; i < containers.length; i++) {
			var container = containers[i];

			if (container.querySelector('[data-an-test-listing="1"]')) {
				continue;
			}

			var listing = document.createElement('div');
			listing.className = 'an-test-listing';
			listing.setAttribute('data-an-test-listing', '1');

			var titleElement = document.createElement('strong');
			titleElement.className = 'an-test-title';
			titleElement.textContent = title;

			var priceElement = document.createElement('span');
			priceElement.className = 'an-test-price';
			priceElement.textContent = price;

			listing.appendChild(titleElement);
			listing.appendChild(document.createTextNode(' '));
			listing.appendChild(priceElement);
			container.replaceChildren(listing);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', render, { once: true });
	} else {
		render();
	}
})();
`;
}

/**
 * Collect browser console errors and uncaught page errors for a test.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @return {string[]} Array that is populated as the page runs.
 */
function trackConsoleErrors(page) {
	const errors = [];

	page.on('console', (message) => {
		if (message.type() === 'error') {
			errors.push(message.text());
		}
	});

	page.on('pageerror', (error) => {
		errors.push(error.message);
	});

	return errors;
}

/**
 * Save a screenshot to test-results/screenshots and attach it to the report.
 *
 * @param {import('@playwright/test').Page} page      Playwright page.
 * @param {import('@playwright/test').TestInfo} testInfo Playwright test info.
 * @param {string} name                                File name without extension.
 * @param {object} [options]                           Screenshot options.
 * @param {boolean} [options.fullPage]                 Capture the full page.
 * @return {Promise<string>} Saved file path.
 */
async function captureScreenshot(page, testInfo, name, { fullPage = true } = {}) {
	const directory = path.join(pluginRoot, 'test-results', 'screenshots');
	fs.mkdirSync(directory, { recursive: true });

	const file = path.join(directory, `${name}.png`);
	await page.screenshot({ path: file, fullPage });
	await testInfo.attach(name, { path: file, contentType: 'image/png' });

	return file;
}

/**
 * Log in to the development site.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 */
async function login(page) {
	await page.goto('/wp-login.php');
	await page.fill('#user_login', 'admin');
	await page.fill('#user_pass', 'password');

	/*
	 * WordPress moves focus to the username field after 200ms via
	 * wp_attempt_focus(). Wait for that timer, then set the credentials again
	 * so the submit cannot race with the login page's own focus handling.
	 */
	await page.waitForTimeout(300);
	await page.locator('#user_login').fill('admin');
	await page.locator('#user_pass').fill('password');

	await Promise.all([
		page.waitForURL(/\/wp-admin\//, { waitUntil: 'domcontentloaded' }),
		page.click('#wp-submit'),
	]);

	await page.waitForSelector('#wpadminbar', { timeout: 30_000 });
}

/**
 * Run WP-CLI against the development site (port 11100).
 *
 * The tests run against the development environment, so this deliberately
 * uses the "cli" container rather than "tests-cli" (which targets the PHPUnit
 * database on port 11101).
 *
 * @param {string[]} args WP-CLI arguments.
 * @return {string} Command stdout.
 */
function wpCli(args) {
	try {
		return execFileSync(
			'npx',
			['@wordpress/env', 'run', 'cli', 'wp', ...args],
			{
				cwd: pluginRoot,
				encoding: 'utf8',
				stdio: ['ignore', 'pipe', 'pipe'],
				timeout: 120_000,
			}
		);
	} catch (error) {
		const stderr = error.stderr ? error.stderr.toString() : '';
		const stdout = error.stdout ? error.stdout.toString() : '';
		throw new Error(
			`WP-CLI failed (${args.join(' ')}): ${stderr || stdout || error.message}`
		);
	}
}

/**
 * Evaluate PHP in the development WordPress install and return stdout.
 *
 * @param {string} php PHP code.
 * @return {string} Trimmed stdout.
 */
function wpEval(php) {
	return wpCli(['eval', php]).trim();
}

/**
 * Delete the plugin settings option.
 */
function resetPluginSettings() {
	wpEval('delete_option("an_options");');
}

/**
 * Read the plugin settings option as an object.
 *
 * @return {object} Settings object, empty when the option is not set.
 */
function getPluginSettings() {
	const json = wpEval('echo json_encode(get_option("an_options", []));');

	if (!json) {
		return {};
	}

	return JSON.parse(json);
}

/**
 * Create a published or draft page with arbitrary block/shortcode content.
 *
 * @param {object} options          Page options.
 * @param {string} options.title    Page title.
 * @param {string} options.content  Post content.
 * @param {string} [options.status] Post status (default publish).
 * @return {string} Page ID.
 */
function createPage({ title, content, status = 'publish' }) {
	const id = wpCli([
		'post',
		'create',
		`--post_type=page`,
		`--post_status=${status}`,
		`--post_title=${title}`,
		`--post_content=${content}`,
		'--porcelain',
	]).trim();

	if (!/^\d+$/.test(id)) {
		throw new Error(`Could not create page, WP-CLI returned: ${id}`);
	}

	return id;
}

/**
 * Delete a page, ignoring cleanup failures.
 *
 * @param {string} id Page ID.
 */
function deletePage(id) {
	try {
		wpCli(['post', 'delete', String(id), '--force']);
	} catch (error) {
		// Cleanup must not mask the test result.
		console.warn(`Could not delete page ${id}: ${error.message}`);
	}
}

/**
 * Stub the external Auction Nudge feed so browser tests are deterministic.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 */
async function stubAuctionNudgeRequests(page) {
	const context = page.context();
	const feedStubBody = buildFeedStubBody();

	/*
	 * Register on the browser context rather than the page so the route also
	 * applies to nested iframe requests, including the block-editor preview
	 * iframe inside the editor canvas.
	 */
	await context.route('**/feed/item/js/**', (route) =>
		route.fulfill({
			status: 200,
			contentType: 'text/javascript',
			body: feedStubBody,
		})
	);

	await context.route('**/feed/details/iframe/**', (route) =>
		route.fulfill({
			status: 200,
			contentType: 'text/html',
			body: '<!doctype html><html><head><title>Details stub</title></head><body></body></html>',
		})
	);
}

/**
 * Find the block-preview iframe inside the (possibly iframed) block editor.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @param {number} [timeout] Maximum wait in milliseconds.
 * @return {Promise<string>} Absolute iframe src.
 */
async function waitForBlockPreviewSrc(page, timeout = 30_000) {
	await page.waitForFunction(
		() => {
			function find(doc) {
				const iframe = doc.querySelector(
					'iframe[src*="an_action=block_preview"]'
				);

				if (iframe) {
					return true;
				}

				for (const child of doc.querySelectorAll('iframe')) {
					try {
						if (child.contentDocument && find(child.contentDocument)) {
							return true;
						}
					} catch (error) {
						// Cross-origin frames are not part of the editor canvas.
					}
				}

				return false;
			}

			return find(document);
		},
		{ timeout }
	);

	return page.evaluate(() => {
		function find(doc) {
			const iframe = doc.querySelector(
				'iframe[src*="an_action=block_preview"]'
			);

			if (iframe) {
				return iframe.src;
			}

			for (const child of doc.querySelectorAll('iframe')) {
				try {
					if (child.contentDocument) {
						const found = find(child.contentDocument);
						if (found) {
							return found;
						}
					}
				} catch (error) {
					// Cross-origin frames are not part of the editor canvas.
				}
			}

			return null;
		}

		return find(document);
	});
}

/**
 * Find the loaded block-preview iframe as a Playwright frame.
 *
 * page.frames() includes nested frames, so this works whether the editor
 * canvas is iframed or not.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @param {number} [timeout] Maximum wait in milliseconds.
 * @return {Promise<import('@playwright/test').Frame>} Preview frame.
 */
async function waitForBlockPreviewFrame(page, timeout = 30_000) {
	const deadline = Date.now() + timeout;

	while (Date.now() < deadline) {
		const frame = page
			.frames()
			.find((candidate) => candidate.url().includes('an_action=block_preview'));

		if (frame) {
			return frame;
		}

		await page.waitForTimeout(100);
	}

	throw new Error('Block preview iframe did not load');
}

module.exports = {
	STUB_LISTING_PRICE,
	STUB_LISTING_TITLE,
	captureScreenshot,
	createPage,
	deletePage,
	getPluginSettings,
	login,
	resetPluginSettings,
	stubAuctionNudgeRequests,
	trackConsoleErrors,
	waitForBlockPreviewFrame,
	waitForBlockPreviewSrc,
	wpCli,
	wpEval,
};
