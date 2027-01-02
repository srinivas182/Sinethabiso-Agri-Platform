import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

const photo = {
	name: 'food.png',
	mimeType: 'image/png',
	buffer: Buffer.from(
		'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAAEklEQVR4nGP4z8CAB+GTG8HSALfKY52fTcuYAAAAAElFTkSuQmCC',
		'base64',
	),
};

test('a clerk weighs two crates, the farmer agrees, and there is a slip', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'weighing-clerk@example.com', /home/);
	await page.goto('/hq/weighing/new');
	await page.getByLabel('Name, phone or number').fill('gogo');
	await expect(page.getByRole('button', { name: /Gogo Maseko/ })).toBeVisible();
	await expectEasyPage(page);
	await shot('weigh-who');
	await page.getByRole('button', { name: /Gogo Maseko/ }).click();
	await page.getByRole('button', { name: 'Something else' }).click();
	await expectEasyPage(page);
	await shot('weigh-what');
	await page.getByRole('button', { name: 'Spinach' }).click();
	await page.getByRole('button', { name: 'Show the farmer' }).click();
	await expect(page.getByText('Write the weight.')).toBeVisible();
	await page.getByLabel('Kg on the scale').fill('12,5');
	await page.getByRole('button', { name: 'One more crate' }).click();
	await page.getByLabel('Crate 2, in kg').fill('10');
	await page.getByLabel('One empty crate, in kg').fill('1,5');
	await page.getByLabel('Where?').selectOption('Clinic road');
	await expect(page.getByText('19,5 kg')).toBeVisible();
	await expectEasyPage(page);
	await shot('weigh-much');
	await page.getByRole('button', { name: 'Show the farmer' }).click();
	await expect(page.getByText('Is this right?')).toBeVisible();
	await expectEasyPage(page);
	await shot('weigh-agree');
	await page.getByRole('button', { name: 'Yes' }).click();
	await expect(page.getByRole('heading', { name: 'The slip is ready' })).toBeVisible();
	await expect(page.getByText(/^12,5 \+ 10 − 2 × 1,5$/)).toBeVisible();
	await expectEasyPage(page);
	await shot('slip');
	const number = (await page.getByText(/^\d{6}-[2-9A-Z]{5}-[2-9A-Z]{5}$/).innerText()).trim();

	await page.getByRole('button', { name: 'Something is wrong' }).click();
	await page.getByLabel('How many kg is it really, without crates?').fill('18,5');
	await page.getByRole('button', { name: 'Send' }).click();
	await expect(page.getByText('Write why, in a few words.')).toBeVisible();
	await page.getByLabel('Why? In a few words').fill('I read the scale wrong');
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Send' }).click();
	await expect(page.getByText('Another person decides').first()).toBeVisible();

	// A stranger with the code sees what it is, and not whose it is.
	await page.goto(`/slip/${number.toLowerCase()}`);
	await expect(page.getByRole('heading', { name: 'This slip is real. It waits for a grade' })).toBeVisible();
	await expect(page.getByText('Gogo')).toHaveCount(0);
	await expectEasyPage(page);
	await shot('slip-check');
});

test('food with spray on it is refused by itself', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'weighing-clerk@example.com', /home/);
	await page.goto('/hq/weighing/new');
	await page.getByLabel('Name, phone or number').fill('Nomsa');
	await page.getByRole('button', { name: /Nomsa Dlamini/ }).click();
	await page.getByRole('button', { name: /Cabbage\s*Wait until/ }).click();
	await expect(page.getByText(/There is spray on it until/)).toBeVisible();
	await page.getByLabel('Kg on the scale').fill('8');
	await expectEasyPage(page);
	await shot('weigh-spray');
	await page.getByRole('button', { name: 'Show the farmer' }).click();
	await page.getByRole('button', { name: 'Yes' }).click();
	await expect(page.getByText(/Refused: there is spray on it until/)).toBeVisible();
});

