import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

test('the customer sees that the backup can be read, and chooses when an update comes', async ({
	page,
}, info) => {
	const at = info.project.name;
	await signIn(page);
	await page.goto('/hq/care');
	await expect(page.getByText('It works', { exact: true })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'care', at);
	await page.getByLabel('When may an update come?').selectOption('22');
	await expect(page.getByLabel('When may an update come?')).toHaveValue('22');
	await page.getByRole('button', { name: 'Wait two weeks' }).click();
	await expect(page.getByText(/Updates wait until/)).toBeVisible();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Let them come again' }).click();
	await expect(page.getByRole('button', { name: 'Wait two weeks' })).toBeVisible();
});

test('farms and our own team never stand in one installation', async ({ page }) => {
	await signIn(page);
	await page.goto('/hq/customers');
	await expect(page.getByRole('heading', { level: 1 })).not.toHaveText('Customers');
});

// The place of our own team is a second installation, with its own database.
test.describe('Platform HQ', () => {
	test.use({ baseURL: process.env.HQ_URL ?? 'http://127.0.0.1:8011' });
	const into = /\/hq\/customers$/;

	test('who needs us stands on top, and nothing about farmers', async ({ page }, info) => {
		const at = info.project.name;
		await signIn(page, undefined, into);
		await expect(page.getByRole('list', { name: 'Customers' }).getByRole('listitem').first()).toContainText(
			'The backup lies only on the same server.',
		);
		await expectEasyPage(page);
		await picture(page, 'customers', at);
		await page.getByRole('link', { name: /Limpopo Fruit Programme/ }).click();
		await expect(page.getByText('The last backup is 2 days old.')).toBeVisible();
		await expectEasyPage(page);
		await picture(page, 'customer', at);
	});

	test('a new customer is three steps', async ({ page }, info) => {
		const at = info.project.name;
		await signIn(page, undefined, into);
		await page.getByRole('button', { name: 'New customer' }).click();
		await page.getByLabel('Name').fill(`Hope Gardens ${at}`);
		await page.getByLabel('Web address').fill('not an address');
		await page.getByRole('button', { name: 'Add, and show how to install' }).click();
		await expect(page.getByText('Write the web address, like farm.example.com.')).toBeVisible();
		await expectEasyPage(page);
		await picture(page, 'customer-new', at);
		await page.getByLabel('Web address').fill(`hope-${at.replace(' ', '-')}-${info.retry}.example.com`);
		await page.getByRole('button', { name: 'Add, and show how to install' }).click();
		await expect(page.getByRole('region', { name: 'Install' })).toContainText('curl -fsS');
		await expectEasyPage(page);
		await picture(page, 'customer-install', at);
		await page.getByRole('button', { name: 'The customer leaves' }).click();
		await page.getByRole('button', { name: 'Yes, no more updates' }).click();
		await expect(page.getByText('This customer left.')).toBeVisible();
	});

	test('a release goes from the test platform to everybody, step by step', async ({ page }, info) => {
		const at = info.project.name;
		await signIn(page, undefined, into);
		await page.goto('/hq/releases');
		await expect(page.getByRole('listitem', { name: '0.22.0' })).toContainText(
			'It runs well with all who have it.',
		);
		await expectEasyPage(page);
		await picture(page, 'releases', at);
		await page.getByRole('button', { name: 'Bring a signed release' }).click();
		await page
			.getByLabel('File')
			.setInputFiles({ name: 'release.json', mimeType: 'application/json', buffer: Buffer.from('{"a":1}') });
		await page.getByRole('button', { name: 'Look at it' }).click();
		await expect(page.getByText('This is no release.')).toBeVisible();
		await expectEasyPage(page);
		await page.getByRole('button', { name: 'Close' }).click();
		await page.getByRole('button', { name: /Who may sign/ }).click();
		await expectEasyPage(page);
		await picture(page, 'signers', at);
	});
});
