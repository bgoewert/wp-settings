// @ts-check
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { execFileSync } = require('node:child_process');

/**
 * A read-only settings table searched, filtered and paged (#49).
 *
 * Only a browser shows the list narrowing without a page load, the URL
 * following the query, and the GET form still working with scripts off.
 */

const LOG_URL = '/wp-admin/options-general.php?page=wp_settings_harness&tab=log';
const OPTION = 'wp_settings_harness_mail_log';

const ROWS = {
	'mail-1': { id: 'mail-1', recipient: 'ann@example.com', subject: 'Welcome aboard', template: 'welcome' },
	'mail-2': { id: 'mail-2', recipient: 'bob@example.com', subject: 'Reset your password', template: 'reset' },
	'mail-3': { id: 'mail-3', recipient: 'cy@example.com', subject: 'Welcome aboard', template: 'welcome' },
	'mail-4': { id: 'mail-4', recipient: 'dee@example.com', subject: 'Reset your password', template: 'reset' },
	'mail-5': { id: 'mail-5', recipient: 'eve@example.com', subject: 'Welcome aboard', template: 'welcome' },
};

function wp(...args) {
	return execFileSync('ddev', ['exec', '--dir', '/var/www/html/.local/wp', 'wp', ...args], { stdio: 'pipe' })
		.toString()
		.trim();
}

/** @param {import('@playwright/test').Page} page */
async function login(page) {
	await page.goto('/wp-login.php');
	await page.fill('#user_login', 'admin');
	await page.fill('#user_pass', 'admin');
	await page.click('#wp-submit');
	await page.waitForURL(/wp-admin/);
}

/** @param {import('@playwright/test').Page} page */
function recipients(page) {
	return page.locator('.wps-table-results tbody tr[data-row-id] td:first-child');
}

test.beforeAll(() => {
	wp('option', 'update', OPTION, JSON.stringify(ROWS), '--format=json');
});

test.afterAll(() => {
	wp('option', 'delete', OPTION);
});

test.describe('with JavaScript', () => {
	test.beforeEach(async ({ page }) => {
		await login(page);
		await page.goto(LOG_URL);
	});

	test('the list offers no write controls and pages newest first', async ({ page }) => {
		const table = page.locator('.wps-table');

		await expect(recipients(page)).toHaveText(['eve@example.com', 'dee@example.com']);
		await expect(table.getByRole('checkbox')).toHaveCount(0);
		await expect(table.getByRole('button', { name: /add|edit|delete|apply/i })).toHaveCount(0);
		await expect(page.getByRole('status')).toHaveText('5 items');
		await expect(page.getByRole('navigation', { name: 'Email log pages' })).toContainText('Page 1 of 3');
	});

	test('typing a search narrows the list without a page load', async ({ page }) => {
		await page.evaluate(() => {
			// @ts-ignore -- a marker a reload would wipe.
			window.wpsNoReload = true;
		});

		await page.getByRole('searchbox', { name: 'Search' }).pressSequentially('BOB');

		await expect(recipients(page)).toHaveText(['bob@example.com']);
		await expect(page.getByRole('status')).toHaveText('1 item');
		await expect(page).toHaveURL(/wps_search=BOB/);
		await expect(page).toHaveURL(/tab=log/);
		// @ts-ignore
		expect(await page.evaluate(() => window.wpsNoReload)).toBe(true);
	});

	test('a filter and a page link refresh the list in place', async ({ page }) => {
		await page.getByRole('combobox', { name: 'Template' }).selectOption('welcome');

		await expect(recipients(page)).toHaveText(['eve@example.com', 'cy@example.com']);
		await expect(page.getByRole('status')).toHaveText('3 items');

		await page.getByRole('link', { name: 'Next page' }).click();

		await expect(recipients(page)).toHaveText(['ann@example.com']);
		await expect(page).toHaveURL(/wps_paged=2/);
		await expect(page).toHaveURL(/wps_filter%5Btemplate%5D=welcome/);
		await expect(page.getByRole('link', { name: 'Previous page' })).toBeFocused();
	});

	test('a search with no match says so', async ({ page }) => {
		await page.getByRole('searchbox', { name: 'Search' }).fill('nobody');

		await expect(page.getByRole('status')).toHaveText('0 items');
		await expect(page.locator('.wps-table-results tbody')).toContainText('No items match your search.');
	});

	test('the table passes an axe check', async ({ page }) => {
		const results = await new AxeBuilder({ page }).include('.wps-table').analyze();

		expect(results.violations).toEqual([]);
	});
});

test.describe('without JavaScript', () => {
	test.use({ javaScriptEnabled: false });

	test('the search form reloads the page narrowed and keeps its arguments', async ({ page }) => {
		await login(page);
		await page.goto(LOG_URL);

		await page.getByRole('searchbox', { name: 'Search' }).fill('welcome');
		await page.getByRole('combobox', { name: 'Template' }).selectOption('welcome');
		await page.getByRole('button', { name: 'Filter' }).click();

		await expect(page).toHaveURL(/page=wp_settings_harness/);
		await expect(page).toHaveURL(/tab=log/);
		await expect(page.getByRole('status')).toHaveText('3 items');
		await expect(recipients(page)).toHaveText(['eve@example.com', 'cy@example.com']);

		// Keyboard, since Chromium with scripts off hit-tests nothing after a form submission.
		await page.getByRole('link', { name: 'Next page' }).press('Enter');

		await expect(recipients(page)).toHaveText(['ann@example.com']);
	});
});
