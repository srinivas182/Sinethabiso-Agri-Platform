import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

const photo = {
	name: 'hen.png',
	mimeType: 'image/png',
	buffer: Buffer.from(
		'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAAEklEQVR4nGP4z8CAB+GTG8HSALfKY52fTcuYAAAAAElFTkSuQmCC',
		'base64',
	),
};

test('a farmer counts eggs, feeds the fish, looks at the water and asks for help', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'farmer@example.com', /home/);
	await page.getByRole('link', { name: 'My animals' }).click();
	// On three other farms of the ward many birds died.
	await expect(page.getByText('Animals die on farms near you.')).toBeVisible();
	const hens = page.getByRole('region', { name: 'Laying hens' });
	const fish = page.getByRole('region', { name: 'Tilapia' });
	await expectEasyPage(page);
	await shot('my-animals');
	await hens.getByRole('button', { name: 'Eggs' }).click();
	await expect(page.getByRole('button', { name: 'Send' })).toBeDisabled();
	await page.getByRole('button', { name: '+ 30' }).click();
	await page.getByRole('button', { name: '+ 10' }).click();
	await page.getByRole('button', { name: '+', exact: true }).click();
	await expect(page.getByText('41', { exact: true })).toBeVisible();
	await expectEasyPage(page);
	await shot('my-eggs');
	await page.getByRole('button', { name: 'Send' }).click();
	await expect(page.getByText('Thank you. It is written down.')).toBeVisible();
	await expect(hens.getByText(/\d+ eggs today/)).toBeVisible();

	const feed = fish.getByRole('button', { name: /^(Feed|Fed today)$/ });
	if (await feed.isEnabled()) await feed.click();
	await expect(fish.getByRole('button', { name: 'Fed today' })).toBeVisible();
	await fish.getByRole('button', { name: 'Water' }).click();
	await page.getByRole('button', { name: 'Dark green' }).click();
	await expectEasyPage(page);
	await shot('my-water');
	await page.getByRole('button', { name: 'Send' }).click();
	await expect(page.getByText('Thank you. It is written down.')).toBeVisible();

	await hens.getByRole('button', { name: 'I need help' }).click();
	await page.getByRole('button', { name: 'Cough' }).click();
	await page.getByLabel('Photo of the animals').setInputFiles(photo);
	await expectEasyPage(page);
	await shot('my-sick');
	await page.getByRole('button', { name: 'Send' }).click();
	await expect(page.getByText('We got it. Your field officer looks at it.')).toBeVisible();
});

test('a field officer adds hens, writes a medicine and is warned about deaths', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const at = info.project.name;
	await signIn(page, 'field-officer@example.com', /home/);
	await page.goto('/hq/farmers?search=Zanele');
	await page.getByRole('link', { name: /Zanele Khumalo/ }).click();
	await page.getByRole('link', { name: /animals/ }).click();
	await expect(page.getByText('Time for the vaccine Example vaccine').first()).toBeVisible();
	await page.getByRole('button', { name: 'Add animals' }).click();
	await expectEasyPage(page);
	await shot('animals-choose');
	await page.getByRole('button', { name: 'Village hens' }).click();
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	await expect(page.getByText('Write how many.')).toBeVisible();
	await page.getByLabel('How many?').fill('30');
	await page.getByLabel('How many weeks old are they?').fill('40');
	await page.getByLabel('Name of the house, if you like').fill(at);
	await expectEasyPage(page);
	await shot('animals-form');
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	const hens = page
		.getByRole('listitem')
		.filter({ has: page.getByRole('heading', { name: new RegExp(`village hens, ${at}$`) }) });
	await expect(hens.getByText('No eggs written down today')).toBeVisible();

	await hens.getByRole('button', { name: 'Medicine' }).click();
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	await expect(page.getByText('Write the name on the label.')).toBeVisible();
	await page.getByLabel('Which one?').selectOption('Example powder');
	await expect(page.getByLabel('Waiting days for eggs')).toHaveValue('7');
	await expectEasyPage(page);
	await shot('medicine');
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	await expect(hens.getByText(/Do not eat or sell the eggs before/)).toBeVisible();

	await hens.getByRole('button', { name: 'Eggs' }).click();
	await expect(page.getByText(/There is medicine in these eggs until/)).toBeVisible();
	await page.getByLabel('Eggs', { exact: true }).fill('12');
	await expectEasyPage(page);
	await shot('eggs-throw');
	await page.getByRole('button', { name: 'Write down and throw away' }).click();
	await expect(hens.getByText('12 eggs, thrown away')).toBeVisible();
	await hens.getByRole('button', { name: 'Died' }).click();
	await page.getByLabel('Birds').fill('31');
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	await expect(page.getByText('There are only 30 now. Look at the number again.')).toBeVisible();
	await page.getByLabel('Birds').fill('3');
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	await expect(hens.getByText('3 died this week. That is too many.')).toBeVisible();
	await expectEasyPage(page);
	await shot('animals-farm');
});

