import { expect, type Page, test } from '@playwright/test';
import { expectEasyPage, numbersNow, picture, signIn } from './help';

/** Each of the 6 numbers works once, so every screen size has its own people. */
const turn = (project: string) => ({ computer: 4, tablet: 5, 'small phone': 6 })[project] ?? 4;
async function money(page: Page, who: 'finance' | 'approver', project: string) {
	await signIn(page, `${who}-${turn(project)}@example.com`, /sign-in\/second/);
	await page.getByLabel('Numbers from your app').fill(numbersNow());
	await expect(page.getByRole('heading', { level: 1 })).toHaveText(/^Hello/);
}
/** A receipt: the smallest picture there is. */
const receipt = {
	name: 'receipt.png',
	mimeType: 'image/png',
	buffer: Buffer.from(
		'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
		'base64',
	),
};

test('four pots never mix, and the bank explains itself', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await money(page, 'finance', info.project.name);
	await page.goto('/hq/accounts');
	await expect(page.getByRole('listitem', { name: 'Farmer money' })).toBeVisible();
	await expectEasyPage(page);
	await shot('accounts-pots');

	await page.goto('/hq/accounts/bank');
	await expectEasyPage(page);
	await shot('accounts-bank');
	await page.getByRole('link', { name: /Running costs/ }).click();
	await expect(page.getByRole('link', { name: /Running costs/ })).toHaveAttribute('aria-current', 'page');
	// A line that only this device brings.
	const cents = { computer: '-11.11', tablet: '-22.22', 'small phone': '-33.33' }[info.project.name] ?? '-1';
	const day = new Date().toISOString().slice(0, 10);
	await page.getByLabel('Statement of the bank').setInputFiles({
		name: 'costs.csv',
		mimeType: 'text/csv',
		buffer: Buffer.from(`Date,Description,Amount\n${day},CARD FEE ${info.project.name},${cents}\n`),
	});
	await expect(page.getByText('costs.csv: 1 line, 1 new, 0 fitted by themselves.')).toBeVisible({
		timeout: 20_000,
	});
	const line = page.getByRole('listitem', { name: `CARD FEE ${info.project.name}` });
	await expect(line).toBeVisible();
	await expectEasyPage(page);
	await shot('accounts-bank-costs');
	await line.getByRole('button', { name: 'Bank fee' }).click();
	await expect(line).toHaveCount(0);
	await page.getByRole('link', { name: 'Explained' }).click();
	await expect(page.getByText(/Bank fee, by/).first()).toBeVisible();
	await expectEasyPage(page);
	await shot('accounts-bank-done');

	for (const [address, name] of [
		['/hq/accounts/income', 'accounts-income'],
		['/hq/accounts/months', 'accounts-months'],
	] as const) {
		await page.goto(address);
		await expectEasyPage(page);
		await shot(name);
	}
	await page.goto('/hq/accounts/income');
	await page.getByRole('link', { name: 'Receipt for Fresh Corner' }).first().click();
	await expect(page.getByText('This is not a tax invoice.')).toBeVisible();
	await expectEasyPage(page);
	await shot('accounts-receipt');
});

test('an officer takes a photo of a receipt, and the manager says yes', async ({ page, browser }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const what = `Fence posts ${info.project.name}`;
	await signIn(page, 'field-officer@example.com', /home/);
	await page.goto('/hq/costs');
	await expectEasyPage(page);
	await shot('costs-officer');
	await page.getByRole('button', { name: 'Write down a cost' }).click();
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Write how much.')).toBeVisible();
	await page.getByLabel('Photo of the receipt').setInputFiles(receipt);
	await expect(page.getByRole('button', { name: 'The photo is here' })).toBeVisible();
	await page.getByLabel('How many rand?').fill('750,50');
	await page.getByRole('button', { name: 'Tools' }).click();
	await page.getByLabel('In a few words').fill(what);
	await expect(page.getByText(/is left in the budget of Ward 12/)).toBeVisible();
	await expectEasyPage(page);
	await shot('costs-new');
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Another person looks at it now')).toBeVisible();

	const boss = await browser.newContext({ ...info.project.use }).then((one) => one.newPage());
	await signIn(boss, 'ward-manager@example.com', /home/);
	await boss.goto('/hq/costs');
	await expect(boss.getByRole('listitem', { name: what })).toBeVisible();
	await expectEasyPage(boss);
	await picture(boss, 'costs-boss', info.project.name);
	await boss.getByRole('button', { name: `Yes to ${what.toLowerCase()}` }).click();
	await expect(boss.getByText('Agreed', { exact: true })).toBeVisible();
	await boss.getByRole('link', { name: 'All costs' }).click();
	await expectEasyPage(boss);
	await picture(boss, 'costs-all', info.project.name);
	await boss.getByRole('button', { name: new RegExp(what) }).click();
	await expect(boss.getByText('Agreed by', { exact: false })).toBeVisible();
	await expectEasyPage(boss);
	await picture(boss, 'costs-one', info.project.name);
	await boss.context().close();
});

test('budgets run down from the nation to the ward', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await money(page, 'approver', info.project.name);
	await page.goto('/hq/budgets');
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Budget of South Africa');
	await expectEasyPage(page);
	await shot('budgets-nation');
	// Three devices share one question. Who comes later finds the answer.
	const yes = page.getByRole('button', { name: 'Yes to the budget of Ward 12' });
	if ((await yes.count()) > 0) {
		await yes.click();
		await expect(page.getByText('The budget is agreed')).toBeVisible();
	}
	await page.goto('/hq/accounts');
	await expect(page.getByRole('heading', { name: 'From one pot to another' })).toBeVisible();
	const move = page.getByRole('button', { name: 'Yes', exact: true });
	if ((await move.count()) > 0) {
		await move.click();
		await page.getByLabel(/^The 6 numbers/).fill('123456');
		await page.getByRole('button', { name: 'Yes, move it' }).click();
		await expect(page.getByText('This number is not right.', { exact: false })).toBeVisible();
		await expectEasyPage(page);
		await shot('accounts-move');
		await page.getByLabel(/^The 6 numbers/).fill(numbersNow(undefined, 1));
		await page.getByRole('button', { name: 'Yes, move it' }).click();
	}
	await expect(page.getByText('Agreed. Send it at the bank').first()).toBeVisible();
	await page.goto('/hq/accounts/report');
	await expectEasyPage(page);
	await shot('accounts-report');
});

test('a ward manager sees what is left', async ({ page }, info) => {
	await signIn(page, 'ward-manager@example.com', /home/);
	await page.goto('/hq/budgets');
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Budget of Ward 12');
	await expect(page.getByText('This line is today.')).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'budgets-ward', info.project.name);
});
