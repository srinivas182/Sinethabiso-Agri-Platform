import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

const buyers = {
	computer: ['buyer@example.com', 'Fresh Corner'],
	tablet: ['buyer-2@example.com', 'Sunrise School'],
	'small phone': ['buyer-3@example.com', 'Mama Kitchen'],
} as const;

test('somebody from the street becomes a buyer', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const n = Object.keys(buyers).indexOf(info.project.name);
	const name = `Street ${info.project.name}`;
	await page.goto('/market');
	await expect(page.getByRole('heading', { level: 1 })).toContainText('Picked here');
	await expect(page.getByRole('heading', { name: 'Spinach' })).toBeVisible();
	await expectEasyPage(page);
	await shot('door');
	await page.getByRole('link', { name: 'Buy here' }).first().click();
	await page.getByRole('button', { name: 'Go on' }).click();
	await expect(page.getByText('Write a name.').first()).toBeVisible();
	await page.getByRole('button', { name: 'Street seller' }).click();
	await page.getByLabel('Name of your shop, school or kitchen').fill(name);
	await page.getByLabel('Your name').fill('Zola');
	await page.getByLabel('Your phone').fill(`082 711 220${n}`);
	await page.getByLabel('Street and place').fill('Taxi rank');
	await page.getByLabel('Which region?').selectOption({ label: 'Region 7' });
	await expectEasyPage(page);
	await shot('join');
	await page.getByRole('button', { name: 'Go on' }).click();
	const code = (await page.getByText('Test system, no SMS was sent.').locator('strong').textContent()) ?? '';
	await expectEasyPage(page);
	await page.getByLabel('The six numbers').fill(code);
	if (page.url().includes('/join'))
		await page
			.getByRole('button', { name: 'That is me' })
			.click()
			.catch(() => {});
	await expect(page.getByText(`Welcome, ${name}.`)).toBeVisible();
	await expectEasyPage(page);
	await page.context().clearCookies();

	await signIn(page, 'market-manager@example.com', /home/);
	await page.goto('/hq/yes?kind=buyer');
	const card = page.getByRole('listitem', { name: `${name} wants to buy` });
	await expect(card).toContainText('checked by SMS');
	await expectEasyPage(page);
	await shot('yes-buyer');
	await card.getByRole('button', { name: /^Yes/ }).click();
	await expect(card).toHaveCount(0);
});

test('a buyer says yes to a contract, adds a person and pays', async ({ page }, info) => {
	test.setTimeout(60_000);
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, buyers[info.project.name as keyof typeof buyers][0], /\/shop$/);
	await page.goto('/shop/contracts');
	await expect(page.getByText('A price waits for your answer.')).toBeVisible();
	await expectEasyPage(page);
	await shot('contracts');
	await page.getByRole('button', { name: /^Yes to the contract/ }).click();
	await expect(page.getByText('Agreed. It comes each week')).toBeVisible();
	await page.getByRole('button', { name: 'New contract' }).click();
	await page.getByRole('button', { name: 'Cabbage' }).click();
	await page.getByRole('button', { name: 'Ask for a price' }).click();
	await expect(page.getByText('Choose the last day, after the first one.')).toBeVisible();
	await expectEasyPage(page);
	await shot('contract-new');
	const to = new Date(Date.now() + 100 * 86_400_000).toISOString().slice(0, 10);
	await page.getByLabel('Until').fill(to);
	await page.getByRole('button', { name: 'Ask for a price' }).click();
	await expect(page.getByText('We write a price for you')).toBeVisible();

	await page.goto('/shop/account');
	await page.getByRole('button', { name: 'One more person' }).click();
	await page.getByLabel('Name', { exact: true }).fill('Neo');
	await page.getByLabel('Phone', { exact: true }).fill('082 711 3300');
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Let this person order' }).click();
	await expect(page.getByText('Send this link to the new person. It works once.')).toBeVisible();
	await page.getByRole('button', { name: 'One more address' }).click();
	await page.getByLabel('What do you call it?').fill('Second door');
	await page.getByLabel('Street and place').fill('Hill Road 3');
	await page.getByLabel('Which region?').selectOption({ label: 'Region 8' });
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Add the address' }).click();
	await expect(page.getByText('Hill Road 3, Region 8')).toBeVisible();
	await expectEasyPage(page);
	await shot('account');

	await page.goto('/shop/orders');
	await page.getByRole('link', { name: /R 985/ }).click();
	await page.getByRole('button', { name: 'Pay now' }).click();
	await expect(page.getByText('This is an example. No money moves.')).toBeVisible();
	await expectEasyPage(page);
	await shot('pay');
	await page.getByRole('button', { name: 'Pay as an example' }).click();
	await expect(page.getByText('You have it, and it is paid. Thank you.')).toBeVisible();
});

