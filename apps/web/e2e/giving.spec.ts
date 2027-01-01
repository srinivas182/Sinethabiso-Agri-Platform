import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

test('a nursery manager shares out fairly and plans the car', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'nursery-manager@example.com', /home/);
	await page.goto('/hq/giving');
	await page.getByRole('button', { name: /^Spinach/ }).click();
	await expect(page.getByRole('heading', { name: 'Spinach', level: 2 })).toBeVisible();
	await expectEasyPage(page);
	await shot('giving-share');
	// Three devices walk over the same data. Who comes later finds it shared, takes it back and shares again.
	const back = page.getByRole('button', { name: /^Take .* back$/ });
	if ((await back.count()) > 0) {
		await back.click();
		await expect(page.getByText('Taken back. The wishes wait again')).toBeVisible();
	}
	await page.getByRole('button', { name: /^Share out [\d ]+ plants/ }).click();
	await expect(page.getByText(/^Shared with \d+ farmers?\. Now plan the car/)).toBeVisible();

	await page.goto('/hq/giving/trips');
	const places = page.getByRole('button', { name: /farmers?/ });
	await places.first().click();
	await page.getByLabel('Where do they come?').fill('School hall');
	await page.getByLabel('Time').fill('10:15');
	await expectEasyPage(page);
	await shot('giving-cars');
	await page.getByRole('button', { name: 'Give it to the driver' }).click();
	await expect(page.getByText('The driver has it on his phone')).toBeVisible();
	await expect(page.getByRole('heading', { name: 'School hall' })).toBeVisible();
	await expectEasyPage(page);
	await shot('giving-new-trip');
	await page.getByRole('button', { name: 'This car does not go' }).click();
	await expect(page.getByText('The car stays here. Everything waits for the next one')).toBeVisible();

	await page
		.getByRole('link', { name: /Clinic road|Sello: Ward 12/ })
		.last()
		.click();
	await expect(page.getByText(/Fetched by/).first()).toBeVisible();
	await expectEasyPage(page);
	await shot('giving-trip');
});

test('a ward manager asks the nursery, and everybody sees what came', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'ward-manager@example.com', /home/);
	await page.goto('/hq/giving/wishes');
	await expect(page.getByRole('heading', { name: 'Wishes of Ward 12' })).toBeVisible();
	await expectEasyPage(page);
	await shot('giving-wishes');
	const ask = page.getByRole('button', { name: /^Ask the nursery for/ });
	if ((await ask.count()) > 0) {
		const before = await ask.count();
		await ask.first().click();
		await expect(page.getByText('The nursery knows it now')).toBeVisible();
		await expect(ask).toHaveCount(before - 1);
	}
	await page.goto('/hq/farmers');
	await page.goto('/hq/giving/numbers');
	await expect(page.getByRole('heading', { name: 'What came to farmers' })).toBeVisible();
	await expectEasyPage(page);
});

test('a field officer writes a wish and sees what became of the plants', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'field-officer@example.com', /home/);
	await page.goto('/hq/farmers');
	await page
		.getByRole('link', { name: /Gogo Maseko/ })
		.first()
		.click();
	await page.getByRole('link', { name: /Waits for plants|Write down a wish|on the way/ }).click();
	await expect(page.getByRole('heading', { name: 'Plants for Gogo Maseko' })).toBeVisible();
	await page.getByRole('button', { name: 'Write down a wish' }).click();
	await page.getByRole('button', { name: 'Onion', exact: true }).click();
	await page.getByLabel('How many?').fill('90');
	await expectEasyPage(page);
	await shot('giving-wish');
	await page.getByRole('button', { name: 'Save the wish' }).click();
	await expect(page.getByText('The wish is written down')).toBeVisible();
	await expectEasyPage(page);
	await shot('giving-farm');
});

test('a farmer sees what comes, says that it stands in the field, and wishes for more', async ({
	page,
}, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'farmer@example.com', /home/);
	await page.getByRole('link', { name: 'My plants' }).click();
	await expect(page.getByText('Show your card. Your number is')).toBeVisible();
	await expect(page.getByText('150', { exact: true })).toBeVisible();
	await expectEasyPage(page);
	await shot('giving-mine');
	await page.getByRole('button', { name: 'I want plants' }).click();
	await expectEasyPage(page);
	await shot('giving-which');
	await page.getByRole('button', { name: 'Cabbage' }).click();
	await expectEasyPage(page);
	await shot('giving-many');
	await page.getByRole('button', { name: '100', exact: true }).click();
	await expect(page.getByText('100 Cabbage')).toBeVisible();
});

test('a batch is followed to every farm without names for the top', async ({ page }, info) => {
	await signIn(page, 'group-ceo@example.com', /home/);
	await page.goto('/hq/giving/numbers');
	await expect(page.getByRole('link', { name: /KwaZulu-Natal/ })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'giving-numbers', info.project.name);
	await page.goto('/hq/nursery/batches');
	await page.getByRole('combobox', { name: /^Nursery/ }).selectOption('River nursery');
	await expect(page.getByRole('link', { name: /Avocado/ })).toBeVisible();
	await page.getByRole('button', { name: 'May leave' }).click();
	await page
		.getByRole('link', { name: /Spinach.*May leave/ })
		.first()
		.click();
	await page.getByRole('link', { name: 'Where did they go?' }).click();
	await expect(page.getByText('live after some weeks')).toBeVisible();
	await expect(page.getByText('Gogo Maseko')).toHaveCount(0);
	await expectEasyPage(page);
	await picture(page, 'giving-batch', info.project.name);
});
