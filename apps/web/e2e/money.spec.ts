import { expect, type Page, test } from '@playwright/test';
import { expectEasyPage, numbersNow, picture, signIn } from './help';

/** Each of the 6 numbers works once, so every screen size has its own people. */
const turn = (project: string) => ({ computer: 1, tablet: 2, 'small phone': 3 })[project] ?? 1;
async function money(page: Page, who: 'finance' | 'approver', project: string) {
	await signIn(page, `${who}-${turn(project)}@example.com`, /sign-in\/second/);
	await page.getByLabel('Numbers from your app').fill(numbersNow());
	await expect(page.getByRole('heading', { level: 1 })).toHaveText(/^Hello/);
}

test('the finance manager sees what is owed, writes a price and prepares', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await money(page, 'finance', info.project.name);
	await page.goto('/hq/money');
	await expect(page.getByText('This is an example. No money moves.')).toBeVisible();
	await expectEasyPage(page);
	await shot('money-lists');
	await page.getByRole('button', { name: 'Prepare a payment' }).click();
	await expectEasyPage(page);
	await shot('money-prepare');
	await page.getByRole('button', { name: 'Close' }).click();

	await page.goto('/hq/money/prices');
	await expectEasyPage(page);
	await shot('money-prices');
	await page.getByRole('button', { name: 'New price for carrot' }).click();
	await page.getByRole('textbox', { name: /^Grade A/ }).fill('5,00');
	await page.getByRole('textbox', { name: /^Grade B/ }).fill('7,00');
	await page.getByRole('textbox', { name: /^Grade C/ }).fill('4,00');
	await page.getByRole('button', { name: 'Ask the second person' }).click();
	await expect(page.getByText('A better grade cannot cost less.')).toBeVisible();
	await page.getByRole('textbox', { name: /^Grade A/ }).fill('9,50');
	await expectEasyPage(page);
	await shot('money-price-new');
	await page.getByRole('button', { name: 'Ask the second person' }).click();
	await expect(page.getByText('Another person agrees to it now')).toBeVisible();
	await expect(page.getByRole('button', { name: 'Yes to the price of carrot' })).toHaveCount(0);

	await page.goto('/hq/money/numbers');
	await expectEasyPage(page);
	await shot('money-numbers');
	await page.goto('/hq/money/questions');
	await expectEasyPage(page);
	await shot('money-questions');
	const answer = page.getByRole('listitem', { name: 'Gogo Maseko' });
	if ((await answer.count()) > 0) {
		await answer.getByLabel('Your answer').fill('We looked at the slip. It was one crate of 24,5 kg.');
		await answer.getByRole('button', { name: 'Send the answer' }).click();
		await expect(page.getByText('The farmer sees your answer')).toBeVisible();
	}
});

test('a second person looks twice and agrees with the numbers from the phone', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await money(page, 'approver', info.project.name);
	await page.goto('/hq/money');
	// Three devices share one list. Who comes later finds it paid.
	await page
		.getByRole('link', { name: /^Payment of/ })
		.first()
		.click();
	await expect(page.getByText('Agreed', { exact: true })).toBeVisible();
	await expectEasyPage(page);
	await shot('money-run');
	await page.getByRole('button', { name: /Gogo Maseko/ }).click();
	await expect(page.getByText('Gets', { exact: true })).toBeVisible();
	await expectEasyPage(page);
	await shot('money-run-one');
	await page.getByRole('button', { name: 'Close' }).click();
	const agree = page.getByRole('button', { name: /^Agree to R/ });
	if ((await agree.count()) > 0) {
		await agree.click();
		await page.getByLabel(/^The 6 numbers/).fill('123456');
		await page.getByRole('button', { name: 'Yes, pay' }).click();
		await expect(page.getByText('This number is not right.', { exact: false })).toBeVisible();
		await expectEasyPage(page);
		await shot('money-agree');
		await page.getByLabel(/^The 6 numbers/).fill(numbersNow(undefined, 1));
		await page.getByRole('button', { name: 'Yes, pay' }).click();
	}
	await expect(
		page
			.getByText('Done', { exact: true })
			.or(page.getByText('Paid', { exact: true }))
			.first(),
	).toBeVisible();
	await expect(page.getByRole('button', { name: /Thandi/ })).toContainText('Paid', { timeout: 20_000 });
	await expectEasyPage(page);
	await shot('money-run-done');
	await page.getByRole('button', { name: /Thandi/ }).click();
	await page.getByRole('link', { name: 'Slip to print' }).click();
	await expect(page.getByText('EXAMPLE. No money moved.')).toBeVisible();
	await expectEasyPage(page);
	await shot('money-slip');
});

test('an officer writes down where the money goes, and the ward manager looks at it', async ({
	page,
	browser,
}, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'field-officer@example.com', /home/);
	await page.goto('/hq/farmers');
	await page
		.getByRole('link', { name: /Bheki Mthembu/ })
		.first()
		.click();
	await page.getByRole('link', { name: /Ask where the money goes|waits|Everything is paid/ }).click();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Money of Bheki Mthembu');
	await expectEasyPage(page);
	await shot('money-farm');
	await page.getByRole('button', { name: /^(Write down where|Change it)$/ }).click();
	await page.getByLabel('Number of the account').fill('12');
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Choose the bank.')).toBeVisible();
	await page.getByLabel('Which bank?').selectOption({ label: 'Capitec' });
	await page.getByLabel('Number of the account').fill(`000000812${turn(info.project.name)}`);
	await expectEasyPage(page);
	await shot('money-way');
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Another person looks at it now')).toBeVisible();

	const other = await browser.newContext({ ...info.project.use }).then((one) => one.newPage());
	await signIn(other, 'ward-manager@example.com', /home/);
	await other.goto('/hq/money/ways');
	const card = other.getByRole('listitem', { name: 'Bheki Mthembu' });
	await expect(card).toContainText(`ends with 812${turn(info.project.name)}`);
	await expectEasyPage(other);
	await picture(other, 'money-ways', info.project.name);
	await card.getByRole('button', { name: /are right$/ }).click();
	await expect(other.getByText('Agreed', { exact: true })).toBeVisible();
	await other.context().close();
});

test('a farmer sees how far the money is, and why it is so much', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'farmer@example.com', /home/);
	await expectEasyPage(page);
	await shot('money-farmer-home');
	await page.getByRole('link', { name: 'My money' }).click();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('My money');
	await expectEasyPage(page);
	await shot('money-mine');
	await page.getByRole('button', { name: /^R 691,50/ }).click();
	await expect(page.getByText('You get', { exact: true })).toBeVisible();
	await expectEasyPage(page);
	await shot('money-mine-one');
	await page.getByRole('button', { name: 'Back' }).click();
	await page.getByRole('button', { name: 'Change it' }).click();
	await expectEasyPage(page);
	await shot('money-mine-how');
	await page.getByRole('button', { name: 'Bank account' }).click();
	await expectEasyPage(page);
	await shot('money-mine-bank');
	await page.getByRole('button', { name: 'FNB' }).click();
	await expect(page.getByText('We never ask for your PIN.')).toBeVisible();
	await expectEasyPage(page);
	await shot('money-mine-number');
});
