import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

const names = { computer: 'one', tablet: 'two', 'small phone': 'three' } as Record<string, string>;

test('a trainer plans a day, marks who came and sees who still needs the lesson', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'trainer@example.com', /home/);
	await page.goto('/hq/training');
	await expect(page.getByRole('heading', { name: 'Farmers who still need a lesson' })).toBeVisible();
	await expect(page.getByRole('link', { name: /Strong maize from the start/ })).toBeVisible();
	await expectEasyPage(page);
	await shot('training');

	await page.getByRole('link', { name: /Strong maize from the start/ }).click();
	await expect(page.getByText('Zanele Khumalo')).toBeVisible();
	await expectEasyPage(page);
	await shot('training-need');
	await page.getByRole('link', { name: 'Plan a day for them' }).click();
	await expect(page.getByRole('radio', { name: /Strong maize/ })).toBeChecked();
	await page.getByRole('button', { name: 'Save the day' }).click();
	await expect(page.getByText('Write where it is.')).toBeVisible();
	await page.getByLabel('Where?').fill(`Hall ${names[info.project.name]}`);
	await expectEasyPage(page);
	await shot('training-plan');
	await page.getByRole('button', { name: 'Save the day' }).click();

	await expect(page.getByText(`Hall ${names[info.project.name]}, Ward 12`)).toBeVisible();
	const nomsa = page.getByRole('button', { name: /Nomsa Dlamini/ });
	await nomsa.click();
	await expect(nomsa).toHaveAttribute('aria-pressed', 'true');
	await page.getByRole('button', { name: /Jabu Ndlovu/ }).click();
	await expect(page.getByText('2 came. Touch each farmer who is here.')).toBeVisible();
	await expectEasyPage(page);
	await shot('training-day');
	await page.getByRole('button', { name: 'The training is finished' }).click();
	await expect(page.getByText('Well done. The training is finished')).toBeVisible();
});

test('a manager of many wards sees where to send a trainer first', async ({ page }, info) => {
	await signIn(page, 'regional-manager@example.com', /home/);
	await page.goto('/hq/training');
	await page.getByRole('link', { name: /Plant your seedlings well/ }).click();
	await expect(page.getByText(/farmers still need it. Start with Ward 12/)).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'training-wards', info.project.name);
	await page.getByRole('link', { name: /Ward 12/ }).click();
	await expect(page.getByText('Zanele Khumalo')).toBeVisible();
});

test('a farmer learns with pictures, answers and gets a certificate', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'farmer@example.com', /home/);
	await expectEasyPage(page);
	await shot('farmer-home');
	await page.getByRole('link', { name: 'My lessons' }).click();
	await expect(page.getByRole('heading', { name: 'My lessons' })).toBeVisible();
	await expectEasyPage(page);
	await shot('farmer-lessons');
	await page.getByRole('link', { name: /Clean eggs sell better/ }).click();
	await expectEasyPage(page);
	await shot('lesson-start');
	await page.getByRole('button', { name: 'Start' }).click();
	await expect(page.getByText('Fetch the eggs two times a day, or more when it is hot.')).toBeVisible();
	await expectEasyPage(page);
	await shot('lesson-step');
	for (let n = 0; n < 5; n++) await page.getByRole('button', { name: 'Next' }).click();

	await expect(page.getByText('How often do you fetch eggs?')).toBeVisible();
	await page.getByRole('button', { name: 'When the truck comes' }).click();
	await expect(page.getByText('Not this one. Look again.')).toBeVisible();
	await expectEasyPage(page);
	await shot('lesson-wrong');
	await page.getByRole('button', { name: 'Two times a day' }).click();
	await expect(page.getByText('Yes, that is right')).toBeVisible();
	await shot('lesson-right');
	await page.getByRole('button', { name: 'Next' }).click();
	await page.getByRole('button', { name: 'Keep it apart' }).click();
	await page.getByRole('button', { name: 'Next' }).click();
	await page.getByRole('button', { name: 'In a cool place' }).click();
	await page.getByRole('button', { name: 'Next' }).click();
	await expect(page.getByText('Well done!')).toBeVisible();
	await expect(page.getByText('2 of 3 right')).toBeVisible();
	await expectEasyPage(page);
	await shot('lesson-done');
	await page.getByRole('link', { name: 'Your certificate' }).click();
	await expect(page.getByText('knows this lesson')).toBeVisible();
	await expectEasyPage(page);
	await shot('certificate');

	const number = await page.getByText(/^C-\w{4}-\w{4}$/).innerText();
	await page.context().clearCookies();
	await page.goto(`/certificate/${number}`);
	await expect(page.getByRole('heading', { name: 'This certificate is real' })).toBeVisible();
	await expect(page.getByText('Thandi')).toHaveCount(0);
	await expectEasyPage(page);
	await shot('certificate-check');
});

test('an administrator writes a lesson, adds a video and opens it with a name', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	const title = `Good soil ${names[info.project.name]}`;
	await signIn(page, 'programme-administrator@example.com', /home/);
	await page.goto('/hq/training/lessons');
	await expect(page.getByText('Draft').first()).toBeVisible();
	await expectEasyPage(page);
	await shot('lessons');
	await page.getByRole('link', { name: 'Write a lesson' }).click();
	await page.getByLabel('Name of the lesson').fill(title);
	await page.getByLabel('Step 1: choose a picture').click();
	await page.getByRole('button', { name: 'mulch', exact: true }).click();
	await page.getByRole('button', { name: 'Save the lesson' }).click();
	await expect(page.getByText('Every step needs a text.').first()).toBeVisible();
	await page.getByLabel('Step 1', { exact: true }).fill('Feel the soil with your hand.');
	await page.getByLabel('Question 1', { exact: true }).fill('What do you feel?');
	await page.getByLabel('Answer 1', { exact: true }).fill('The sun');
	await page.getByLabel('Answer 2', { exact: true }).fill('The soil');
	await page.getByRole('radio', { name: 'Right' }).nth(1).check();
	await expectEasyPage(page);
	await shot('lesson-edit');
	await page.getByRole('button', { name: 'Save the lesson' }).click();
	await expect(page.getByRole('heading', { name: title, level: 1 })).toBeVisible();

	// A tiny real video. It is a blue square and no sign language.
	const upload = { name: 'film.webm', mimeType: 'video/webm', buffer: readFileSync('e2e/film.webm') };
	await page.getByLabel('South African Sign Language', { exact: true }).setInputFiles(upload);
	await expect(page.getByText('The video is saved')).toBeVisible();
	await expect(page.getByRole('button', { name: 'Sign language', exact: true })).toBeVisible();
	await page.getByRole('button', { name: 'Show to farmers' }).click();
	await page.getByLabel('Name', { exact: true }).fill('Dr Mokoena');
	await page.getByRole('dialog').getByRole('button', { name: 'Show to farmers' }).click();
	await expect(page.getByText('Farmers learn this now. Checked by Dr Mokoena.')).toBeVisible();
	await expectEasyPage(page);
	await shot('lesson-office');

	await page.goto('/hq/training/advice');
	await expect(page.getByRole('heading', { name: 'Advice', level: 1 })).toBeVisible();
	await expectEasyPage(page);
	await shot('advice');
	await page.getByRole('button', { name: 'New advice' }).click();
	await page.getByLabel('What should the farmer do?').fill('Storm is coming. Close the chicken house.');
	await expectEasyPage(page);
	await shot('advice-new');
	await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('Saved as a draft')).toBeVisible();
});
