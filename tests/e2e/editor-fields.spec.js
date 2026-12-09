// @ts-check
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { execFileSync } = require('node:child_process');

/**
 * The harness's `wps_ticket` editor fields in the real block editor.
 *
 * Only the real editor proves the row reads as core's own, that a refused publish reaches the
 * field as a red state, and that core still defines the color token that state reads.
 */

function wp(...args) {
	return execFileSync('ddev', ['exec', '--dir', '/var/www/html/.local/wp', 'wp', ...args], { stdio: 'pipe' })
		.toString()
		.trim()
		.split('\n')
		.pop()
		.trim();
}

let postId;

test.beforeEach(async ({ page }) => {
	postId = wp('post', 'create', '--post_type=wps_ticket', '--post_title=E2E ticket', '--post_status=draft', '--porcelain');

	await page.goto('/wp-login.php');
	await page.fill('#user_login', 'admin');
	await page.fill('#user_pass', 'admin');
	await page.click('#wp-submit');
	await page.waitForURL(/wp-admin/);

	await page.goto(`/wp-admin/post.php?post=${postId}&action=edit`);
	await page.waitForFunction(() => window.wp && window.wp.data && window.wp.data.select('core/editor').getCurrentPostId());
	await page.evaluate(() => {
		window.wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
		window.wp.data.dispatch('core/preferences').set('core', 'isPublishSidebarEnabled', true);
	});
	const guide = page.getByRole('dialog', { name: /welcome/i });
	if (await guide.isVisible()) {
		await page.keyboard.press('Escape');
	}
});

test.afterEach(() => {
	wp('post', 'delete', String(postId), '--force');
});

const sidebar = (page) => page.locator('.editor-sidebar');

test("the summary row reads as core's Status row and opens its choices in a popover", async ({ page }) => {
	const section = sidebar(page).locator('.wp-settings-editor-field-row');
	const status = sidebar(page).locator('.dataforms-layouts-panel__field-trigger').filter({ hasText: /^Status/ }).first();

	await expect(section).toBeVisible();
	await expect(section.locator('.dataforms-layouts-panel__field-label')).toHaveText('Section');
	await expect(section.locator('.dataforms-layouts-panel__field-control')).toHaveText('None');

	// Same look as Status: a rename of core's row classes would leave ours unstyled, and this catches it.
	const look = (locator) =>
		locator.evaluate((trigger) => {
			const label = getComputedStyle(trigger.querySelector('.dataforms-layouts-panel__field-label'));
			const control = getComputedStyle(trigger.querySelector('.dataforms-layouts-panel__field-control'));
			return { label: label.color + ' ' + label.width, control: control.color + ' ' + control.fontWeight };
		});
	expect(await look(section.locator('.dataforms-layouts-panel__field-trigger'))).toEqual(await look(status));

	await section.getByRole('button', { name: 'Edit Section' }).click();
	const popover = page.locator('.wp-settings-editor-field__popover');
	await expect(popover.getByRole('radio', { name: 'Hardware' })).toBeVisible();

	const axe = await new AxeBuilder({ page }).include('.wp-settings-editor-field-row').include('.wp-settings-editor-field__popover').analyze();
	expect(axe.violations).toEqual([]);

	await popover.getByRole('radio', { name: 'Hardware' }).check();
	await expect(section.locator('.dataforms-layouts-panel__field-control')).toHaveText('Hardware');

	const terms = await page.evaluate(() => window.wp.data.select('core/editor').getEditedPostAttribute('wps_section'));
	expect(terms).toHaveLength(1);
});

test("core's checklist panel for the single-term taxonomy is removed", async ({ page }) => {
	await expect
		.poll(() => page.evaluate(() => window.wp.data.select('core/editor').isEditorPanelRemoved('taxonomy-panel-wps_section')))
		.toBe(true);
});

test('the panel fields share one document panel', async ({ page }) => {
	const panel = page.locator('.components-panel__body').filter({ hasText: 'Ticket details' });
	await expect(panel).toHaveCount(1);
	if ((await panel.getAttribute('class')).indexOf('is-opened') === -1) {
		await panel.getByRole('button', { name: 'Ticket details' }).click();
	}
	await expect(panel.getByLabel('Priority (Required)')).toBeVisible();
	await expect(panel.getByLabel('Reference')).toBeVisible();
	await expect(panel.getByRole('checkbox', { name: 'Urgent' })).toBeVisible();
	await expect(panel.getByRole('group', { name: 'Cover image' })).toBeVisible();
});

test('a refused publish shows the red state and the pre-publish control until filled', async ({ page }) => {
	// The pre-publish panel carries the control before anything is refused, and nothing is red yet.
	await page.getByRole('button', { name: 'Publish', exact: true }).first().click();
	const prepublish = page.locator('.editor-post-publish-panel');
	const section = prepublish.locator('.wp-settings-editor-field-prepublish').filter({ hasText: 'Section' });
	await expect(section).toBeVisible();
	await expect(page.locator('.wp-settings-editor-field__indicator')).toHaveCount(0);

	await prepublish.getByRole('button', { name: 'Publish', exact: true }).click();

	const indicator = section.locator('.wp-settings-editor-field__indicator.is-invalid');
	await expect(indicator).toHaveText('Section is required to publish.');
	await expect(indicator.locator('svg')).toBeVisible();
	await expect(section.getByRole('combobox')).toHaveAttribute('aria-invalid', 'true');

	// Core's error token must still exist: a rename leaves the fallback red but should be caught here.
	const colors = await indicator.evaluate((node) => ({
		token: getComputedStyle(node).getPropertyValue('--wpds-color-foreground-content-error-weak').trim(),
		color: getComputedStyle(node).color,
	}));
	expect(colors.token, 'core defines --wpds-color-foreground-content-error-weak').not.toBe('');
	expect(colors.color).toBe('rgb(204, 24, 24)');

	const axe = await new AxeBuilder({ page }).include('.editor-post-publish-panel').analyze();
	expect(axe.violations).toEqual([]);

	// Status reads what the server kept, not the refused publish.
	await expect.poll(() => page.evaluate(() => window.wp.data.select('core/editor').getEditedPostAttribute('status'))).toBe('draft');

	await section.getByRole('combobox').selectOption({ label: 'Hardware' });
	await expect(section.locator('.wp-settings-editor-field__indicator')).toHaveCount(0);

	const priority = prepublish.locator('.wp-settings-editor-field-prepublish').filter({ hasText: 'Priority' });
	await priority.getByRole('combobox').selectOption({ label: 'High' });
	await prepublish.getByRole('button', { name: 'Publish', exact: true }).click();

	await expect.poll(() => wp('post', 'get', String(postId), '--field=post_status')).toBe('publish');
	expect(wp('post', 'term', 'list', String(postId), 'wps_section', '--field=name')).toBe('Hardware');
});

test('a refused summary field shows red in its row', async ({ page }) => {
	await page.evaluate(() => window.wp.data.dispatch('core/editor').editPost({ status: 'publish' }));
	await page.evaluate(() => window.wp.data.dispatch('core/editor').savePost().catch(() => {}));

	const control = page.locator('.editor-sidebar .wp-settings-editor-field-row .dataforms-layouts-panel__field-control');
	await expect(control.locator('.wp-settings-editor-field__indicator.is-invalid svg')).toBeVisible();
	await expect(control.locator('.wp-settings-editor-field__indicator')).toHaveCSS('color', 'rgb(204, 24, 24)');
});
