import { expect, test } from '@playwright/test';
import { expectEasyPage, owner, picture, signIn } from './help';

test('signing in is easy, and a mistake is explained', async ({ page }, info) => {
	await page.goto('/sign-in?with=email');
	await expectEasyPage(page);
	await picture(page, 'sign-in-email', info.project.name);
	await page.getByLabel('Email').fill(owner.email);
	await page.getByLabel('Password', { exact: true }).fill('wrong');
	await page.getByRole('button', { name: 'Sign in' }).click();
	await expect(page.getByRole('alert')).toHaveText('The email or the password is not right.');
	await expect(page.getByLabel('Password', { exact: true })).toHaveValue('');
	await expectEasyPage(page);
	await page.getByLabel('Password', { exact: true }).fill(owner.password);
	await page.keyboard.press('Enter');
	await expect(page).toHaveURL(/\/hq$/);
});

test('every page is easy on this device', async ({ page }, info) => {
	const problems: string[] = [];
	page.on('console', (message) => message.type() === 'error' && problems.push(message.text()));
	page.on('pageerror', (error) => problems.push(error.message));
	await signIn(page);
	for (const [name, url] of [
		['overview', '/hq'],
		['modules', '/hq/modules'],
		['integrations', '/hq/integrations'],
		['health', '/hq/health'],
		['bad-days', '/hq/bad-days'],
		['history', '/hq/history'],
		['languages', '/hq/languages'],
		['translate', '/hq/languages/zu/farmer'],
		['brand', '/hq/brand'],
		['look', '/hq/look?language=zu'],
		['demo-requests', '/hq/demo-requests'],
		['people', '/hq/people'],
		['areas', '/hq/areas'],
		['roles', '/hq/roles'],
		['me', '/me'],
	] as const) {
		await page.goto(url);
		await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
		await expectEasyPage(page);
		await picture(page, name, info.project.name);
	}
	expect(problems).toEqual([]);
});

test('a module is switched off and on, and its data is safe', async ({ page }, info) => {
	await signIn(page);
	await page.goto('/hq/modules');
	const history = page.getByRole('switch', { name: 'Change history' });
	await expect(history).toBeChecked();
	await history.click();
	await expect(page.getByRole('dialog')).toContainText('All its data stays');
	await expectEasyPage(page);
	await picture(page, 'module-question', info.project.name);
	await page.getByRole('button', { name: 'Switch off' }).click();
	await expect(history).not.toBeChecked();
	await expect(page.getByText('Its data is safe')).toBeVisible();
	await history.click();
	await expect(history).toBeChecked();
	await page.goto('/hq/history');
	await expect(page.getByText('switched on Change history').first()).toBeVisible();
});

test('the keys panel works with the keyboard and explains what is missing', async ({ page }, info) => {
	await signIn(page);
	await page.goto('/hq/integrations');
	await page.getByRole('button', { name: 'Connect WhatsApp' }).press('Enter');
	await page.getByRole('button', { name: 'Save and test' }).click();
	await expect(page.getByText('Write the Access token.')).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'keys', info.project.name);
	await page.keyboard.press('Escape');
	await expect(page.getByRole('dialog')).toBeHidden();
});

test('a wrong address gets a kind page', async ({ page }, info) => {
	await page.goto('/nowhere');
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('This page is not here');
	await expectEasyPage(page);
	await picture(page, 'problem', info.project.name);
});

test('a person records a voice, and hears it', async ({ page, context }, info) => {
	// The devices share one server, so each one works on its own text.
	const [word, other] =
		{ computer: ['Yes', 'Paid'], tablet: ['No', 'Waiting'], 'small phone': ['Back', 'Weigh'] }[
			info.project.name
		] ?? [];
	await context.grantPermissions(['microphone']);
	await signIn(page);
	await page.goto('/hq/languages/zu/farmer');
	await page.getByRole('button', { name: `Record: ${word}`, exact: true }).click();
	await page.waitForTimeout(700);
	await page.getByRole('button', { name: `Stop recording: ${word}`, exact: true }).click();
	await expect(page.getByRole('button', { name: `Hear: ${word}`, exact: true })).toBeVisible();
	await page.getByRole('button', { name: `This is right: ${other}`, exact: true }).click();
	await expect(page.getByText('Checked').first()).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'recorded', info.project.name);
	const sound = page.waitForResponse((answer) => answer.url().includes('/voice/'));
	await page.getByRole('button', { name: `Hear: ${word}`, exact: true }).click();
	expect((await sound).headers()['content-type']).toMatch(/^audio\//);
	await page.getByRole('button', { name: `Erase the recording: ${word}`, exact: true }).click();
	await expect(page.getByRole('button', { name: `Record: ${word}`, exact: true })).toBeVisible();
});