test('the market sees if enough grows for a contract', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'market-manager@example.com', /home/);
	await page.goto('/hq/market/contracts');
	await expect(page.getByRole('heading', { level: 1, name: 'Contracts' })).toBeVisible();
	await expectEasyPage(page);
	await shot('market-contracts');
	await page
		.getByRole('link', { name: /Ubuntu Foods.*tomato/ })
		.first()
		.click();
	await expect(page.getByRole('heading', { name: 'Does enough grow?' })).toBeVisible();
	await page.getByLabel('Rand for one kg').fill('5');
	await expect(page.getByText(/Careful: the farmer gets/)).toBeVisible();
	await expectEasyPage(page);
	await shot('market-contract');
	await page.getByRole('link', { name: 'Contracts', exact: true }).first().click();
	await page
		.getByRole('link', { name: /Hope Home/ })
		.first()
		.click();
	await expect(page.getByRole('heading', { name: 'Who brings how much' })).toBeVisible();
	await expectEasyPage(page);

	await page.goto('/hq/market');
	await page
		.getByRole('button', { name: /^Give tomato/ })
		.last()
		.click();
	await page.getByLabel('Which charity?').selectOption({ index: 1 });
	await expect(page.getByText('The driver gets a signature there. That is our proof.')).toBeVisible();
	await expectEasyPage(page);
	await shot('gift');
	await page.getByRole('button', { name: 'Close' }).click();
	const load =
		(await page
			.getByRole('button', { name: /^Give / })
			.first()
			.getAttribute('aria-label')) ?? '';
	await page.goto(`/slip/${/L\d{6}-\w{5}-\w{5}/.exec(load)?.[0]}`);
	await expect(page.getByRole('list', { name: 'What we know' })).toBeVisible();
	await expectEasyPage(page);
	await shot('passport');
});

test('the computer of a partner orders with its own key', async ({ page, request }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const name = `Till ${info.project.name}`;
	await signIn(page);
	await page.goto('/hq/integrations');
	await page.getByRole('link', { name: /Systems of partners/ }).click();
	await expect(page.getByRole('heading', { level: 1, name: 'Systems of partners' })).toBeVisible();
	await page.getByRole('button', { name: 'New system' }).click();
	await page.getByLabel('What do you call it?').fill(name);
	await page.getByRole('button', { name: /^Order Book/ }).click();
	await page.getByRole('button', { name: /^See the orders/ }).click();
	await page.getByRole('button', { name: 'Make the key' }).click();
	await expect(page.getByText('For orders, choose which buyer it is.')).toBeVisible();
	await page.getByLabel(/^Which buyer is it/).selectOption({ label: 'Hope Home' });
	await expectEasyPage(page);
	await shot('partner-new');
	await page.getByRole('button', { name: 'Make the key' }).click();
	const key = (await page.getByText(/^tsh_/).textContent()) ?? '';
	expect(key).toMatch(/^tsh_\w{48}$/);
	await expectEasyPage(page);

	const headers = { Authorization: `Bearer ${key}`, Accept: 'application/json' };
	const stock = await (await request.get('/api/v1/partner/stock', { headers })).json();
	const carrot = stock.food.find((one: { name: string }) => one.name === 'Carrot');
	const order = () =>
		request.post('/api/v1/partner/orders', {
			headers: { ...headers, 'Idempotency-Key': `first-${info.project.name.replace(' ', '-')}` },
			data: {
				day: stock.day,
				your_number: 'PO-7',
				lines: [{ product: carrot.product, grade: 'A', amount: 2 }],
			},
		});
	const first = await order();
	expect(first.status()).toBe(201);
	expect((await (await order()).json()).number).toBe((await first.json()).number);
	expect((await request.get('/api/v1/partner/loads/L270101-AAAAA-AAAAA', { headers })).status()).toBe(403);

	await page.reload();
	await expect(page.getByText(key)).toHaveCount(0);
	await expect(page.getByRole('list', { name: 'Last calls' })).toContainText('POST /orders');
	await page.getByRole('button', { name: 'Tell them' }).click();
	await page.getByLabel('Address of their computer').fill('https://127.0.0.1/hear');
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('This address is not on the open internet.')).toBeVisible();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Close' }).click();
	await expectEasyPage(page);
	await shot('partner');

	await page.goto('/partners');
	await page.getByLabel('Your key, to try it here').fill(key);
	await page.getByRole('button', { name: 'Try /me' }).click();
	await expect(page.getByText(/"buyer": "Hope Home"/)).toBeVisible();
	await expectEasyPage(page);
	await shot('guide');
});
