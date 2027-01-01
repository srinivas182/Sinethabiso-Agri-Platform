import { type Browser, expect, type Page, type TestInfo, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

/*
| The ten steps that the customer wants to see, from one farmer to the Group CEO.
| The same farmer goes through all of them, so nothing here can be a picture only.
*/
async function as(browser: Browser, info: TestInfo, role: string) {
	const { baseURL, viewport, isMobile, hasTouch } = info.project.use;
	const page = await (await browser.newContext({ baseURL, viewport, isMobile, hasTouch })).newPage();
	await signIn(page, `${role}@example.com`, /home/);
	return page;
}
const names: Record<string, string> = {
	computer: 'Nokuthula Sithole',
	tablet: 'Sibongile Dube',
	'small phone': 'Lungile Ntuli',
};

test('one farmer, from the ward to the Group CEO', async ({ browser }, info) => {
	test.setTimeout(240_000);
	const name = names[info.project.name] ?? 'Somebody';
	const first = name.split(' ')[0] ?? name;
	const shot = async (page: Page, step: string) => {
		await expectEasyPage(page);
		await picture(page, `journey-${step}`, info.project.name);
	};

	// 1. Register an individual farmer. 2. Allocate her to a ward.
	const officer = await as(browser, info, 'field-officer');
	await officer.goto('/hq/farmers/new');
	await officer.getByLabel('Name and surname').fill(name);
	await officer.getByRole('button', { name: 'Next' }).click();
	await officer.getByRole('checkbox', { name: 'Vegetables' }).check();
	await officer.getByRole('button', { name: 'Next' }).click();
	// 3. The household.
	await officer.getByRole('button', { name: 'Children: one more' }).click();
	await officer.getByRole('button', { name: 'Woman' }).click();
	await officer.getByRole('button', { name: 'Next' }).click();
	for (const words of [/photo of you/, /place of your farm/, /send you messages/, /people who pay/])
		await officer.getByRole('group', { name: words }).getByRole('button', { name: 'No' }).click();
	await officer.getByRole('button', { name: 'Next' }).click();
	const save = officer.getByRole('button', { name: 'Save' });
	await save.click();
	await expect(officer.getByRole('heading', { level: 1 })).toHaveText(name);
	await expect(officer.getByText(/Ward 12/).first()).toBeVisible();
	const number = (
		await officer
			.getByText(/^T-\w{4}-\w{4}$/)
			.first()
			.innerText()
	).trim();
	const farm = new URL(officer.url()).pathname;
	await shot(officer, '01-farmer');

	// 3. The training.
	const trainer = await as(browser, info, 'trainer');
	await trainer.goto('/hq/training');
	await trainer.getByRole('link', { name: /Plant your seedlings well/ }).click();
	await trainer.getByRole('link', { name: 'Plan a day for them' }).click();
	await trainer.getByLabel('Where?').fill(`Garden of ${first}`);
	await trainer.getByRole('button', { name: 'Save the day' }).click();
	await trainer.getByRole('button', { name: new RegExp(name) }).click();
	await expect(trainer.getByText('1 came. Touch each farmer who is here.')).toBeVisible();
	await trainer.getByRole('button', { name: 'The training is finished' }).click();
	await expect(trainer.getByText('Well done. The training is finished')).toBeVisible();
	await shot(trainer, '03-training');
	await trainer.close();

	// 4. What she wishes from the nursery, and what she planted. The way of the plants is in giving.spec.ts.
	await officer.goto(`${farm}/plants`);
	await officer.getByRole('button', { name: 'Write down a wish' }).click();
	await officer.getByRole('button', { name: 'Cabbage', exact: true }).click();
	await officer.getByLabel('How many?').fill('40');
	await officer.getByRole('button', { name: 'Save the wish' }).click();
	await expect(officer.getByText('40 plants, week of')).toBeVisible();
	await shot(officer, '04-wish');
	await officer.goto(`${farm}/farm`);
	await officer.getByRole('button', { name: 'Write a planting' }).click();
	await officer.getByRole('button', { name: 'Spinach' }).click();
	await officer.getByLabel('Rows').fill('10');
	await officer.getByLabel('In each row').fill('30');
	await officer.getByRole('button', { name: 'Save', exact: true }).click();
	const spinach = officer
		.getByRole('listitem')
		.filter({ has: officer.getByRole('heading', { name: /^Spinach/ }) });
	await expect(spinach).toBeVisible();

	// 5. What she picked, and what she brought.
	await spinach.getByRole('button', { name: 'Picked' }).click();
	await officer.getByLabel('How many kg?').fill('20');
	await officer.getByRole('button', { name: 'Save the harvest' }).click();
	await expect(spinach.getByText(/20 kg picked/).first()).toBeVisible();
	await shot(officer, '04-planting');
	await officer.close();
	const clerk = await as(browser, info, 'weighing-clerk');
	await clerk.goto('/hq/weighing/new');
	await clerk.getByLabel('Name, phone or number').fill(name);
	await clerk.getByRole('button', { name: new RegExp(name) }).click();
	await clerk.getByRole('button', { name: /^Spinach/ }).click();
	await clerk.getByLabel('Kg on the scale').fill('18,5');
	await clerk.getByRole('button', { name: 'Show the farmer' }).click();
	await clerk.getByRole('button', { name: 'Yes' }).click();
	await expect(clerk.getByRole('heading', { name: 'The slip is ready' })).toBeVisible();
	await shot(clerk, '05-slip');
	await clerk.close();

	// 6. How the ward reports it. Each ward sends its week once, so only the first device sends.
	const ward = await as(browser, info, 'ward-manager');
	await ward.goto('/hq/today');
	await expect(ward.getByRole('heading', { name: 'How the ward does' })).toBeVisible();
	await ward.goto('/hq/reports');
	await expect(ward.getByRole('heading', { name: 'Reports', level: 1 })).toBeVisible();
	const send = ward.getByRole('link', { name: /^Send the week of Ward 12/ });
	if (await send.isVisible()) {
		await send.click();
		await ward.getByLabel('What went well?').fill(`${first} brought her first spinach.`);
		await ward.getByLabel('What do you need?').fill('More crates for Friday.');
		await shot(ward, '06-ward-report');
		await ward.getByRole('button', { name: 'Send the week' }).click();
		await expect(ward.getByText('The week is sent')).toBeVisible();
	}
	await ward.close();

	// 7. The region receives it.
	const region = await as(browser, info, 'regional-manager');
	await region.goto('/hq/reports');
	await expect(region.getByText('More crates for Friday.')).toBeVisible();
	await region.getByRole('link', { name: /^Ward 12/ }).click();
	await expect(region.getByRole('heading', { name: 'What the ward needs' })).toBeVisible();
	const read = region.getByRole('button', { name: 'I have read it' });
	if (await read.isVisible()) {
		await region.getByLabel('Your answer, if you like').fill('The crates come on Thursday.');
		await read.click();
	}
	await expect(region.getByText('“The crates come on Thursday.”')).toBeVisible();
	await shot(region, '07-region');
	await region.close();

	// 8. The province compares its regions. 9. The nation has all of it.
	for (const [role, place, step] of [
		['provincial-manager', 'KwaZulu-Natal', '08-province'],
		['national-executive', 'South Africa', '09-nation'],
	] as const) {
		const page = await as(browser, info, role);
		await page.goto('/hq/today');
		await expect(page.getByRole('heading', { name: place, level: 1 })).toBeVisible();
		await shot(page, step);
		await page.close();
	}

	// 10. The Group CEO goes from the nation down to this one farm.
	const ceo = await as(browser, info, 'group-ceo');
	await ceo.goto('/hq/today');
	await ceo.getByRole('button', { name: /^KwaZulu-Natal/ }).click();
	await ceo.getByRole('link', { name: 'Open KwaZulu-Natal' }).click();
	await ceo.getByRole('button', { name: /^Region 7/ }).click();
	await ceo.getByRole('link', { name: 'Open Region 7' }).click();
	await ceo.getByRole('button', { name: /^Ward 12/ }).click();
	await ceo.getByRole('link', { name: 'Open Ward 12' }).click();
	await ceo.getByRole('link', { name: 'Farms', exact: true }).click();
	await ceo.getByLabel('Number of the farm').fill(number);
	await ceo.getByRole('button', { name: 'Find' }).click();
	await ceo.getByRole('link', { name: new RegExp(number) }).click();
	await expect(ceo.getByRole('heading', { name: `Farm ${number}` })).toBeVisible();
	await expect(ceo.getByText('18,5 kg Spinach')).toBeVisible();
	await expect(ceo.getByText('Plant your seedlings well')).toBeVisible();
	await expect(ceo.getByText(name)).toHaveCount(0);
	await shot(ceo, '10-ceo-farm');
	await ceo.getByRole('button', { name: 'Show the name' }).click();
	await ceo.getByLabel('The reason').fill('I want to thank her for the first harvest');
	await ceo.getByRole('dialog').getByRole('button', { name: 'Show the name' }).click();
	await expect(ceo.getByRole('heading', { name, level: 1 })).toBeVisible();
	await shot(ceo, '10-ceo-name');
	await ceo.close();

	// Who did what stands in the change history.
	const auditor = await as(browser, info, 'internal-auditor');
	await auditor.goto('/hq/history');
	await expect(auditor.getByText(`opened the name of ${number}`).first()).toBeVisible();
	await auditor.close();
});
