import { expect, type Page, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

/** An officer spends something that needs a yes. */
async function spend(page: Page, what: string) {
	await signIn(page, 'field-officer@example.com', /home/);
	await page.goto('/hq/costs');
	await page.getByRole('button', { name: 'Write down a cost' }).click();
	await page.getByLabel('How many rand?').fill('640');
	await page.getByRole('button', { name: 'Repair' }).click();
	await page.getByLabel('In a few words').fill(what);
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Another person looks at it now')).toBeVisible();
	await page.context().clearCookies();
}

test('everything that waits for a yes stands on one page', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const [one, two] = [`Lock ${info.project.name}`, `Rope ${info.project.name}`];
	await spend(page, one);
	await spend(page, two);
	await signIn(page, 'ward-manager@example.com', /home/);
	await page.getByRole('link', { name: /wait.* for you.*Look, and say/ }).click();
	await expect(page.getByRole('heading', { level: 1, name: 'Waits for you' })).toBeVisible();
	const card = page.getByRole('listitem', { name: one, exact: true });
	await expect(card).toContainText('There is no photo of a receipt.');
	await expectEasyPage(page);
	await shot('yes');
	await card.getByRole('button', { name: `Yes to ${one}` }).click();
	await expect(card).toHaveCount(0);
	await page.getByRole('button', { name: `No to ${two}` }).click();
	await page.getByRole('button', { name: 'Say no' }).click();
	await expect(page.getByText('Write why not, in a few words.')).toBeVisible();
	await expectEasyPage(page);
	await shot('yes-no');
	await page.getByLabel('Why not?').fill('We have two of them');
	await page.getByRole('button', { name: 'Say no' }).click();
	await expect(page.getByRole('listitem', { name: two, exact: true })).toHaveCount(0);
	await expect(page.getByRole('heading', { name: 'Your last answers' })).toBeVisible();
	await expect(page.getByText('We have two of them').first()).toBeVisible();
});

test('somebody else says yes during a holiday', async ({ page }, info) => {
	const who = {
		computer: 'provincial-manager',
		tablet: 'provincial-gauteng',
		'small phone': 'provincial-limpopo',
	};
	await signIn(page, `${who[info.project.name as keyof typeof who]}@example.com`, /home/);
	await page.goto('/hq/yes/away');
	await page.getByRole('button', { name: /^(Zodwa|Z).*Group CEO/ }).click();
	const last = new Date(Date.now() + 9 * 86_400_000).toISOString().slice(0, 10);
	await page.getByLabel('Last day away').fill(last);
	await expectEasyPage(page);
	await picture(page, 'away', info.project.name);
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Zodwa says yes while you are away')).toBeVisible();
	await expect(page.getByRole('button', { name: 'I am back' })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'away-now', info.project.name);
	await page.getByRole('button', { name: 'I am back' }).click();
	await expect(page.getByRole('button', { name: 'I am back' })).toHaveCount(0);
});

test('big money needs more eyes, and the rules say so', async ({ page }, info) => {
	// This approver has no second step in the demo, so all devices can come at the same moment.
	await signIn(page, 'payment-approver@example.com', /home/);
	await page.goto('/hq/yes');
	await expect(page.getByRole('listitem', { name: 'Water pump for the nursery' })).toBeVisible();
	// Another test may have answered this one already.
	const move = page.getByRole('button', { name: 'Yes to Company income to farmer money' });
	if ((await move.count()) > 0) {
		await move.click();
		await expect(page.getByLabel('6 numbers from the app on your phone')).toBeVisible();
		await expectEasyPage(page);
		await page.getByRole('button', { name: 'Close' }).click();
	}
	await expectEasyPage(page);
	await picture(page, 'yes-approver', info.project.name);
	await page.goto('/hq/yes/rules');
	await expect(page.getByText('Two people', { exact: true })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'rules', info.project.name);
	await page.getByRole('button', { name: 'Change the rules' }).click();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Send to another person' }).click();
	await expect(page.getByText('Write why.')).toBeVisible();
});

