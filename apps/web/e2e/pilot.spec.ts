import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

test('the pilot says how it goes, and that its numbers are invented', async ({ page }, info) => {
	await signIn(page, 'national-executive@example.com', /\/home$/);
	await page.goto('/hq/pilot');
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Week 5 of 6');
	await expect(page.getByText('This is an example. All numbers of it are invented.')).toBeVisible();
	await expect(page.getByRole('heading', { name: 'The numbers say: repair first' })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'pilot', info.project.name);
	// The words of a person are there, and never the name.
	await expect(page.getByText('Behind the hill nothing is sent until the evening.')).toBeVisible();
	await page.getByRole('button', { name: 'Decide' }).click();
	await expect(page.getByText('Choose one.')).toBeVisible();
});

test('a ward manager goes through the start list', async ({ page }) => {
	await signIn(page, 'ward-manager@example.com', /\/home$/);
	await page.goto('/hq/pilot');
	await expect(page.getByRole('list', { name: 'Wards' }).getByRole('listitem').first()).toContainText(
		'Ward 12',
	);
	await expect(page.getByText('Ward 31')).toHaveCount(0);
	const step = page.getByRole('button', { name: 'Paper lies ready, Ward 12' });
	await expect(step).toHaveAttribute('aria-pressed', 'true');
	await step.click();
	await expect(step).toHaveAttribute('aria-pressed', 'false');
	await step.click();
	await expect(step).toHaveAttribute('aria-pressed', 'true');
});

test('a farmer says with two touches how the week was', async ({ page }, info) => {
	test.skip(info.project.name === 'computer', 'A farmer has a phone');
	await signIn(page, 'farmer@example.com', /\/home$/);
	await page.goto('/my/week');
	const again = page.getByText('Thank you. We read it, and we repair it.');
	// On the tablet the answer is there already. One answer in a week is enough.
	if (info.project.name === 'small phone') {
		await expectEasyPage(page);
		await picture(page, 'week', info.project.name);
		await page.getByRole('button', { name: 'Hard', exact: true }).click();
		await page.getByRole('button', { name: 'No network' }).click();
		await expectEasyPage(page);
		await picture(page, 'week-what', info.project.name);
		await page.getByRole('button', { name: 'Send' }).click();
	}
	await expect(again).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'week-thanks', info.project.name);
});

test('somebody who works here answers too, in words', async ({ page }, info) => {
	const who = { computer: 'driver', tablet: 'trainer', 'small phone': 'ward-manager' }[info.project.name];
	await signIn(page, 'ward-manager@example.com', /\/home$/);
	test.skip(who !== 'ward-manager', 'One person answers once');
	await page.getByRole('link', { name: 'How was this week?' }).click();
	await expect(page.getByRole('heading', { name: 'How was this week?' })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'week', info.project.name);
	await page.getByRole('button', { name: 'Not too hard' }).click();
	await page.getByRole('button', { name: 'The weighing' }).click();
	await page.getByLabel('In your words, if you like').fill('The scale stands in the sun.');
	await expectEasyPage(page);
	await picture(page, 'week-what', info.project.name);
	await page.getByRole('button', { name: 'Send' }).click();
	await expect(page.getByText('Thank you. We read it, and we repair it.')).toBeVisible();
});

test('a guide for each kind of work, on one sheet', async ({ page }, info) => {
	await signIn(page, 'field-officer@example.com', /\/home$/);
	await page.getByRole('link', { name: 'My guide' }).click();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Field officer');
	await expect(page.getByRole('list', { name: 'Steps' }).getByRole('listitem')).toHaveCount(6);
	await expectEasyPage(page);
	await picture(page, 'guide', info.project.name);
	await page.getByLabel('Whose page?').selectOption('day');
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('The first day with a team');
	await expectEasyPage(page);
	await picture(page, 'guide-day', info.project.name);
});

test('the owner signs what no program can see', async ({ page }, info) => {
	await signIn(page);
	await page.goto('/hq/start?step=list');
	await expectEasyPage(page);
	await picture(page, 'ready', info.project.name);
	await page.getByRole('button', { name: 'It is done: A bad day, practised' }).click();
	await page.getByLabel('Who did it, and when?').fill(`The team of ${info.project.name}, on Monday`);
	await page.getByRole('button', { name: 'Sign it' }).click();
	await expect(page.getByText(`The team of ${info.project.name}, on Monday. Signed by Asha`)).toBeVisible();
	await page.getByRole('button', { name: 'Do it again: A bad day, practised' }).click();
	await expect(page.getByRole('button', { name: 'It is done: A bad day, practised' })).toBeVisible();
});
