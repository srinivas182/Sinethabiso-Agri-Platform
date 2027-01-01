import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

const photo = {
	name: 'leaf.png',
	mimeType: 'image/png',
	buffer: Buffer.from(
		'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAAEklEQVR4nGP4z8CAB+GTG8HSALfKY52fTcuYAAAAAElFTkSuQmCC',
		'base64',
	),
};

test('a farmer sees what grows, says what she picked and asks for help', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'farmer@example.com', /home/);
	await page.getByRole('link', { name: 'My farm' }).click();
	const spinach = page.getByRole('region', { name: 'Spinach' });
	await expect(spinach.getByText('Ready to pick')).toBeVisible();
	await expect(page.getByRole('region', { name: 'Tomato' }).getByText('5 weeks to go')).toBeVisible();
	await expectEasyPage(page);
	await shot('my-farm');
	await spinach.getByRole('button', { name: 'I picked' }).click();
	await page.getByRole('button', { name: '+' }).click();
	await expect(page.getByText('6', { exact: true })).toBeVisible();
	await expectEasyPage(page);
	await shot('my-pick');
	await page.getByRole('button', { name: 'Send' }).click();
	await expect(page.getByText('Thank you. It is written down.')).toBeVisible();

	await page.getByRole('region', { name: 'Tomato' }).getByRole('button', { name: 'I need help' }).click();
	await expect(page.getByRole('button', { name: 'Send' })).toBeDisabled();
	await page.getByRole('button', { name: 'Spots' }).click();
	await page.getByLabel('Photo of the plant').setInputFiles(photo);
	await expectEasyPage(page);
	await shot('my-help');
	await page.getByRole('button', { name: 'Send' }).click();
	await expect(page.getByText('We got it. Your field officer looks at it.')).toBeVisible();
});

test('a field officer writes a planting, a spray and a harvest that came too early', async ({
	page,
}, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'field-officer@example.com', /home/);
	await page.goto('/hq/farmers?search=Bheki');
	await page.getByRole('link', { name: /Bheki Mthembu/ }).click();
	await page.getByRole('link', { name: /Write down what grows|planting/ }).click();
	await page.getByRole('button', { name: 'Add a plot' }).click();
	await page.getByLabel('How does the farmer call it?').fill(`Plot ${info.project.name}`);
	await page.getByRole('button', { name: 'Save the plot' }).click();
	await expect(page.getByText(`Plot ${info.project.name}`)).toBeVisible();

	await page.getByRole('button', { name: 'Write a planting' }).click();
	await expectEasyPage(page);
	await shot('plant-choose');
	await page.getByRole('button', { name: 'Green beans' }).click();
	await page.getByLabel('Rows').fill('12');
	await page.getByLabel('In each row').fill('20');
	await expect(page.getByLabel('How many plants?')).toHaveValue('240');
	await page.getByLabel('Variety, if it is on the packet').fill(info.project.name);
	await expectEasyPage(page);
	await shot('plant-form');
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	const beans = page.getByRole('listitem').filter({
		has: page.getByRole('heading', { name: `Green beans, ${info.project.name}` }),
	});
	await expect(beans.getByText('9 weeks to go')).toBeVisible();

	await beans.getByRole('button', { name: 'Care' }).click();
	await page.getByRole('dialog').getByRole('button', { name: 'Spray' }).click();
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	await expect(page.getByText('Write the name on the bottle.')).toBeVisible();
	await page.getByLabel('Which spray?').selectOption('Example spray');
	await expect(page.getByLabel('Waiting days on the bottle')).toHaveValue('7');
	await expectEasyPage(page);
	await shot('care-spray');
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	await expect(beans.getByText(/Do not pick before/)).toBeVisible();

	await beans.getByRole('button', { name: 'Picked' }).click();
	await expect(page.getByText(/There is spray on it until/)).toBeVisible();
	await page.getByLabel('How many kg?').fill('2,5');
	await expectEasyPage(page);
	await shot('harvest-early');
	await page.getByRole('button', { name: 'It was picked too early' }).click();
	await expect(beans.getByText('2,5 kg picked, too early')).toBeVisible();
	await expectEasyPage(page);
	await shot('farm');
});

