import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

/** Each screen size has its own buyer, so that they never wait for each other. */
const buyers = {
	computer: ['buyer@example.com', 'Fresh Corner'],
	tablet: ['buyer-2@example.com', 'Sunrise School'],
	'small phone': ['buyer-3@example.com', 'Mama Kitchen'],
} as const;

test('from a plus in the shop to a signed bill', async ({ page }, info) => {
	test.setTimeout(150_000);
	const shot = (name: string) => picture(page, name, info.project.name);
	const [email, name] = buyers[info.project.name as keyof typeof buyers];
	await signIn(page, email, /\/shop$/);
	await expect(page.getByRole('heading', { level: 1, name: 'Fresh from our farms' })).toBeVisible();
	await expect(page.getByText('from 2 farms').first()).toBeVisible();
	await expectEasyPage(page);
	await shot('shop');
	await page.getByRole('searchbox', { name: 'Find food' }).fill('carr');
	const carrot = page.getByRole('listitem', { name: 'Carrot, grade A' });
	await expect(page.getByRole('list', { name: 'Food' }).getByRole('listitem')).toHaveCount(1);
	await carrot.getByRole('button', { name: 'More carrot A' }).click();
	await carrot.getByRole('button', { name: 'More carrot A' }).click();
	await page.getByRole('searchbox', { name: 'Find food' }).fill('');
	await page.getByRole('button', { name: 'More tomato A', exact: true }).click();
	await page.getByRole('button', { name: /See my basket/ }).click();
	await expect(page.getByText('You pay later, after you have it.')).toBeVisible();
	await expectEasyPage(page);
	await shot('basket');
	await page.getByRole('button', { name: 'Order now' }).click();
	await expect(page.getByText('It is yours. We bring it on this day.')).toBeVisible();
	await expect(page.getByText(/From 2 farms in Ward/).first()).toBeVisible();
	await expectEasyPage(page);
	await shot('shop-order');
	const order = page.url().split('/').pop();
	await page.context().clearCookies();

	// The market sends a car.
	await signIn(page, 'market-manager@example.com', /home/);
	await page.goto('/hq/market/orders');
	await expect(page.getByRole('heading', { level: 1, name: 'Orders' })).toBeVisible();
	await page
		.getByRole('button', { name: `Choose the order of ${name}` })
		.first()
		.click();
	await expectEasyPage(page);
	await shot('market-orders');
	await page.getByRole('button', { name: 'A car for 1 order' }).click();
	await page.getByLabel('Who drives?').selectOption({ label: 'Sello, Region 7' });
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Send the list to the driver' }).click();
	await expect(page.getByRole('heading', { name: '1. Fetch it' })).toBeVisible();
	await expectEasyPage(page);
	await shot('market-drive');
	const into = page.getByRole('button', { name: /is in the car$/ });
	while ((await into.count()) > 0) {
		const left = await into.count();
		await into.first().click();
		await expect(into).toHaveCount(left - 1);
	}
	await page.getByRole('button', { name: `Hand over to ${name}` }).click();
	await page.getByRole('button', { name: 'Less tomato' }).click();
	await expect(page.getByRole('button', { name: 'Too little in the car' })).toBeVisible();
	await page.getByLabel('Who took it?').fill('Ayanda');
	await expectEasyPage(page);
	await shot('market-hand');
	await page.getByRole('button', { name: 'Handed over' }).click();
	await expect(page.getByText('Every buyer has the food.')).toBeVisible();
	await page.context().clearCookies();

	// The buyer pays only for what stayed.
	await signIn(page, email, /\/shop$/);
	await page.goto(`/shop/orders/${order}`);
	await expect(page.getByText(/^Please pay R 145 until/)).toBeVisible();
	await expect(page.getByText('Write this number when you pay')).toBeVisible();
	await page.getByRole('button', { name: 'Carrot is not good' }).click();
	await page.getByRole('button', { name: 'Tell the market' }).click();
	await expect(page.getByRole('alert').first()).toBeVisible();
	await page.getByRole('button', { name: 'More is not good' }).click();
	await page.getByLabel('What is not good?').fill('Five were soft');
	await expectEasyPage(page);
	await shot('shop-claim');
	await page.getByRole('button', { name: 'Tell the market' }).click();
	await expect(page.getByText('We look at it').first()).toBeVisible();
	await expectEasyPage(page);
	await shot('shop-bill');
	await page.goto('/shop/orders');
	await expect(page.getByText('You can still order for')).toBeVisible();
	await expectEasyPage(page);
	await shot('shop-orders');
});

