import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

const nth = (name: string) => ['small phone', 'tablet', 'computer'].indexOf(name);

test('a farmer sees everything, and says that something is wrong', async ({ page }, info) => {
	const at = info.project.name;
	await signIn(page, 'farmer@example.com', /\/home$/);
	await page.getByRole('link', { name: 'My data' }).click();
	await expect(page).toHaveURL(/\/my\/data/);
	await expect(
		page.getByRole('button', { name: 'Who you are' }).or(page.locator('[aria-expanded=true]')).first(),
	).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'my-data', at);
	const file = page.waitForEvent('download');
	await page.getByRole('button', { name: 'Take it along' }).click();
	expect((await file).suggestedFilename()).toBe('my-data.txt');
	await page.getByRole('button', { name: 'Forget me' }).click();
	await expectEasyPage(page);
	await picture(page, 'forget-me', at);
	await page.getByRole('button', { name: 'No, I stay' }).click();
	await page.getByRole('link', { name: 'Who gets what?' }).click();
	await expect(page).toHaveURL(/\/privacy$/);
	await expectEasyPage(page);
	await picture(page, 'notice', at);
});

test('the privacy officer answers, and erases only after a week', async ({ page }, info) => {
	const at = info.project.name;
	await signIn(page, 'privacy-officer@example.com', /\/home$/);
	await page.goto('/hq/privacy');
	await expectEasyPage(page);
	await picture(page, 'privacy', at);
	await page
		.getByRole('link', { name: /Wants to be forgotten.*days left/ })
		.first()
		.click();
	await expect(page.getByRole('heading', { name: 'What happens' })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'privacy-erase', at);
	await page.getByRole('button', { name: 'Erase in 7 days' }).click();
	await expect(page.getByText('Agreed, still there').first()).toBeVisible();
	await page.goto('/hq/privacy');
	await expect(page.getByText('Agreed, still there').first()).toBeVisible();
	await page.goto('/hq/privacy/outside');
	await expectEasyPage(page);
	await picture(page, 'outside', at);
});

test('a leak has a clock and four steps', async ({ page }, info) => {
	const at = info.project.name;
	await signIn(page, 'privacy-officer@example.com', /\/home$/);
	await page.goto('/hq/privacy/breaches');
	await expectEasyPage(page);
	await picture(page, 'leaks', at);
	await page.getByRole('button', { name: 'Something leaked' }).click();
	await page.getByLabel('In a few words').fill(`A list went to the wrong person ${at}`);
	await page.getByRole('textbox', { name: 'What happened?' }).fill('An email with a list of a ward.');
	await page.getByRole('button', { name: 'Names', exact: true }).click();
	await page.getByLabel('About how many people?').fill('About 40');
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Write it down' }).click();
	await page.getByLabel('What did you do?').fill('The person deleted the list.');
	await page
		.getByRole('button', { name: /Done|Next|Save/ })
		.first()
		.click();
	await expect(page.getByRole('link', { name: 'Open the portal' })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'leak', at);
});

test('help without signing in, and a person who calls back', async ({ page }, info) => {
	const at = info.project.name;
	await page.goto('/sign-in');
	await page.getByRole('link', { name: 'Help' }).click();
	await expect(page.getByRole('heading', { name: 'How can we help?' })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'help', at);
	await page.getByRole('list', { name: 'Help' }).getByRole('button').first().click();
	await expectEasyPage(page);
	await picture(page, 'help-steps', at);
	await page.getByRole('button', { name: 'Please call me' }).click();
	await page.getByRole('button', { name: 'I cannot sign in' }).click();
	await page.getByLabel('Your name').fill(`Lerato ${at}`);
	await page.getByLabel('Your phone number').fill(`082 000 075${nth(at)}`);
	await expectEasyPage(page);
	await picture(page, 'help-call', at);
	await page.getByRole('button', { name: 'Please call me' }).click();
	await expect(page.getByRole('status').filter({ hasText: 'We call you.' })).toBeVisible();
	await expectEasyPage(page);
});

