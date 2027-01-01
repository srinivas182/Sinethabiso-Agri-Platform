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
