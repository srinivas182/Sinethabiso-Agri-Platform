import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

test('a ward manager writes to farmers, and a second person says yes', async ({ page, browser }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const words = `Strong rain tonight. Bring your animals to a high place. ${info.project.name}`;
	await signIn(page, 'ward-manager@example.com', /home/);
	await page.goto('/hq/messages');
	await expect(page.getByText('Example, nothing is really sent')).toBeVisible();
	await expect(page.getByText('We buy spinach on Friday').first()).toBeVisible();
	await expectEasyPage(page);
	await shot('messages');
	await page.getByRole('link', { name: 'Write a message' }).click();
	await page.getByRole('button', { name: 'Training' }).click();
	await expect(page.getByText('Write the real word in place of [what]')).toBeVisible();
	await page.getByRole('button', { name: 'Send it' }).click();
	await expect(page.getByText('Fill in [what] first.')).toBeVisible();
	await expectEasyPage(page);
	await shot('message-gaps');
	await page.getByRole('button', { name: 'Animals' }).click();
	await page.getByLabel('English').fill(words);
	await expect(page.getByText(`Tshala: ${words} Reply STOP to get no more.`)).toBeVisible();
	await expect(page.getByText(/about R/)).toBeVisible();
	await page.getByRole('checkbox', { name: /It cannot wait until morning/ }).check();
	await expect(page.getByText('A second person looks at it first.')).toBeVisible();
	await expectEasyPage(page);
	await shot('message-new');
	await page.getByRole('button', { name: 'Ask for a yes' }).click();
	await expect(page.getByText('Somebody else must say yes before it goes out.')).toBeVisible();
	await expect(page.getByRole('button', { name: 'Yes, send it' })).toHaveCount(0);

	const { baseURL, viewport, isMobile, hasTouch } = info.project.use;
	const boss = await (await browser.newContext({ baseURL, viewport, isMobile, hasTouch })).newPage();
	await signIn(boss, 'regional-manager@example.com', /home/);
	await boss.goto('/hq/messages');
	await boss.getByRole('link', { name: new RegExp(words) }).click();
	await expect(boss.getByRole('heading', { name: /^Is this right for/ })).toBeVisible();
	await expectEasyPage(boss);
	await picture(boss, 'message-check', info.project.name);
	await boss.getByRole('button', { name: 'Yes, send it' }).click();
	await expect(boss.getByText('The message is on its way')).toBeVisible();
	await boss.close();
	await expect(async () => {
		await page.reload();
		await expect(page.getByText('Arrived')).toBeVisible({ timeout: 1000 });
	}).toPass({ timeout: 20_000 });
	await expectEasyPage(page);
	await shot('message-sent');
});

test('a farmer answers, and somebody calls back', async ({ page }, info) => {
	test.skip(info.project.name !== 'computer', 'There is one answer in the demo');
	await signIn(page, 'ward-manager@example.com', /home/);
	await page.goto('/hq/messages');
	const answer = page.getByRole('listitem').filter({ hasText: 'Can you fetch my eggs too?' });
	await expect(answer.getByRole('link', { name: 'Thandi' })).toBeVisible();
	await answer.getByRole('button', { name: 'Done' }).click();
	await expect(answer).toHaveCount(0);
});

test('an administrator sets the limit and the price', async ({ page }, info) => {
	await signIn(page, 'programme-administrator@example.com', /home/);
	await page.goto('/hq/messages/setup');
	await page.getByLabel('SMS in a month, at most').fill('many');
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	await expect(page.getByText('Write a number.')).toBeVisible();
	await page.getByLabel('SMS in a month, at most').fill('4000');
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	await expect(page.getByText('Saved')).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'message-setup', info.project.name);
});

test('the alerts tell what is wrong, and a person chooses how to hear it', async ({ page }, info) => {
	await signIn(page, 'ward-manager@example.com', /home/);
	await page.goto('/hq/alerts');
	await expect(page.getByRole('link', { name: /Many animals die in Ward 12/ })).toBeVisible();
	// Another device may have chosen the same before.
	await page.getByRole('radio', { name: /Each morning/ }).check();
	// The first choice is saved before the second one, also on a slow machine.
	await page.waitForLoadState('networkidle');
	await page.getByRole('radio', { name: /Bad things at once/ }).check();
	await expect(page.getByText('Saved')).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'alerts', info.project.name);
	await page.getByRole('link', { name: /Many animals die in Ward 12/ }).click();
	await expect(page.getByRole('heading', { name: 'Ward 12', level: 1 })).toBeVisible();
});

test('the region reads the week of a ward and orders reports by email', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'regional-manager@example.com', /home/);
	await page.goto('/hq/reports');
	await expect(page.getByText(/did not send the week yet/)).toBeVisible();
	await expect(page.getByText('The pump at the school is broken.')).toBeVisible();
	await page.getByRole('checkbox', { name: 'Each Monday' }).check();
	await expect(page.getByText('You get it by email')).toBeVisible();
	await expectEasyPage(page);
	await shot('reports');
	await page.getByRole('checkbox', { name: 'Each Monday' }).uncheck();
	await page.getByRole('link', { name: /Mandla/ }).click();
	await expect(page.getByText('Twelve farmers planted cabbage.')).toBeVisible();
	await expectEasyPage(page);
	await shot('report-week');
	await page.goto('/hq/reports');
	await page
		.getByRole('main')
		.getByRole('link', { name: /20\d\d to / })
		.first()
		.click();
	await expect(page.getByRole('heading', { name: 'Region 7', level: 1 })).toBeVisible();
	await expect(page.getByText(/^Kept since/)).toBeVisible();
	await expectEasyPage(page);
	await shot('report-kept');
	await page.goto('/hq/reports');
	await page.getByRole('link', { name: 'See how the letter looks' }).click();
	await expect(page.getByText('How we work')).toBeVisible();
	await shot('report-letter');
});