test('a helper calls, asks for a yes, and sees only why it does not work', async ({ page }, info) => {
	const at = info.project.name;
	await signIn(page, 'support-agent@example.com', /\/home$/);
	await page.goto('/hq/support');
	await expectEasyPage(page);
	await picture(page, 'desk', at);
	const row = page
		.getByRole('listitem')
		.filter({ has: page.getByRole('button', { name: 'I call' }) })
		.first();
	const who = (await row.locator('strong').first().innerText()).trim();
	await row.getByRole('button', { name: 'I call' }).click();
	const mine = page.getByRole('listitem').filter({ hasText: who });
	await mine.getByRole('button', { name: 'Helped' }).click();
	await page.getByLabel('In a few words').fill('The number was old. The officer wrote the new one.');
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Done' }).click();
	await expect(page.getByRole('dialog')).toHaveCount(0);

	await page.getByLabel('Phone number or card number').fill('082 000 0102');
	await page.getByRole('button', { name: 'Find' }).click();
	await page.getByRole('button', { name: 'Ask the person' }).click();
	await page.getByRole('button', { name: 'Question 2' }).click();
	await expect(page.getByText('In which year were you born?')).toBeVisible();
	await page.getByLabel('What the person says').fill('1968');
	await page.getByLabel('Why do you look?').fill('No SMS comes');
	await expectEasyPage(page);
	await picture(page, 'prove', at);
	await page.getByRole('button', { name: 'Look', exact: true }).click();
	await expect(page.getByRole('alert')).toBeVisible();
	await page.getByRole('checkbox').check();
	await page.getByRole('button', { name: 'Look', exact: true }).click();
	await expect(page.getByText(/minutes left/)).toBeVisible();
	await expect(page.getByText('You look because: No SMS comes')).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'look', at);
});

test('the office shares a programme, and a funder sees numbers and no name', async ({
	page,
	browser,
}, info) => {
	const at = info.project.name;
	await signIn(page, 'programme-administrator@example.com', /\/home$|\/hq$/);
	await page.goto('/hq/funders');
	await expectEasyPage(page);
	await picture(page, 'programmes', at);
	await page.getByRole('button', { name: 'New programme' }).click();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Close' }).click();
	await page.getByRole('link', { name: /Food from every ward/ }).click();
	await page.getByRole('button', { name: 'Make a link' }).click();
	await page.getByLabel('Who gets it?').fill(`The board ${at}`);
	await page.getByRole('button', { name: 'Make the link' }).click();
	const made = page.getByRole('region', { name: 'New link' });
	await expect(made).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'programme', at);
	const address = (await made.getByText(/\/results\//).innerText()).trim();

	const other = await (await browser.newContext({ ...info.project.use })).newPage();
	await other.goto(new URL(address).pathname);
	await expect(other.getByRole('heading', { name: 'Food from every ward' })).toBeVisible();
	await expect(other.getByText(/so that nobody can be found/)).toBeVisible();
	await expectEasyPage(other);
	await picture(other, 'results-link', at);
	await page
		.getByRole('listitem')
		.filter({ hasText: `The board ${at}` })
		.getByRole('button', { name: 'Stop it' })
		.click();
	await expect(
		page
			.getByRole('listitem')
			.filter({ hasText: `The board ${at}` })
			.getByText('Over'),
	).toBeVisible();
	await other.reload();
	await expect(other.getByRole('heading', { name: 'This address opens nothing any more' })).toBeVisible();
	await expectEasyPage(other);
	await other.context().close();
});

test('a funder lands on the results', async ({ page }, info) => {
	await signIn(page, 'funder@example.com', /\/results/);
	await expectEasyPage(page);
	await picture(page, 'funder-home', info.project.name);
	// One programme only, so the page opens at once.
	await expect(page.getByRole('heading', { name: 'Food from every ward' })).toBeVisible();
});

test('a new customer answers six questions, and sees what is missing', async ({ page }, info) => {
	const at = info.project.name;
	await signIn(page);
	await page.getByRole('link', { name: /Set up your programme|Before real people come/ }).click();
	for (const step of ['look', 'areas', 'people', 'modules', 'languages', 'contact']) {
		await page.goto(`/hq/start?step=${step}`);
		await expectEasyPage(page);
		await picture(page, `start-${step}`, at);
	}
	// Only looking: the other tests use this name and these areas.
	await page.goto('/hq/start?step=languages');
	await page.getByRole('button', { name: 'Next' }).click();
	await page.goto('/hq/start?step=list');
	await expectEasyPage(page);
	await picture(page, 'start-list', at);
	await expect(page.getByRole('list', { name: 'Missing' }).getByRole('listitem').first()).toBeVisible();
});