test('the office answers a problem and sees the harvest that comes', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'ward-manager@example.com', /home/);
	await page.goto('/hq/crops');
	await expect(page.getByRole('heading', { name: 'By week' })).toBeVisible();
	await expect(page.getByText(/in 8 weeks. Most comes in the week of/)).toBeVisible();
	await expectEasyPage(page);
	await shot('harvest');
	await page.getByRole('link', { name: /for help with a plant/ }).click();
	const worms = page.getByRole('listitem').filter({ hasText: 'Zanele Khumalo' });
	await expect(worms.getByText('“Small holes in the leaves”')).toBeVisible();
	await worms.getByLabel('What can Zanele do?').fill('');
	await worms.getByRole('button', { name: 'Send the answer' }).click();
	await expect(page.getByText('Write what the farmer can do.')).toBeVisible();
	await worms
		.getByLabel('What can Zanele do?')
		.fill('Look inside each plant tomorrow morning. I come on Tuesday.');
	await expectEasyPage(page);
	await shot('problems');
	await worms.getByRole('button', { name: 'Send the answer' }).click();
	await expect(page.getByText('The farmer sees your answer')).toBeVisible();
});

test('an administrator checks growing times and adds a spray', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'programme-administrator@example.com', /home/);
	await page.goto('/hq/crops/list');
	await expect(page.getByRole('heading', { name: 'Avocado' })).toBeVisible();
	await expectEasyPage(page);
	await shot('crops-list');
	await page.getByRole('button', { name: 'New crop' }).click();
	await page.getByLabel('Name', { exact: true }).fill(`Beetroot ${info.project.name}`);
	await page.getByRole('button', { name: 'Save the crop' }).click();
	await expect(page.getByText('Write the days until the first harvest.')).toBeVisible();
	await page.getByLabel('Days until the first harvest').fill('70');
	await page.getByLabel('It gives for how many weeks?').fill('4');
	await expectEasyPage(page);
	await shot('crop-form');
	await page.getByRole('button', { name: 'Save the crop' }).click();
	await expect(page.getByText('Saved as a draft')).toBeVisible();
	await page.getByLabel('Name on the bottle').fill(`Bottle ${info.project.name}`);
	await page.getByLabel('Waiting days').fill('14');
	await page.getByRole('button', { name: 'Add', exact: true }).click();
	await expect(page.getByText(`Bottle ${info.project.name}`)).toBeVisible();
});

test('the photo AI gives ideas, the officer decides, and the farmer sees the officer', async ({
	page,
}, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const who = { computer: 'Nomsa Dlamini', tablet: 'Gogo Maseko', 'small phone': 'Bheki Mthembu' }[
		info.project.name
	];
	await signIn(page, 'field-officer@example.com', /home/);
	await page.goto('/hq/crops/problems');
	const card = page
		.getByRole('listitem')
		.filter({ has: page.getByRole('link', { name: who, exact: true }), hasText: 'Brown rings' });
	await card.getByRole('button', { name: 'What could it be?' }).click();
	await card.getByRole('button', { name: 'Yes, a person' }).click();
	await expect(card.getByText('Then it stays here.')).toBeVisible();
	await page.reload();
	await card.getByRole('button', { name: 'What could it be?' }).click();
	await expect(card.getByText('Look at the photo. Is a person in it?')).toBeVisible();
	await expectEasyPage(page);
	await shot('photo-ask');
	await card.getByRole('button', { name: 'No, only the plant' }).click();
	await expect(card.getByText('It can be wrong. What do you see?')).toBeVisible({ timeout: 20_000 });
	await expect(card.getByText('Example, not real')).toBeVisible();
	await expectEasyPage(page);
	await shot('photo-ideas');
	await card.getByRole('button', { name: /^Early blight/ }).click();
	const answer = card.getByRole('textbox');
	await expect(answer).toHaveValue('It looks like early blight. ');
	await card.getByRole('button', { name: /^Septoria leaf spot/ }).click();
	await expect(answer).toHaveValue('It looks like septoria leaf spot. ');
	await answer.press('End');
	await answer.pressSequentially('Take the sick leaves off.');
	await expect(card.getByText('Sipho checked it.')).toBeVisible();
	await expectEasyPage(page);
	await shot('photo-checked');
	await card.getByRole('button', { name: 'Send the answer' }).click();
	await expect(page.getByText('The farmer sees your answer')).toBeVisible();
	// Nobody asks a service that does not know the crop.
	await expect(
		page
			.getByRole('listitem')
			.filter({ hasText: 'Jabu Ndlovu' })
			.getByText('It does not know this crop yet.'),
	).toBeVisible();
});

test('an administrator sees if the photo AI is worth it', async ({ page }, info) => {
	await signIn(page, 'programme-administrator@example.com', /home/);
	await page.goto('/hq/photo-ai');
	await expect(page.getByRole('heading', { name: 'It does not know these' })).toBeVisible();
	await page.getByLabel('At most in a month').fill('300');
	await page.getByRole('button', { name: 'Save the limit' }).click();
	await expect(page.getByText('The limit is saved')).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'photo-ai', info.project.name);
});
