import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

test('a visitor understands the website and asks for a demo', async ({ page }, info) => {
	const problems: string[] = [];
	page.on('console', (message) => message.type() === 'error' && problems.push(message.text()));
	page.on('pageerror', (error) => problems.push(error.message));
	await page.goto('/');
	await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'landing', info.project.name);

	await page.getByRole('region', { name: 'This phone works. Touch Harvest.' }).scrollIntoViewIfNeeded();
	await page.getByRole('button', { name: 'Harvest', exact: true }).click();
	await expect(page.getByText('Thandi, is this right?')).toBeVisible();
	await expectEasyPage(page);
	await page.getByRole('button', { name: 'Yes', exact: true }).click();
	await expect(page.getByText('Your slip is here')).toBeVisible();
	await expectEasyPage(page);

	await page.getByRole('button', { name: /^Region 6/ }).click();
	await expect(page.getByText('Two wards have not reported since Monday.')).toBeVisible();

	const form = page.locator('form');
	await form.getByRole('button', { name: 'Book a demo' }).click();
	await expect(page.getByText('Write your name.')).toBeVisible();
	await expect(page.getByLabel('Your name')).toBeFocused();
	await expect(page.getByText('Choose how many farmers.')).toBeVisible();
	await expectEasyPage(page);
	await page.getByLabel('Your name').fill('Naledi');
	await page.getByLabel('Organisation').fill('Green Valley Growers');
	await page.getByLabel('Phone number or email').fill('082 123 4567');
	await page.getByText('Up to 5,000').click();
	await form.getByRole('button', { name: 'Book a demo' }).click();
	await expect(page.getByRole('heading', { name: 'Thank you. We will contact you.' })).toBeVisible();
	await picture(page, 'landing-thanks', info.project.name);
	expect(problems).toEqual([]);

	await signIn(page);
	await page.goto('/hq/demo-requests');
	await expect(page.getByText('Green Valley Growers').first()).toBeVisible();
	await picture(page, 'demo-requests', info.project.name);
});

test("Thandi's story plays by itself and can be stopped", async ({ page }) => {
	await page.goto('/');
	await page.getByRole('button', { name: "Follow Thandi's harvest" }).click();
	const now = page.locator('[aria-current="step"]');
	await expect(now).toContainText('Seedlings');
	await expect(now).toContainText('Growing', { timeout: 6000 });
	await page.getByRole('button', { name: 'Pause' }).click();
	await expect(page.getByRole('button', { name: 'Play' })).toBeVisible();
});

test('a light menu colour is stopped and repaired in one press', async ({ page }, info) => {
	await signIn(page);
	await page.goto('/hq/brand');
	await page.getByLabel('Menu colour', { exact: true }).fill('#FFC01F');
	await expect(page.getByText('This colour is too light to read.')).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'brand-light', info.project.name);
	await page.getByRole('button', { name: 'Make it darker' }).click();
	await expect(page.getByText('This colour is too light to read.')).toBeHidden();
});

test('the speaker button reads the screen, and is not shown without a voice', async ({
	page,
	context,
}, info) => {
	await page.goto('/');
	await expect(page.getByRole('button', { name: 'Listen' })).toBeHidden();

	// A browser with an English voice, like almost every phone.
	const phone = await context.newPage();
	await phone.addInitScript(() => {
		const said: string[] = [];
		Object.assign(window, { said });
		Object.defineProperty(window, 'speechSynthesis', {
			value: {
				getVoices: () => [{ lang: 'en-ZA', name: 'Test' }],
				speak: (words: { text: string }) => said.push(words.text),
				cancel: () => {},
			},
		});
		Object.assign(window, {
			SpeechSynthesisUtterance: class {
				constructor(public text: string) {}
			},
		});
	});
	await phone.goto('/');
	await phone.getByRole('button', { name: 'Listen' }).click();
	expect(await phone.evaluate(() => (window as unknown as { said: string[] }).said)).toEqual([
		'Touch a picture. Seedlings, harvest, my money, or sell.',
	]);
	await expect(phone.getByRole('button', { name: 'Stop' })).toBeVisible();
	await phone.getByRole('button', { name: 'Stop' }).click();
	await expectEasyPage(phone);
	await picture(phone, 'landing', info.project.name);
	await phone.close();
});
