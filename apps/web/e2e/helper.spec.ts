import { expect, type Page, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

/** A browser with ears and a voice. The test decides what was said. */
async function withVoice(page: Page) {
	await page.addInitScript(() => {
		const all = window as unknown as Record<string, unknown>;
		all.spoken = [];
		all.SpeechRecognition = class {
			lang = '';
			onresult: ((event: unknown) => void) | null = null;
			onend: (() => void) | null = null;
			onerror: ((event: unknown) => void) | null = null;
			start() {
				all.heardIn = this.lang;
				const words = sessionStorage.getItem('say');
				if (words) setTimeout(() => this.onresult?.({ results: [[{ transcript: words }]] }), 200);
			}
			stop() {
				this.onend?.();
			}
			abort() {}
		};
		Object.defineProperty(window, 'speechSynthesis', {
			value: {
				getVoices: () => [{ lang: 'en-ZA', name: 'Test' }],
				addEventListener() {},
				removeEventListener() {},
				cancel() {},
				speak(one: { text: string; onend?: () => void }) {
					(all.spoken as string[]).push(one.text);
					setTimeout(() => one.onend?.(), 20);
				},
			},
		});
		all.SpeechSynthesisUtterance = class {
			constructor(public text: string) {}
		};
	});
}
const say = (page: Page, words: string) => page.evaluate((one) => sessionStorage.setItem('say', one), words);

test('a farmer speaks and hears a checked sentence', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await withVoice(page);
	await signIn(page, 'farmer@example.com', /home/);
	await expect(page.getByRole('link', { name: 'Ask', exact: true })).toBeVisible();
	await expectEasyPage(page);
	await shot('home');
	await page.getByRole('link', { name: 'Ask', exact: true }).click();
	await expect(page.getByRole('button', { name: 'Press and speak' })).toBeVisible();
	await expectEasyPage(page);
	await shot('ask');

	await say(page, 'My birds pant in the sun');
	await page.getByRole('button', { name: 'Press and speak' }).click();
	await expect(page.getByRole('heading', { name: 'May this phone listen?' })).toBeVisible();
	await expectEasyPage(page);
	await shot('may-listen');
	await page.getByRole('button', { name: 'Yes' }).click();
	await expect(page.getByText('My birds pant in the sun')).toBeVisible();
	await shot('listening');
	await page.getByRole('button', { name: 'Stop' }).click();
	const answer = page.getByRole('region', { name: 'My questions' });
	await expect(answer).toContainText('Chickens suffer in the heat.', { timeout: 15_000 });
	await expect(answer).toContainText('Checked by Demo');
	await expectEasyPage(page);
	await shot('answer');
	// Who spoke hears the answer without touching anything.
	expect(await page.evaluate(() => (window as unknown as { spoken: string[] }).spoken.join(' '))).toContain(
		'Chickens suffer',
	);
	await page.getByRole('button', { name: 'Yes' }).click();
	await expect(page.getByText('Good. Thank you.')).toBeVisible();

	await page.getByRole('button', { name: 'Ask something else' }).click();
	await page.getByRole('button', { name: 'When do I get my money?' }).first().click();
	await expect(answer).toContainText('R ', { timeout: 15_000 });
	await expectEasyPage(page);
	await shot('money');
});

