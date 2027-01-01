import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

test('a nursery worker does the jobs of the day', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'nursery-worker@example.com', /home/);
	await page.goto('/hq/nursery');
	await expect(page.getByRole('heading', { name: 'River nursery' })).toBeVisible();
	await expectEasyPage(page);
	await shot('nursery-today');
	const jobs = page.getByRole('list', { name: 'Jobs of today' });
	const before = await jobs.getByRole('listitem').count();
	const water = jobs.getByRole('button', { name: /^Done: Water/ });
	if ((await water.count()) > 0) {
		await water.first().click();
		await expect(page.getByText('Water is written down')).toBeVisible();
		await expect(jobs.getByRole('listitem')).toHaveCount(before - 1);
	}

	const sow = jobs.getByRole('button', { name: /^Sow: Sow 20 trays of cabbage/ });
	if ((await sow.count()) > 0) {
		await sow.click();
		await page.getByRole('button', { name: 'Warm room' }).click();
		await expect(page.getByText(/4 000 seeds\./)).toBeVisible();
		await expectEasyPage(page);
		await shot('nursery-sow');
		await page.getByRole('button', { name: 'Save' }).click();
		await expect(page.getByText('Sown. Now put the label on the trays')).toBeVisible();
	}

	await page.goto('/hq/nursery/batches');
	await expectEasyPage(page);
	await shot('nursery-batches');
	await page.getByRole('link', { name: /Avocado/ }).click();
	await expect(page.getByRole('heading', { name: 'Avocado, 400 bags' })).toBeVisible();
	await expectEasyPage(page);
	await shot('nursery-tree');
	await page.getByRole('button', { name: 'Plants are gone' }).click();
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Write how many plants.')).toBeVisible();
	await page.getByRole('textbox', { name: 'Plants' }).fill('2');
	await page.getByRole('button', { name: 'Cold' }).click();
	await expectEasyPage(page);
	await shot('nursery-lose');
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('2 plants gone: cold').first()).toBeVisible();
	await page.getByRole('link', { name: 'Labels' }).click();
	await expect(page.getByRole('heading', { name: 'Labels for the trays' })).toBeVisible();
	await expectEasyPage(page);
	await shot('nursery-label');
});

test('a manager turns what the wards need into sowings', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'nursery-manager@example.com', /home/);
	await page.goto('/hq/nursery/plan');
	await expect(page.getByRole('heading', { name: 'Put this in the plan' })).toBeVisible();
	await expectEasyPage(page);
	await shot('nursery-plan');
	await page.getByRole('button', { name: 'A ward needs plants' }).click();
	await page.getByRole('combobox', { name: /^Ward/ }).selectOption({ index: 0 });
	await page.getByRole('button', { name: 'Tomato', exact: true }).click();
	await page.getByLabel('How many plants?').fill('1500');
	await expectEasyPage(page);
	await shot('nursery-need');
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Saved. Look what must be sown')).toBeVisible();
	await page
		.getByRole('button', { name: /^Add \d+ trays of/ })
		.first()
		.click();
	await expect(page.getByText('In the plan. The nursery sees it on that day')).toBeVisible();

	await page.goto('/hq/nursery/seed');
	await expectEasyPage(page);
	await shot('nursery-seed');
	await page.goto('/hq/nursery/stock');
	await expectEasyPage(page);
});

test('only a second person lets plants leave, and a farmer checks the label', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'seedling-quality-officer@example.com', /home/);
	await page.goto('/hq/nursery/check');
	await expect(page.getByRole('heading', { name: 'Check plants' })).toBeVisible();
	await expectEasyPage(page);
	await shot('nursery-check');
	const cards = page.getByRole('listitem').filter({ has: page.getByRole('heading', { level: 2 }) });
	const before = await cards.count();
	if (before > 0) {
		const card = cards.first();
		for (const one of ['Roots', 'Leaves', 'No insects', 'Size', 'Strong'])
			await card.getByRole('button', { name: `${one}: good` }).click();
		await shot('nursery-check-good');
		await expectEasyPage(page);
		// Another device may have let the other batch go. Each one takes the first that waits.
		await card.getByRole('button', { name: 'They may leave' }).click();
		await expect(page.getByText('These plants may leave now')).toBeVisible();
		await expect(cards).toHaveCount(before - 1);
	}

	await page.goto('/hq/nursery/batches?show=ready');
	await page
		.getByRole('link', { name: /May leave/ })
		.first()
		.click();
	const code = (
		await page
			.getByText(/^B-[2-9A-Z]{4}-[2-9A-Z]{4}$/)
			.first()
			.innerText()
	).trim();
	await expectEasyPage(page);
	await shot('nursery-batch');
	await page.goto(`/plants/${code.toLowerCase()}`);
	await expect(page.getByRole('heading', { name: 'Checked and strong' })).toBeVisible();
	await expectEasyPage(page);
	await shot('nursery-plants');
});

test('the nation sees who can help whom', async ({ page }, info) => {
	await signIn(page, 'group-ceo@example.com', /home/);
	await page.goto('/hq/nursery/stock');
	await page.getByRole('button', { name: /Spinach/ }).click();
	await expect(page.getByRole('heading', { name: 'Who can help' })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'nursery-stock', info.project.name);
});