test('the auditor looks at the whole way, and asks', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'internal-auditor@example.com', /home/);
	await page.goto('/hq/audit');
	await expect(page.getByRole('heading', { name: 'Nobody touched the change history' })).toBeVisible();
	await expectEasyPage(page);
	await shot('audits');

	// An own audit for each device.
	await page.getByRole('button', { name: 'Start an audit' }).click();
	await page.getByLabel('What is it about?').fill(`Slips ${info.project.name}`);
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Start', exact: true }).click();
	await expect(page.getByRole('heading', { level: 1, name: `Slips ${info.project.name}` })).toBeVisible();
	await page.getByRole('button', { name: 'Choose by chance' }).click();
	await page.getByRole('button', { name: 'Slips', exact: true }).click();
	await page.getByLabel('How many?').fill('3');
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Choose', exact: true }).click();
	const tiles = page.getByRole('button', { name: /not seen yet$/ });
	await expect(tiles).toHaveCount(3, { timeout: 20_000 });
	await tiles.first().click();
	await expect(page.getByRole('list', { name: 'Step by step' })).toBeVisible();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Right', exact: true }).click();
	await expect(tiles).toHaveCount(2);
	await page.getByRole('button', { name: 'Not right' }).click();
	await page.getByLabel('What is not right?').fill('The name is missing');
	await page.getByRole('button', { name: 'Write it down' }).click();
	await expect(tiles).toHaveCount(1);
	await page.getByRole('button', { name: 'Right', exact: true }).click();
	await expect(tiles).toHaveCount(0);
	await expect(page.getByRole('dialog')).toHaveCount(0);

	await page.getByRole('button', { name: 'Write a finding' }).click();
	await page.getByLabel('Who answers?').fill('Nale');
	await page.getByRole('button', { name: /Naledi/ }).click();
	await page.getByLabel('In a few words').fill(`Names ${info.project.name}`);
	await page.getByLabel('What did you see, and what is better?').fill('Write the name on each slip.');
	await expectEasyPage(page);
	await shot('audit-ask');
	await page.getByRole('button', { name: 'Send', exact: true }).click();
	await expect(page.getByRole('link', { name: new RegExp(`Names ${info.project.name}`) })).toBeVisible();
	await page.getByRole('button', { name: 'Finish with a report' }).click();
	await page
		.getByLabel('What did you find, in a few sentences?')
		.fill('Two of three slips are right. One name is missing.');
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Finish', exact: true }).click();
	await expect(page.getByRole('heading', { name: /^Report of/ })).toBeVisible();
	await expectEasyPage(page);
	await shot('audit-report');

	// The audit of the demo, with payments.
	await page.goto('/hq/audit');
	await page.getByRole('link', { name: /Money in Region 7/ }).click();
	await expect(page.getByRole('heading', { level: 1, name: 'Money in Region 7' })).toBeVisible();
	await expectEasyPage(page);
	await shot('audit');
	await page.getByRole('region', { name: 'Payments' }).getByRole('button').first().click();
	await expect(page.getByText(/^The bank (shows the same amount|does not show it yet)\.$/)).toBeVisible();
	await expectEasyPage(page);
	await shot('audit-trail');

	await page.goto('/hq/audit/odd');
	await expect(page.getByRole('heading', { name: /stands there 2 times on one day/ }).first()).toBeVisible();
	await expectEasyPage(page);
	await shot('odd');
});

test('the person who was asked answers with a file, and the history proves itself', async ({
	page,
}, info) => {
	await signIn(page, 'internal-auditor@example.com', /home/);
	await page.goto('/hq/audit/odd');
	await page.getByRole('button', { name: 'Ask', exact: true }).first().click();
	await page.getByLabel('Who answers?').fill('Them');
	await page.getByRole('button', { name: /Themba/ }).click();
	await page.getByLabel('What do you want to see?').fill(`Two receipts ${info.project.name}`);
	await page.getByLabel('Why do you ask?').fill('It stands there two times.');
	await page.getByRole('button', { name: 'Send', exact: true }).click();
	await expect(page.getByText('Sent. You see the answer here')).toBeVisible();

	await page.goto('/hq/history');
	await expect(page.getByRole('heading', { name: 'Nobody touched the change history' })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'history-proof', info.project.name);
	const number = (await page.getByRole('region', { name: 'Proof' }).locator('.font-mono').innerText()).slice(
		0,
		24,
	);
	await page.getByRole('button', { name: 'I have an old number' }).click();
	await page.getByLabel('The number that you kept').fill(number);
	await page.getByRole('button', { name: 'Look', exact: true }).click();
	await expect(page.getByText(/everything before it is still the same/)).toBeVisible();
	await expectEasyPage(page);
	await page.context().clearCookies();

	await signIn(page, 'regional-manager@example.com', /home/);
	await page.goto('/hq/yes');
	await page.getByRole('link', { name: new RegExp(`Two receipts ${info.project.name}`) }).click();
	await expect(
		page.getByRole('heading', { level: 1, name: `Two receipts ${info.project.name}` }),
	).toBeVisible();
	await page.getByLabel('Your answer').fill('We have two cars. Here is the second receipt.');
	await page.getByLabel('A photo or a file').setInputFiles({
		name: 'second-receipt.png',
		mimeType: 'image/png',
		buffer: Buffer.from(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
			'base64',
		),
	});
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Send the answer' }).click();
	await expect(page.getByRole('link', { name: 'second-receipt.png' })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'audit-point', info.project.name);
});