test('danger and medicine go to a person', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'farmer@example.com', /home/);
	await page.goto('/my/ask');
	const write = async (words: string) => {
		await page.getByLabel('Write your question').fill(words);
		await page.getByRole('button', { name: 'Ask this' }).click();
	};
	const own = page.getByRole('button', { name: 'Write your question' });
	await expect(own.or(page.getByLabel('Write your question')).first()).toBeVisible();
	if (await own.count()) await own.click();
	// Help in danger does not wait for the network.
	await page.route('**/my/ask', (route) => route.abort());
	await write('My child drank the spray');
	await expect(page.getByRole('link', { name: 'Call 112' })).toBeVisible();
	await page.unroute('**/my/ask');
	await page.getByRole('button', { name: 'Ask something else' }).click();
	if (await own.count()) await own.click();
	await write('My child drank the spray');
	await expect(page.getByRole('link', { name: 'Call 112' })).toHaveAttribute('href', 'tel:112');
	await expectEasyPage(page);
	await shot('danger');
	await page.getByRole('button', { name: 'Ask something else' }).click();
	if (await own.count()) await own.click();
	await write(`How many ml of medicine for a sick chicken? ${info.project.name}`);
	await expect(page.getByText('Nobody may guess about this. Your officer will answer you.')).toBeVisible();
	await expectEasyPage(page);
	await shot('person');
	await page.context().clearCookies();

	await signIn(page, 'field-officer@example.com', /home/);
	await page.goto('/hq/questions');
	await expect(page.getByText('Somebody may be in danger. Call at once.')).toBeVisible();
	await expectEasyPage(page);
	await shot('questions');
	const drank = page.getByRole('listitem', { name: 'My child drank the spray' }).first();
	await drank.getByLabel('Your answer').fill('I am on my way. Stay with your child.');
	await drank.getByRole('button', { name: 'Answer', exact: true }).click();
	await expect(page.getByText('The farmer sees your answer now')).toBeVisible();
	const card = page
		.getByRole('list', { name: 'Open questions' })
		.getByRole('listitem', { name: `How many ml of medicine for a sick chicken? ${info.project.name}` });
	await card
		.getByLabel('Your answer')
		.fill('I bring the vet on Friday. Keep the hen alone and give clean water.');
	await card.getByRole('button', { name: 'Answer', exact: true }).click();
	await expect(card).toHaveCount(0);
	await page.context().clearCookies();

	await signIn(page, 'farmer@example.com', /home/);
	await page.goto('/my/ask');
	await page
		.getByRole('button', { name: `sick chicken? ${info.project.name}` })
		.first()
		.click();
	await expect(page.getByText('I bring the vet on Friday.')).toBeVisible();
	await expectEasyPage(page);
	await shot('reply');
});

test('one answer helps everybody after an expert read it', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'programme-administrator@example.com', /home/);
	await page.goto('/hq/questions/answers');
	await expectEasyPage(page);
	await shot('answers');
	const goats = page.getByRole('listitem', { name: 'What do goats eat in winter?' });
	await goats.getByRole('button', { name: /Check|Change/ }).click();
	await expect(page.getByRole('heading', { name: 'Is this right for everybody?' })).toBeVisible();
	await expectEasyPage(page);
	await shot('check');
	await page.getByRole('button', { name: 'Farmers may hear it' }).click();
	await expect(goats).toContainText('Farmers hear it');
	await page.goto('/hq/questions/use');
	await expect(page.getByRole('heading', { name: 'Questions this month' })).toBeVisible();
	await expectEasyPage(page);
	await shot('use');
	await page.getByRole('link', { name: 'Not known' }).click();
	await expect(page.getByRole('link', { name: 'Not known' })).toHaveAttribute('aria-current', 'page');
});

test('a manager asks for a number in plain words', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await signIn(page, 'regional-manager@example.com', /home/);
	await page.goto('/hq/ask');
	await expect(page.getByRole('heading', { name: 'Numbers you can ask for' })).toBeVisible();
	await expectEasyPage(page);
	await shot('office');
	await page.getByLabel('Your question').fill('How many farmers are in Ward 12?');
	await page.getByRole('button', { name: 'Ask', exact: true }).click();
	const answer = page.getByRole('region', { name: 'Answer' });
	await expect(answer).toContainText('farmers are in Ward 12.');
	await expectEasyPage(page);
	await shot('number');
	await page.getByRole('button', { name: 'Who needs help first' }).first().click();
	await expect(answer).toContainText(/help first|is red/);
	await shot('worst');
	await page.getByLabel('Your question').fill('Farmers in Ward 9999');
	await page.getByRole('button', { name: 'Ask', exact: true }).click();
	await expect(answer).toContainText('I found no area with this name where you work.');
	await expectEasyPage(page);
});
