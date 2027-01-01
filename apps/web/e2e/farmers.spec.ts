import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

const officer = 'field-officer@example.com';
/** A tiny real picture. */
const photo = {
	name: 'me.png',
	mimeType: 'image/png',
	buffer: Buffer.from(
		'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAAEklEQVR4nGP4z8CAB+GTG8HSALfKY52fTcuYAAAAAElFTkSuQmCC',
		'base64',
	),
};

test('a field officer adds a farmer, asks the four questions and gives a card', async ({
	page,
	context,
}, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const name =
		{ computer: 'Ayanda Zulu', 'small phone': 'Precious Mokoena', tablet: 'Themba Radebe' }[
			info.project.name
		] ?? 'Somebody';
	await context.grantPermissions(['geolocation']);
	await context.setGeolocation({ latitude: -28.55, longitude: 30.25 });
	await signIn(page, officer, /home/);
	await page.goto('/hq/farmers');
	await expect(page.getByText('Nomsa Dlamini')).toBeVisible();
	await expectEasyPage(page);
	await shot('farmers');

	await page.getByRole('link', { name: 'Add a farmer' }).click();
	await page.getByLabel('Name and surname').fill('Nomsa Dlamin');
	await page.getByRole('button', { name: 'Next' }).click();
	await expect(page.getByRole('heading', { name: 'Is it one of these?' })).toBeVisible();
	await expectEasyPage(page);
	await shot('farmer-double');
	await page.getByLabel('Name and surname').fill(name);
	await page.getByLabel('ID number, if the card is here').fill('8001015009088');
	await page.getByRole('button', { name: 'Next' }).click();
	await expect(page.getByText('This number has a mistake. Look at the card again.')).toBeVisible();
	await page.getByLabel('ID number, if the card is here').fill('');
	await page.getByRole('button', { name: 'Next' }).click();

	await expect(page.getByRole('heading', { name: 'What do you farm?' })).toBeVisible();
	await page.getByRole('checkbox', { name: 'Vegetables' }).check();
	await page.getByRole('checkbox', { name: 'Fish' }).check();
	await expectEasyPage(page);
	await shot('farmer-kinds');
	await page.getByRole('button', { name: 'Next' }).click();
	await page.getByRole('button', { name: 'Children: one more' }).click();
	await page.getByRole('button', { name: 'Woman' }).click();
	await expectEasyPage(page);
	await shot('farmer-home-facts');
	await page.getByRole('button', { name: 'Next' }).click();

	const ask = (words: RegExp) => page.getByRole('group', { name: words });
	await ask(/photo of you/)
		.getByRole('button', { name: 'Yes' })
		.click();
	await ask(/place of your farm/)
		.getByRole('button', { name: 'Yes' })
		.click();
	await ask(/send you messages/)
		.getByRole('button', { name: 'Yes' })
		.click();
	await ask(/people who pay/)
		.getByRole('button', { name: 'No' })
		.click();
	await expect(page.getByText('The place is found')).toBeVisible();
	await expectEasyPage(page);
	await shot('farmer-consent');
	await page.getByRole('button', { name: 'Next' }).click();
	await page.locator('input[type=file]').setInputFiles(photo);
	await expect(page.getByRole('img', { name: `Preview of ${name}` })).toBeVisible();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText(name);
	await expect(page.getByRole('link', { name: 'Show the farm on a map' })).toBeVisible();
	await expectEasyPage(page);

	// A "no" erases the photo at once.
	await expect(page.getByRole('img', { name })).toBeVisible();
	await page.getByRole('button', { name: 'Change an answer' }).click();
	await expectEasyPage(page);
	await page
		.getByRole('dialog')
		.getByRole('group', { name: /photo of you/ })
		.getByRole('button', { name: 'No' })
		.click();
	await page.getByRole('button', { name: 'Done' }).click();
	await expect(page.getByRole('img', { name })).toHaveCount(0);
	await page.getByRole('button', { name: 'Show the proof' }).click();
	await expect(page.getByText(/No, asked by Sipho/).first()).toBeVisible();

	await page.getByRole('link', { name: 'Farmer card' }).click();
	await expect(page.getByRole('heading', { name: 'Farmer card' })).toBeVisible();
	await expectEasyPage(page);
	await shot('farmer-card');
});

test('the page of a farmer shows everything that matters', async ({ page }, info) => {
	await signIn(page, officer, /home/);
	await page.goto('/hq/farmers?search=nomsa');
	await page.getByRole('link', { name: /Nomsa Dlamini/ }).click();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Nomsa Dlamini');
	await page.getByRole('button', { name: 'Add', exact: true }).click();
	await page.locator('input[type=file]').last().setInputFiles(photo);
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Save the paper' }).click();
	await expect(page.getByRole('link', { name: 'ID book or card' }).first()).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'farmer', info.project.name);
});

test('a list with mistakes is explained, and the good rows are added', async ({ page }, info) => {
	await signIn(page, 'ward-manager@example.com', /home/);
	await page.goto('/hq/farmers/list');
	await expectEasyPage(page);
	await picture(page, 'list', info.project.name);
	const mark = info.project.name.replace(' ', '');
	await page.locator('input[type=file]').setInputFiles({
		name: 'farmers.csv',
		mimeType: 'text/csv',
		buffer: Buffer.from(
			`name,phone,id number,ward\nLindiwe ${mark},0731234567,,Ward 12\nMandla ${mark},,,Ward 12\nSam,12,,Ward 12\nAnna,,,Ward 99\n`,
		),
	});
	await page.getByRole('button', { name: 'Look at the list' }).click();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('2 farmers can be added');
	await expect(page.getByText('There is no ward "Ward 99" in Ward 12.')).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'list-mistakes', info.project.name);
	await page.getByRole('button', { name: 'Add 2 farmers' }).click();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('2 farmers added', { timeout: 15_000 });
	await expectEasyPage(page);
	await picture(page, 'list-done', info.project.name);
});

test('a farmer changes her own answers', async ({ page }, info) => {
	await signIn(page, 'farmer@example.com', /home/);
	await page.getByRole('link', { name: 'My answers' }).click();
	const messages = page.getByRole('group', { name: /send you messages/ });
	await messages.getByRole('button', { name: 'No' }).click();
	await expect(messages.getByRole('button', { name: 'No' })).toHaveAttribute('aria-pressed', 'true');
	await messages.getByRole('button', { name: 'Yes' }).click();
	await expect(messages.getByRole('button', { name: 'Yes' })).toHaveAttribute('aria-pressed', 'true');
	await expectEasyPage(page);
	await picture(page, 'my-answers', info.project.name);
});