test('a checker grades food without a name', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'quality-checker@example.com', /home/);
	await page.goto('/hq/weighing/grade');
	await expect(page.getByText(/You do not see whose food it is/)).toBeVisible();
	await expect(page.getByText('Maseko')).toHaveCount(0);
	await expectEasyPage(page);
	await shot('grade-list');
	await page.getByRole('listitem').getByRole('button').first().click();
	await page.getByRole('button', { name: 'Refused' }).click();
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Choose why.')).toBeVisible();
	await page.getByRole('button', { name: 'Dirty' }).click();
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Take a photo, so that the farmer sees why.')).toBeVisible();
	await page.getByLabel('Photo of the food').setInputFiles(photo);
	await expectEasyPage(page);
	await shot('grade');
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Refused. Put it apart')).toBeVisible();
});

test('a manager decides, looks at the totals and sends a load', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const place = `Church ${info.project.name}`;
	await signIn(page, 'ward-manager@example.com', /home/);
	await page.goto('/hq/weighing');
	await expect(page.getByRole('heading', { name: 'The weight is wrong' }).first()).toBeVisible();
	await expectEasyPage(page);
	await shot('weighing');
	await page.getByRole('button', { name: 'Yes, change it' }).first().click();
	await expect(page.getByText('Done. The old weight stays on the slip')).toBeVisible();
	await page.getByRole('button', { name: '7 days' }).click();
	await expect(page.getByRole('heading', { name: 'By day' })).toBeVisible();
	await page.getByRole('button', { name: /^Spinach/ }).click();
	await expect(page.getByText(/of spinach in 7 days|for a decision/)).toBeVisible();
	await expectEasyPage(page);
	await shot('weighing-week');
	await page.getByRole('button', { name: 'Add a place' }).click();
	await page.getByRole('button', { name: 'Save the place' }).click();
	await expect(page.getByText('Write the name of the place.')).toBeVisible();
	await page.getByLabel('How do people call it?').fill(place);
	await page.getByRole('button', { name: 'Save the place' }).click();
	await expect(page.getByText(place)).toBeVisible();

	await page.getByRole('link', { name: 'Slips', exact: true }).click();
	await page.getByLabel('Name or number of the slip').fill('Thandi');
	await page.getByRole('button', { name: 'Search' }).click();
	await expect(page.getByRole('link', { name: /Thandi/ }).first()).toBeVisible();
	await expectEasyPage(page);
	await shot('slips');
	await page.getByRole('link', { name: 'Loads', exact: true }).click();
	await expect(page.getByRole('heading', { name: 'Loads' })).toBeVisible();
	await expectEasyPage(page);
	await shot('loads');
	const ready = page.getByRole('button', { name: /^Offer it at the market/ }).first();
	if (await ready.isVisible()) await ready.click();
	else
		await page
			.getByRole('link', { name: /farms?/ })
			.first()
			.click();
	await expect(page.getByRole('heading', { name: 'The farms' })).toBeVisible();
	await expectEasyPage(page);
	await shot('load');
});

test('a farmer sees her slips and says that one is not right', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'farmer@example.com', /home/);
	await page.getByRole('link', { name: 'My slips' }).click();
	await expect(page.getByRole('button', { name: /22,5 kg Good/ })).toBeVisible();
	await expectEasyPage(page);
	await shot('my-slips');
	await page.getByRole('button', { name: /8 kg Refused/ }).click();
	await expect(page.getByText('Rotten')).toBeVisible();
	const call = page.getByRole('button', { name: 'This is not right. Call me' });
	await expect(call.or(page.getByText('We got it. Your ward manager calls you.'))).toBeVisible();
	await expectEasyPage(page);
	await shot('my-slip');
	if (await call.isVisible()) await call.click();
	await expect(page.getByText('We got it. Your ward manager calls you.')).toBeVisible();
});