test('the office sees the alarm, the eggs that come and who needs help', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'ward-manager@example.com', /home/);
	await page.goto('/hq/crops');
	await page.getByRole('navigation', { name: 'What comes' }).getByRole('link', { name: /Eggs/ }).click();
	await expect(page.getByRole('heading', { name: /Ward 12: many birds die on \d farms/ })).toBeVisible();
	await expect(page.getByRole('heading', { name: 'By week' })).toBeVisible();
	await expectEasyPage(page);
	await shot('outlook');
	await page.getByRole('button', { name: 'This is solved' }).click();
	await page.getByRole('button', { name: 'Close the alarm' }).click();
	await expect(page.getByText('Write what was done.')).toBeVisible();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Close', exact: true }).click();
	await page.getByRole('link', { name: /for help with animals/ }).click();
	await expect(page.getByRole('heading', { name: /Too many died/ }).first()).toBeVisible();
	await expectEasyPage(page);
	await shot('animal-help');
	await page.goto('/hq/farmers?search=Nomsa');
	await page.getByRole('link', { name: /Nomsa Dlamini/ }).click();
	await page.getByRole('link', { name: /animals/ }).click();
	await expect(page.getByText('Far fewer eggs than last week.')).toBeVisible();
	await shot('fewer-eggs');
});

test('an administrator checks the numbers, writes the plan of the vet and adds a medicine', async ({
	page,
}, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const at = info.project.name;
	await signIn(page, 'programme-administrator@example.com', /home/);
	await page.goto('/hq/animals/list');
	await expect(page.getByRole('heading', { name: 'Catfish' })).toBeVisible();
	await expectEasyPage(page);
	await shot('animals-list');
	await page.getByRole('button', { name: 'New animals' }).click();
	await page.getByLabel('Name', { exact: true }).fill(`Quails ${at}`);
	await page.getByLabel('They lay from week').fill('7');
	await page.getByLabel('until week').fill('5');
	await page.getByLabel('Eggs a day from 100 hens, at their best').fill('80');
	await page.getByLabel('Eggs a day from 100 hens, at the end').fill('50');
	await page.getByLabel('Warn when more than this die from 100 in a week').fill('2');
	await page.getByRole('button', { name: 'Add a vaccine' }).click();
	await page.getByLabel('Day of life').fill('10');
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	await expect(page.getByText('Write until which week they lay.')).toBeVisible();
	await expect(page.getByText('Write the name of the vaccine.')).toBeVisible();
	await expectEasyPage(page);
	await shot('animals-kind');
	await page.getByLabel('until week').fill('50');
	await page.getByLabel('Vaccine', { exact: true }).fill('From the vet');
	await page.getByRole('button', { name: 'Save', exact: true }).click();
	await expect(page.getByText('Saved as a draft')).toBeVisible();
	await page.getByLabel('Name on the label').fill(`A very long name of a powder for ${at}`);
	await page.getByLabel('Waiting days for eggs').fill('3');
	await page.getByLabel('Waiting days for meat').fill('10');
	await page.getByRole('button', { name: 'Add', exact: true }).click();
	await expect(page.getByText(`A very long name of a powder for ${at}`)).toBeVisible();
	await expectEasyPage(page);
});