test('what comes each week comes by itself', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, buyers[info.project.name as keyof typeof buyers][0], /\/shop$/);
	await page.goto('/shop/weeks');
	await page.getByRole('button', { name: 'Something each week' }).click();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Eggs' }).click();
	await page.getByRole('button', { name: 'More each week' }).click();
	await page.getByRole('button', { name: 'Friday' }).click();
	await expectEasyPage(page);
	await shot('shop-week-new');
	await page.getByRole('button', { name: 'Bring it each week' }).click();
	await expect(page.getByRole('region', { name: 'Friday' })).toContainText('60 eggs');
	await expectEasyPage(page);
	await shot('shop-weeks');
	await page.getByRole('button', { name: 'No eggs on Friday any more' }).click();
	await expect(page.getByRole('region', { name: 'Friday' })).toHaveCount(0);
});

test('the market sees what must be eaten first', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'market-manager@example.com', /home/);
	await page.goto('/hq/market');
	await expect(page.getByText(/must be eaten by tomorrow/).first()).toBeVisible();
	await expect(page.getByRole('list', { name: 'Food' }).getByRole('listitem').first()).toContainText(
		/Until tomorrow|Too old/,
	);
	await expectEasyPage(page);
	await shot('market-stock');
	await page
		.getByRole('button', { name: /^Make spinach/ })
		.first()
		.click();
	await expect(page.getByText(/The farmers got R/)).toBeVisible();
	await expectEasyPage(page);
	await shot('market-cheaper');
	await page.getByRole('button', { name: /^40% less/ }).click();
	await expect(page.getByText('Now 40 of 100 less')).toBeVisible();
	await page
		.getByRole('button', { name: /^Give spinach/ })
		.first()
		.click();
	await page.getByRole('button', { name: 'Give it away' }).click();
	await expect(page.getByText('Write why, in a few words.')).toBeVisible();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Close' }).click();

	await page
		.getByRole('listitem', { name: 'Peach, grade A' })
		.or(page.getByRole('listitem', { name: 'Carrot, grade A' }))
		.first()
		.getByRole('link')
		.click();
	await expect(page.getByRole('heading', { name: 'Who has it' })).toBeVisible();
	await expectEasyPage(page);
	await shot('market-load');
	await page.getByRole('button', { name: 'It is not safe. Stop it' }).click();
	await expect(page.getByText('You cannot take this back.')).toBeVisible();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Close' }).click();

	await page.goto('/hq/market/prices');
	await expect(page.getByText('1 new price waits for a second person.')).toBeVisible();
	await expectEasyPage(page);
	await shot('market-prices');
	await page.getByRole('button', { name: 'New price for carrot' }).click();
	await page.getByLabel('Grade A, rand for one kg').fill('5');
	await expect(page.getByText(/^Careful: the farmer gets/)).toBeVisible();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Close' }).click();

	await page.goto('/hq/market/orders?show=late');
	await expect(page.getByRole('link', { name: /Ubuntu Foods/ }).first()).toBeVisible();
	await expectEasyPage(page);
	await page
		.getByRole('link', { name: /Ubuntu Foods/ })
		.first()
		.click();
	await expect(page.getByRole('heading', { name: 'Where it comes from' })).toBeVisible();
	await expectEasyPage(page);
	await shot('market-order');

	await page.goto('/hq/market/numbers');
	await expect(page.getByText(/^Of each rand from a buyer, the farmer gets/)).toBeVisible();
	await expectEasyPage(page);
	await shot('market-numbers');
	await page.getByRole('link', { name: /KwaZulu-Natal/ }).click();
	await expect(page.getByRole('heading', { level: 1, name: 'Sales from KwaZulu-Natal' })).toBeVisible();
});

test('a new buyer starts with a limit that two people know', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const n = Object.keys(buyers).indexOf(info.project.name);
	await signIn(page, 'market-manager@example.com', /home/);
	await page.goto('/hq/market/buyers');
	await expect(page.getByText(/late with money/)).toBeVisible();
	await expectEasyPage(page);
	await shot('market-buyers');
	await page.getByRole('button', { name: 'New buyer' }).click();
	await page.getByLabel('Name of the shop or school').fill(`Corner ${info.project.name}`);
	await page.getByRole('button', { name: 'Street seller' }).click();
	await page.getByLabel('Who buys there?').fill('Zola');
	await page.getByLabel('Phone', { exact: true }).fill(`082 700 110${n}`);
	await page.getByLabel('Where must the car go?').fill('Station Road');
	await page.getByRole('button', { name: 'KwaZulu-Natal' }).click();
	await page.getByRole('button', { name: 'Region 7' }).click();
	await page.getByRole('button', { name: 'Ward 12' }).click();
	await page.getByLabel('How much may this buyer owe, in rand?').fill('2000');
	await expectEasyPage(page);
	await shot('market-buyer-new');
	await page.getByRole('button', { name: 'Add the buyer' }).click();
	await expect(page.getByText('Send this link to the buyer. It works once.')).toBeVisible();
	await expect(page.getByRole('listitem', { name: `Corner ${info.project.name}` })).toContainText(
		'R 2 000 waits for a yes',
	);
	await expectEasyPage(page);
});
