import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

test('a ward manager sees the day on one page and sends somebody', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'ward-manager@example.com', /home/);
	await expectEasyPage(page);
	await shot('home-today');
	await page.getByRole('link', { name: /^Today/ }).click();
	await expect(page.getByRole('heading', { name: 'Ward 12', level: 1 })).toBeVisible();
	await expect(page.getByText(/things wait\. First:/)).toBeVisible();
	await expect(page.getByRole('heading', { name: 'Whom to visit next' })).toBeVisible();
	await expectEasyPage(page);
	await shot('ward');

	await page
		.getByRole('button', { name: /^Send somebody to/ })
		.first()
		.click();
	await page.getByRole('button', { name: 'Give the job' }).click();
	await expect(page.getByText('Choose who does it.')).toBeVisible();
	await page.getByRole('button', { name: /Ntombi/ }).click();
	await expectEasyPage(page);
	await shot('job-send');
	await page.getByRole('button', { name: 'Give the job' }).click();
	await expect(page.getByText('Ntombi has a new job.')).toBeVisible();
	await expect(page.getByText('Ntombi goes').first()).toBeVisible();

	await page.getByRole('link', { name: 'Map' }).click();
	await expect(page.getByText(/North is up/)).toBeVisible();
	await expectEasyPage(page);
});

test('somebody gives a job with words, and it gets done', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const words = `Fix the pump ${info.project.name}`;
	await signIn(page, 'ward-manager@example.com', /home/);
	await page.goto('/hq/jobs');
	await expect(page.getByText(/is late\. Start there/)).toBeVisible();
	await expectEasyPage(page);
	await shot('jobs');
	await page.getByRole('button', { name: 'New job' }).click();
	await page.getByLabel('Which farmer?').fill('gogo');
	await expect(page.getByRole('button', { name: 'Gogo Maseko' })).toBeVisible();
	await page.getByRole('button', { name: 'Repair' }).click();
	await page.getByRole('button', { name: /Naledi/ }).click();
	await page.getByRole('button', { name: 'Give the job' }).click();
	await expect(page.getByText('Write what should be done.')).toBeVisible();
	await page.getByLabel('What should be done?').fill(words);
	await page.getByRole('button', { name: 'Tomorrow' }).click();
	await expectEasyPage(page);
	await shot('job-new');
	await page.getByRole('button', { name: 'Give the job' }).click();
	await expect(page.getByText('Naledi has a new job.')).toBeVisible();
	const row = page.getByRole('listitem').filter({ hasText: words });
	await row.getByRole('button', { name: 'Done' }).click();
	await page.getByLabel(/How did it go/).fill('It works again');
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'It is done' }).click();
	await expect(page.getByText('Done. Thank you.')).toBeVisible();
	await page.getByRole('link', { name: 'Done', exact: true }).click();
	await expect(row.getByText('“It works again”')).toBeVisible();
	await expectEasyPage(page);
});

test('a field officer writes a visit on the website', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'second-officer@example.com', /home/);
	await page.goto('/hq/farmers?search=Zanele');
	await page.getByRole('link', { name: /Zanele Khumalo/ }).click();
	await page.getByRole('button', { name: 'I was there' }).click();
	await page.getByRole('button', { name: 'Needs help' }).click();
	await page.getByRole('button', { name: 'Save the visit' }).click();
	await expect(page.getByText('Write what is wrong, in a few words.')).toBeVisible();
	await page.getByLabel('What is wrong?').fill('The maize is dry');
	await page.getByRole('button', { name: 'Water' }).click();
	await page.getByRole('button', { name: 'In a week' }).click();
	await expectEasyPage(page);
	await shot('visit-form');
	await page.getByRole('button', { name: 'Save the visit' }).click();
	await expect(page.getByText('“The maize is dry”').first()).toBeVisible();
	await expectEasyPage(page);
	await page.goto('/hq/visits');
	await expect(page.getByText('The last one was at Zanele Khumalo, by Ntombi.')).toBeVisible();
	await expectEasyPage(page);
	await shot('visits');
});

test('a regional manager sees which ward needs help, and why', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'regional-manager@example.com', /home/);
	await page.goto('/hq/wards');
	await expect(page.getByText(/need(s)? help\./).first()).toBeVisible();
	await expect(page.getByText('Visited in 30 days:', { exact: false }).first()).toBeVisible();
	await expectEasyPage(page);
	await shot('wards');
	await page.getByRole('button', { name: /^Ward 11/ }).click();
	await expect(page.getByRole('link', { name: 'Open Ward 11' })).toBeVisible();
	if (info.project.name === 'small phone')
		await page.getByLabel('What do you want to compare?').last().selectOption('Visited in 30 days');
	else await page.getByRole('button', { name: 'Visited in 30 days' }).click();
	await expect(page).toHaveURL(/by=visits/);
	await expect(page.getByRole('button', { name: /^Ward 11.*87%/ })).toBeVisible();
	await expectEasyPage(page);
	await shot('wards-visits');

	await page.getByRole('button', { name: /^Ward 31/ }).click();
	await page.getByRole('link', { name: 'Open Ward 31' }).click();
	await page.getByRole('link', { name: 'Map' }).click();
	await page
		.getByRole('button', { name: /Needs help/ })
		.first()
		.click();
	await expect(page.getByText('Bafana of Ward 31')).toBeVisible();
	await expectEasyPage(page);
	await shot('ward-map');
});

test('who may not see farmers gets numbers and no names', async ({ page }, info) => {
	await signIn(page, 'national-executive@example.com', /home/);
	await page.goto('/hq/wards');
	await page.getByRole('button', { name: /^Ward 12/ }).click();
	await page.getByRole('link', { name: 'Open Ward 12' }).click();
	await expect(page.getByRole('heading', { name: 'How the ward does' })).toBeVisible();
	await expect(page.getByText('Maseko')).toHaveCount(0);
	await expectEasyPage(page);
	await picture(page, 'ward-numbers', info.project.name);
});
