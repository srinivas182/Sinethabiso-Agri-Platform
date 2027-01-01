import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

test('the CEO goes from the nation down to a ward, and asks why', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'group-ceo@example.com', /home|second/);
	await page.goto('/hq/today');
	await expect(page.getByRole('heading', { name: 'South Africa', level: 1 })).toBeVisible();
	await expect(page.getByRole('heading', { name: 'Will we reach the plan?' })).toBeVisible();
	await expect(page.getByText(/still comes/).first()).toBeVisible();
	await expectEasyPage(page);
	await shot('nation');
	await page.getByRole('button', { name: /^Limpopo/ }).click();
	await page.getByRole('button', { name: 'Ask Tshepo' }).click();
	const words = page.getByLabel('What do you want to know?');
	await expect(words).toHaveValue(/Why\?$/);
	await expectEasyPage(page);
	await shot('ask');
	await words.fill(`Why are so few farms visited? ${info.project.name}`);
	await page.getByRole('button', { name: 'Send the question' }).click();
	await expect(page.getByText('Tshepo has a new job.')).toBeVisible();
	await page.getByRole('link', { name: 'Open Limpopo' }).click();
	await expect(page.getByRole('heading', { name: 'Limpopo', level: 1 })).toBeVisible();
	await expectEasyPage(page);
	await page.getByRole('link', { name: 'Open Region 3' }).click();
	await page.getByRole('link', { name: /^Open Ward 30/ }).click();
	await expect(page.getByRole('heading', { name: 'How the ward does' })).toBeVisible();
	await expect(page.getByText('Amina')).toHaveCount(0);
	await expectEasyPage(page);
	await page
		.getByRole('navigation', { name: 'The areas above' })
		.getByRole('link', { name: 'South Africa' })
		.click();
	await expect(page.getByRole('heading', { name: 'South Africa', level: 1 })).toBeVisible();
});

test('a provincial manager answers a question', async ({ page, browser }, info) => {
	const words = `How many officers are ill? ${info.project.name}`;
	const ceo = await browser.newPage({ baseURL: info.project.use.baseURL });
	await signIn(ceo, 'national-executive@example.com', /home/);
	await ceo.goto('/hq/today');
	await ceo.getByRole('button', { name: /^Gauteng/ }).click();
	await ceo.getByRole('button', { name: 'Ask Lesedi' }).click();
	await ceo.getByLabel('What do you want to know?').fill(words);
	await ceo.getByRole('button', { name: 'Send the question' }).click();
	await expect(ceo.getByText('Lesedi has a new job.')).toBeVisible();

	await signIn(page, 'provincial-gauteng@example.com', /home/);
	await page.goto('/hq/jobs');
	const row = page.getByRole('listitem').filter({ hasText: words });
	await row.getByRole('button', { name: 'Answer' }).click();
	await page.getByRole('button', { name: 'Send the answer' }).click();
	await expect(page.getByText('Write the answer.')).toBeVisible();
	await page.getByLabel('Your answer').fill('Only one');
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Send the answer' }).click();
	await expect(page.getByText('Done. Thank you.')).toBeVisible();
	await ceo.goto('/hq/jobs?show=done');
	await expect(ceo.getByRole('listitem').filter({ hasText: words }).getByText('“Only one”')).toBeVisible();
	await ceo.close();
});

test('the customer sets a plan and a goal, with a reason', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'national-executive@example.com', /home/);
	await page.goto('/hq/goals');
	await expect(page.getByRole('heading', { name: 'Goals and plans' })).toBeVisible();
	await expectEasyPage(page);
	await shot('goals');
	await page.getByRole('button', { name: 'New plan' }).click();
	await page.getByRole('button', { name: 'Save the plan' }).click();
	await expect(page.getByText('Choose a product.')).toBeVisible();
	await page.getByLabel('What?').selectOption('Carrot');
	await page.getByLabel('How many kg?').fill('12000');
	await expect(page.getByText('That is 12 t')).toBeVisible();
	await page.getByLabel(/Share it among the areas below/).check();
	await expectEasyPage(page);
	await shot('plan-new');
	await page.getByRole('button', { name: 'Save the plan' }).click();
	await expect(page.getByText('Carrot, 12 t')).toBeVisible();
	await page.getByRole('link', { name: 'Gauteng' }).click();
	await expect(page.getByText(/^Carrot, /)).toBeVisible();

	await page.goto('/hq/goals');
	await page.getByRole('button', { name: 'Heard a lesson: more' }).click();
	await page.getByRole('button', { name: 'Change the goals' }).click();
	await expect(page.getByText('Write why, in a few words.')).toBeVisible();
	await page.getByLabel('Why do you change it?').fill('More trainers this season');
	await expectEasyPage(page);
	await shot('goals-change');
	await page.getByRole('button', { name: 'Change the goals' }).click();
	await expect(page.getByText('“More trainers this season”').first()).toBeVisible();
	await page.getByRole('button', { name: 'Erase the plan for Carrot' }).click();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Erase', exact: true }).click();
	await expect(page.getByText('Carrot, 12 t')).toHaveCount(0);
});

test('one page to print, and a wall for the meeting', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'national-executive@example.com', /home/);
	await page.goto('/hq/today');
	await page.getByRole('link', { name: 'One page to print' }).click();
	await expect(page.getByText(/No farmer is named here/)).toBeVisible();
	await expectEasyPage(page);
	await shot('report');
	if (info.project.name === 'computer') {
		// It must fit on one sheet.
		const pdf = await page.pdf({ format: 'A4', preferCSSPageSize: true, printBackground: true });
		expect(pdf.toString('latin1').match(/\/Type\s*\/Page[^s]/g)?.length).toBe(1);
		if (process.env.SHOTS) (await import('node:fs')).writeFileSync(`${process.env.SHOTS}/report.pdf`, pdf);
	}
	await page.getByRole('link', { name: /^Back to/ }).click();
	await page.getByRole('link', { name: 'For the meeting' }).click();
	await expect(page.getByText(/News comes by itself/)).toBeVisible();
	await expectEasyPage(page);
	await shot('wall');
});
