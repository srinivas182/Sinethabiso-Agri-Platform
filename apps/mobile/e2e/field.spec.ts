import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { type Browser, expect, type Page, test } from '@playwright/test';

const site = process.env.SERVER ?? 'http://127.0.0.1:8010';

async function easy(page: Page, name: string, project: string) {
	await page.evaluate(() => document.fonts.ready);
	// A window that slides in counts when it has arrived.
	await expect(page.locator('[aria-modal]:not([role])')).toHaveCount(0);
	await page.waitForFunction(() =>
		document
			.getAnimations()
			.every((one) => one.playState !== 'running' || one.effect?.getTiming().iterations === Infinity),
	);
	const wrong = await page.evaluate(() => {
		const width = document.documentElement.clientWidth;
		const seen = (element: Element) => {
			const box = element.getBoundingClientRect();
			return box.width > 1 && box.height > 1;
		};
		return {
			small: [...document.querySelectorAll('[role=button],[role=checkbox],input')]
				.filter((one) => seen(one) && one.getBoundingClientRect().height < 46)
				.map((one) => one.outerHTML.slice(0, 120)),
			cut: [...document.querySelectorAll('[dir=auto],[role=button],input')]
				.filter(
					(one) =>
						seen(one) &&
						!one.closest('svg') &&
						(one.getBoundingClientRect().right > width + 1 || one.getBoundingClientRect().left < -1),
				)
				.map((one) => one.textContent?.slice(0, 60)),
		};
	});
	expect(wrong, name).toEqual({ small: [], cut: [] });
	const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).analyze();
	expect(
		axe.violations.map((one) => `${one.id}: ${one.nodes[0]?.html.slice(0, 160)}`),
		name,
	).toEqual([]);
	if (process.env.SHOTS)
		await page.screenshot({ path: `${process.env.SHOTS}/${name}-${project.replace(' ', '-')}.png` });
}
const press = (page: Page, name: string | RegExp) =>
	page
		.getByRole('button', { name, exact: typeof name === 'string' })
		.last()
		.click();
const answer = (page: Page, name: RegExp) => page.getByRole('radio', { name }).click();
const pin = async (page: Page, four: string) => {
	for (const key of four) await page.getByRole('button', { name: key, exact: true }).click();
};

async function signInToOffice(page: Page, email: string) {
	await page.goto(`${site}/sign-in?with=email`);
	await page.getByLabel('Email').fill(email);
	await page.getByLabel('Password', { exact: true }).fill('a-long-test-password');
	await page.getByRole('button', { name: 'Sign in' }).click();
	await page.waitForURL(/home/);
}

/** The manager in the office changes something on the website. */
async function inTheOffice(browser: Browser, name: string, change: Record<string, unknown>) {
	const page = await browser.newPage();
	await signInToOffice(page, 'ward-manager@example.com');
	await page.goto(`${site}/hq/farmers?search=${encodeURIComponent(name)}`);
	await page.getByRole('link', { name: new RegExp(name) }).click();
	await page.waitForURL(/farmers\/[0-9a-f-]{36}/);
	const status = await page.evaluate(async (data) => {
		const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
		const answer = await fetch(location.pathname, {
			method: 'PUT',
			redirect: 'manual',
			headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
			body: JSON.stringify(data),
		});
		return answer.type === 'opaqueredirect';
	}, change);
	expect(status).toBe(true);
	await page.close();
}

test('a day in the field without network', async ({ page, context, browser }, info) => {
	const at = info.project.name;
	const look = (name: string) => easy(page, name, at);
	const farmer = `${at === 'tablet' ? 'Mbali' : 'Sindi'} ${['Buthelezi', 'Khoza', 'Ngubane'][info.retry]}`;
	const problems: string[] = [];
	page.on('pageerror', (error) => problems.push(error.message));

	await page.goto('/');
	await expect(page.getByRole('heading', { name: 'What is your phone number?' })).toBeVisible();
	await look('sign-in');
	await page.getByLabel('Phone number').fill('082 000 0002');
	await press(page, 'Next');
	const demo = page.getByText(/The numbers are \d{6}/);
	await expect(demo).toBeVisible();
	await page.getByLabel('The 6 numbers').fill((await demo.innerText()).slice(-6));
	await expect(page.getByRole('heading', { name: 'Choose 4 numbers' })).toBeVisible();
	await pin(page, '1234');
	await expect(page.getByText('Everybody guesses this. Choose other numbers.')).toBeVisible();
	await pin(page, '2580');
	await look('pin');
	await pin(page, '2580');
	await expect(page.getByRole('heading', { name: 'Hello, Sipho' })).toBeVisible();
	await expect(page.getByText('Everything is sent')).toBeVisible();
	await look('home');
	await press(page, 'Menu');
	await look('menu');
	await press(page, 'Farmers');
	await expect(page.getByText('Nomsa Dlamini')).toBeVisible();
	await look('farmers');

	// The network is gone.
	await context.setOffline(true);
	await expect(page.getByText('No network. All is safe')).toBeVisible();
	await press(page, 'Back');
	await press(page, 'Add a farmer');
	await page.getByLabel('Name and surname').fill('Nomsa Dlamin');
	await press(page, 'Next');
	await expect(page.getByRole('heading', { name: 'Is it one of these?' })).toBeVisible();
	await look('double');
	await press(page, 'Close');
	await page.getByLabel('Name and surname').fill(farmer);
	await press(page, 'Next');
	await page.getByRole('checkbox', { name: 'Vegetables' }).click();
	await page.getByRole('checkbox', { name: 'Chickens' }).click();
	await look('new-kinds');
	await press(page, 'Next');
	await press(page, 'Children: one more');
	await answer(page, /^Woman$/);
	await look('new-home');
	await press(page, 'Next');
	await answer(page, /^Yes: May we keep a photo/);
	await answer(page, /^Yes: May we keep the place/);
	await answer(page, /^Yes: May we send/);
	await answer(page, /^No: May we show/);
	await expect(page.getByText('The place is found')).toBeVisible();
	await look('new-consent');
	await press(page, 'Next');
	await look('new-photo');
	// In the browser the camera is a file. The phone makes it small and sends it later.
	const camera = page.waitForEvent('filechooser');
	await press(page, 'Take a photo');
	await (await camera).setFiles('assets/icon.png');
	await expect(page.getByRole('button', { name: 'Take it again' })).toBeVisible();
	await press(page, 'Save');
	await expect(page.getByRole('heading', { name: `${farmer} is saved` })).toBeVisible();
	await expect(page.getByText('Safe on this phone. It is sent when there is network.')).toBeVisible();
	await look('saved');

	// The app is closed and opened again, still without network.
	await context.setOffline(false);
	await context.route('**/api/**', (route) => route.abort());
	await page.reload();
	await expect(page.getByRole('heading', { name: 'Your 4 numbers' })).toBeVisible();
	await pin(page, '1111');
	await expect(page.getByText('Not right. You can try 4 more times.')).toBeVisible();
	await pin(page, '2580');
	await press(page, /farmers$|On this phone, also without network/);
	await page.getByLabel('Name, phone or number').fill(farmer.slice(0, 5));
	await expect(page.getByText(farmer)).toBeVisible();

	// Sipho and the office change the same thing at the same time.
	await page.getByLabel('Name, phone or number').fill('Bheki');
	await press(page, 'Bheki Mthembu');
	await press(page, 'Change');
	await press(page, 'Adults: one more');
	await look('change');
	await press(page, 'Save');
	await inTheOffice(browser, 'Bheki Mthembu', { adults: (at === 'tablet' ? 8 : 5) + info.retry * 11 });

	// The network is back.
	await context.unroute('**/api/**');
	await press(page, /waiting to go|All is safe/);
	await look('outbox');
	await press(page, 'Send now');
	await expect(page.getByRole('heading', { name: 'Bheki Mthembu: which one is right?' })).toBeVisible();
	await look('conflict');
	await press(page, 'Theirs is right');
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible();
	await look('sent');

	// It is in the office, once, with the number on the phone.
	await press(page, 'Back');
	await press(page, /farmers\. On this phone/);
	await page.getByLabel('Name, phone or number').fill(farmer);
	await press(page, farmer);
	await expect(page.getByText(/^T-[2-9A-Z]{4}-[2-9A-Z]{4}$/)).toBeVisible();
	await expect(page.getByText('Photo is sent')).toBeVisible();
	await look('farmer');
	const manager = await browser.newPage();
	await signInToOffice(manager, 'ward-manager@example.com');
	await manager.goto(`${site}/hq/farmers?search=${encodeURIComponent(farmer)}`);
	await expect(manager.getByRole('link', { name: new RegExp(farmer) })).toHaveCount(1);
	await manager.getByRole('link', { name: new RegExp(farmer) }).click();
	await expect
		.poll(() =>
			manager.evaluate(() =>
				[...document.images].some((one) => /photo/.test(one.src) && one.naturalWidth > 0),
			),
		)
		.toBe(true);
	if (process.env.SHOTS) await manager.screenshot({ path: `${process.env.SHOTS}/web-arrived.png` });
	await manager.close();
	expect(problems).toEqual([]);

	// The phone is lost: one button in the office, and everything on it is gone.
	const office = await browser.newPage();
	await signInToOffice(office, 'field-officer@example.com');
	await office.goto(`${site}/me`);
	await expect(office.getByRole('heading', { name: 'Phones with the app' })).toBeVisible();
	if (process.env.SHOTS) await office.screenshot({ path: `${process.env.SHOTS}/web-phones.png` });
	await office.getByRole('button', { name: 'It is lost' }).first().click();
	await office.getByRole('button', { name: 'Close this phone' }).click();
	await expect(office.getByText('Erases when online').first()).toBeVisible();
	await office.close();
	await press(page, 'Everything is sent');
	await press(page, 'Look for news');
	await expect(page.getByText(/This phone was closed, and everything on it is erased/)).toBeVisible();
	await look('erased');
});

test('a training day without network', async ({ page, context, browser }, info) => {
	const at = info.project.name;
	const look = (name: string) => easy(page, name, at);
	const problems: string[] = [];
	page.on('pageerror', (error) => problems.push(error.message));

	// The office adds a video to a lesson. It is a blue square and no sign language.
	const office = await browser.newPage();
	await signInToOffice(office, 'programme-administrator@example.com');
	await office.goto(`${site}/hq/training/lessons`);
	await office.getByRole('link', { name: /Clean hands, clean food/ }).click();
	await office.getByLabel('South African Sign Language', { exact: true }).setInputFiles({
		name: 'film.webm',
		mimeType: 'video/webm',
		buffer: readFileSync('../web/e2e/film.webm'),
	});
	await expect(office.getByText('The video is saved')).toBeVisible();
	await office.close();

	await page.goto('/');
	await page.getByLabel('Phone number').fill('082 000 0003');
	await press(page, 'Next');
	const demo = page.getByText(/The numbers are \d{6}/);
	await expect(demo).toBeVisible();
	await page.getByLabel('The 6 numbers').fill((await demo.innerText()).slice(-6));
	await pin(page, '2580');
	await pin(page, '2580');
	await expect(page.getByRole('heading', { name: 'Hello, Lerato' })).toBeVisible();
	await expect(page.getByText('Everything is sent')).toBeVisible();
	// A trainer changes nothing about farmers.
	await expect(page.getByRole('button', { name: 'Add a farmer' })).toHaveCount(0);
	await look('trainer-home');
	await press(page, 'Menu');
	await press(page, 'Training');
	await expect(page.getByRole('heading', { name: 'Who still needs a lesson' })).toBeVisible();
	await look('training');
	await press(page, 'All lessons');
	await look('lessons');
	await press(page, /^Clean hands, clean food/);
	await expect(page.getByText('1 MB')).toBeVisible();
	await press(page, 'Sign language');
	await expect(page.getByRole('button', { name: 'Close the video' })).toBeVisible();
	await look('film');
	await press(page, 'Close the video');
	await expect(page.getByText('1 MB')).toHaveCount(0);

	// The network is gone. The video stays.
	await context.setOffline(true);
	await press(page, 'Sign language');
	await expect(page.getByRole('button', { name: 'Close the video' })).toBeVisible();
	await press(page, 'Close the video');
	await look('lesson-start');
	await press(page, 'Back');
	await press(page, 'Back');
	await press(page, 'Plan a training day');
	await press(page, 'Save the day');
	await expect(page.getByText('Choose a lesson.')).toBeVisible();
	await answer(page, /Clean eggs sell better/);
	await page.getByLabel('Where?').fill(`Church ${at}`);
	await look('plan');
	await press(page, 'Save the day');
	await expect(page.getByText('Touch each farmer who is here')).toBeVisible();
	await page.getByRole('checkbox', { name: 'Gogo Maseko' }).click();
	await page.getByRole('checkbox', { name: 'Nomsa Dlamini' }).click();
	await page.getByRole('checkbox', { name: 'Zanele Khumalo' }).click();
	await page.getByRole('checkbox', { name: 'Zanele Khumalo' }).click();
	await expect(page.getByRole('img', { name: '2 came' })).toBeVisible();
	await look('day');
	await press(page, 'The training is finished');
	await expect(page.getByRole('button', { name: 'Open the list again' })).toBeVisible();

	// Gogo answers the questions on the phone of the trainer.
	await press(page, 'Menu');
	await press(page, 'Farmers');
	await press(page, 'Gogo Maseko');
	await expect(
		page.getByRole('button', { name: /^Clean eggs sell better\. (Heard it|Learned)/ }),
	).toBeVisible();
	await expect(
		page.getByText('Chickens suffer in the heat. Give cool, clean water and shade.'),
	).toBeVisible();
	await look('farmer-lessons');
	await press(page, /^Clean eggs sell better/);
	await press(page, 'Start');
	await look('lesson-step');
	for (let n = 0; n < 5; n++) await press(page, 'Next');
	await answer(page, /When the truck comes/);
	await expect(page.getByText('Not this one. Look again.')).toBeVisible();
	await look('lesson-wrong');
	await answer(page, /Two times a day/);
	await press(page, 'Next');
	await answer(page, /Keep it apart/);
	await press(page, 'Next');
	await answer(page, /In a cool place/);
	await press(page, 'Next');
	await expect(page.getByText('Well done!')).toBeVisible();
	await look('lesson-done');
	await press(page, 'Okay');
	await expect(page.getByRole('button', { name: 'Clean eggs sell better. Learned' })).toBeVisible();
	await press(page, /All is safe/);
	await look('training-outbox');

	// The network is back, and the office sees all of it.
	await context.setOffline(false);
	await press(page, 'Send now');
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible();
	const manager = await browser.newPage();
	await signInToOffice(manager, 'trainer@example.com');
	await manager.goto(`${site}/hq/training?show=past`);
	await manager.getByRole('link', { name: new RegExp(`Church ${at}`) }).click();
	await expect(manager.getByText('2 farmers came.')).toBeVisible();
	await manager.goto(`${site}/hq/farmers?search=Gogo`);
	await manager.getByRole('link', { name: /Gogo Maseko/ }).click();
	await expect(manager.getByRole('link', { name: 'Certificate' })).toBeVisible();
	if (process.env.SHOTS)
		await manager.screenshot({ path: `${process.env.SHOTS}/web-farmer-lessons.png`, fullPage: true });
	await manager.close();
	expect(problems).toEqual([]);
});

test('a day on a farm without network', async ({ page, context, browser }, info) => {
	const at = info.project.name;
	const look = (name: string) => easy(page, name, at);
	const plot = `River ${at} ${info.retry}`;
	const problems: string[] = [];
	page.on('pageerror', (error) => problems.push(error.message));

	await page.goto('/');
	await page.getByLabel('Phone number').fill('082 000 0004');
	await press(page, 'Next');
	const demo = page.getByText(/The numbers are \d{6}/);
	await expect(demo).toBeVisible();
	await page.getByLabel('The 6 numbers').fill((await demo.innerText()).slice(-6));
	await pin(page, '2580');
	await pin(page, '2580');
	await expect(page.getByText('Everything is sent')).toBeVisible();

	// The network is gone. What the farmers heard by SMS is on the phone.
	await context.setOffline(true);
	await press(page, /^What farmers were told/);
	await expect(page.getByText(/^We buy spinach on Friday/)).toBeVisible();
	await look('told');
	await press(page, 'Back');
	await press(page, 'Menu');
	await press(page, 'Farmers');
	await press(page, 'Nomsa Dlamini');
	await expect(page.getByText('Wait: there is spray on the food')).toBeVisible();
	await look('farmer-farm');
	await press(page, 'Farm');
	await expect(page.getByText(/^Do not pick before/).first()).toBeVisible();
	await look('farm');

	// He walks around a square of 100 metres.
	await press(page, 'Add a plot');
	await page.getByLabel('How does the farmer call it?').fill(plot);
	await context.setGeolocation({ latitude: -27.75, longitude: 29.93 });
	await press(page, 'Walk around to measure');
	const walk = [
		[-27.75, 29.9305],
		[-27.75, 29.931015],
		[-27.7495, 29.931015],
		[-27.749102, 29.931015],
		[-27.749102, 29.9305],
		[-27.749102, 29.93],
	];
	for (const [latitude = 0, longitude = 0] of walk) {
		await page.waitForTimeout(400);
		await context.setGeolocation({ latitude, longitude });
	}
	await expect(page.getByText(/^(9\D?9|10\D?0)\d\d m²$/).first()).toBeVisible();
	await look('walk');
	await press(page, 'I am back');
	await look('walked');
	await press(page, 'Save the plot');
	await expect(page.getByText(plot)).toBeVisible();

	// What was planted, and when it comes.
	await press(page, 'Write a planting');
	await look('crops');
	await press(page, 'Spinach');
	await page.getByRole('radio', { name: plot }).click();
	await answer(page, /^6 weeks$/);
	await page.getByLabel('Rows', { exact: true }).fill('10');
	await page.getByLabel('In each row').fill('30');
	await expect(page.getByLabel('How many plants?')).toHaveValue('300');
	await look('planting');
	await press(page, 'Save');
	const spinach = page.getByLabel('Spinach', { exact: true }).filter({ hasText: plot });
	await expect(spinach.getByText('3 weeks to go')).toBeVisible();

	// A spray closes the harvest, and whoever picks is warned.
	await spinach.getByRole('button', { name: /^Care/ }).click();
	await answer(page, /^Spray$/);
	await press(page, 'Save');
	await expect(page.getByText('Write the name on the bottle.')).toBeVisible();
	await page.getByLabel('Name on the bottle').fill('Blue bottle');
	await press(page, 'Save');
	await expect(page.getByText('Write the waiting days on the bottle.')).toBeVisible();
	await page.getByLabel('Waiting days on the bottle').fill('5');
	await look('spray');
	await press(page, 'Save');
	await expect(spinach.getByText(/^Do not pick before/).first()).toBeVisible();
	await spinach.getByRole('button', { name: /^Picked/ }).click();
	await press(page, '+ 10');
	await press(page, '+ 5');
	await expect(page.getByLabel('Kg', { exact: true })).toHaveValue('15');
	await look('too-early');
	await press(page, 'It was picked too early');
	await expect(spinach.getByText('15 kg picked, too early')).toBeVisible();

	// Something eats the leaves.
	await spinach.getByRole('button', { name: /^Problem/ }).click();
	await answer(page, /^Worms$/);
	const camera = page.waitForEvent('filechooser');
	await press(page, 'Photo of the plant');
	await (await camera).setFiles('assets/icon.png');
	await expect(page.getByRole('button', { name: 'The photo is ready' })).toBeVisible();
	// The photo AI does not know spinach, so nobody is asked.
	await expect(page.getByRole('checkbox', { name: /^Ask the photo AI/ })).toHaveCount(0);
	await look('problem');
	await press(page, 'Ask for help');
	await expect(spinach.getByText('Waiting').first()).toBeVisible();
	await look('farm-after');
	await press(page, /All is safe/);
	await expect(page.getByText(`New plot: ${plot}`)).toBeVisible();
	await look('farm-outbox');

	// The network is back, and the office sees the farm and the photo of the plant.
	await context.setOffline(false);
	await press(page, 'Send now');
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible();
	const office = await browser.newPage();
	await signInToOffice(office, 'ward-manager@example.com');
	await office.goto(`${site}/hq/farmers?search=Nomsa`);
	await office.getByRole('link', { name: /Nomsa Dlamini/ }).click();
	await office.waitForURL(/farmers\/[0-9a-f-]{36}/);
	await office.goto(`${office.url()}/farm`);
	await expect(office.getByText(plot).first()).toBeVisible();
	await expect
		.poll(() =>
			office.evaluate(() =>
				[...document.images].some((one) => /photo/.test(one.src) && one.naturalWidth > 0),
			),
		)
		.toBe(true);
	if (process.env.SHOTS)
		await office.screenshot({ path: `${process.env.SHOTS}/web-farm-arrived.png`, fullPage: true });
	await office.close();
	expect(problems).toEqual([]);
});

test('the photo AI gives ideas and the officer decides', async ({ page, context, browser }, info) => {
	const at = info.project.name;
	const look = (name: string) => easy(page, name, at);
	const words = `Water only the ground ${at} ${info.retry}`;
	const problems: string[] = [];
	page.on('pageerror', (error) => problems.push(error.message));
	await page.goto('/');
	await page.getByLabel('Phone number').fill('082 000 0042');
	await press(page, 'Next');
	const demo = page.getByText(/The numbers are \d{6}/);
	await expect(demo).toBeVisible();
	await page.getByLabel('The 6 numbers').fill((await demo.innerText()).slice(-6));
	await pin(page, '2580');
	await pin(page, '2580');
	await expect(page.getByText('Everything is sent')).toBeVisible();
	await press(page, 'Menu');
	await press(page, 'Farmers');
	await press(page, 'Thandi');
	await press(page, 'Farm');

	// He asks without network.
	await context.setOffline(true);
	const tomato = page.getByLabel('Tomato', { exact: true });
	await tomato.getByRole('button', { name: /^Problem/ }).click();
	await answer(page, /^Spots/);
	const camera = page.waitForEvent('filechooser');
	await press(page, 'Photo of the plant');
	await (await camera).setFiles('assets/icon.png');
	await page.getByRole('checkbox', { name: /^Ask the photo AI too/ }).click();
	await look('photo-ask');
	await press(page, 'Ask for help');
	await expect(tomato.getByText('The photo AI looks at it').first()).toBeVisible();
	await look('photo-waits');

	await press(page, /All is safe/);
	await context.setOffline(false);
	await press(page, 'Send now');
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible();
	await press(page, 'Menu');
	await press(page, 'Farmers');
	await press(page, 'Thandi');
	await press(page, 'Farm');
	// The phone asks again by itself, and the ideas come.
	await tomato.getByRole('button', { name: 'See the ideas' }).first().click({ timeout: 40_000 });
	await expect(page.getByText('Example, not real')).toBeVisible();
	await press(page, 'Send the answer');
	await expect(page.getByText('Touch what you think it is.')).toBeVisible();
	await answer(page, /^Early blight. Quite sure, 72%/);
	await page.getByLabel('What can Thandi do?').fill(words);
	await look('photo-ideas');
	await press(page, 'Send the answer');
	await expect(tomato.getByText(`Lwazi: ${words}`)).toBeVisible();
	await look('photo-answered');
	await expect(page.getByText(/^Everything is sent/).first()).toBeVisible();

	// The office sees the same answer.
	const office = await browser.newPage();
	await signInToOffice(office, 'ward-manager@example.com');
	await office.goto(`${site}/hq/crops/problems`);
	await expect(office.locator('textarea').filter({ hasText: words })).toBeVisible();
	await office.close();
	expect(problems).toEqual([]);
});

test('a day with hens and fish without network', async ({ page, context, browser }, info) => {
	const at = info.project.name;
	const look = (name: string) => easy(page, name, at);
	const house = `House ${at} ${info.retry}`;
	const problems: string[] = [];
	page.on('pageerror', (error) => problems.push(error.message));

	await page.goto('/');
	await page.getByLabel('Phone number').fill('082 000 0040');
	await press(page, 'Next');
	const demo = page.getByText(/The numbers are \d{6}/);
	await expect(demo).toBeVisible();
	await page.getByLabel('The 6 numbers').fill((await demo.innerText()).slice(-6));
	await pin(page, '2580');
	await pin(page, '2580');
	// Birds die on several farms, and everybody who visits farms knows it at once.
	await expect(page.getByText(/^Ward 12: many birds die on \d farms$/)).toBeVisible();
	await expect(page.getByText('Everything is sent')).toBeVisible();
	await look('animals-alarm');

	await context.setOffline(true);
	await press(page, 'Menu');
	await press(page, 'Farmers');
	await press(page, 'Nomsa Dlamini');
	await expect(page.getByText(/Wait: there is medicine in the food|Too many died this week/)).toBeVisible();
	await press(page, 'Animals');
	await expect(page.getByText(/^Do not eat or sell the eggs before/).first()).toBeVisible();
	await expect(page.getByText(/^Far fewer eggs than last week/)).toBeVisible();
	await look('animals');
	await press(page, 'Add animals');
	await look('animals-kinds');
	await press(page, 'Laying hens');
	await press(page, 'Save');
	await expect(page.getByText('Write how many.')).toBeVisible();
	await page.getByLabel('How many?').fill('60');
	await page.getByLabel('How many weeks old?').fill('30');
	await page.getByLabel('Name of the house').fill(house);
	await look('animals-new');
	await press(page, 'Save');
	const hens = page.getByLabel(house, { exact: true });
	await expect(hens.getByText('No eggs yet today')).toBeVisible();

	await press(page, `Eggs: ${house}`);
	await press(page, '+ 30');
	await press(page, '+ 10');
	await press(page, '+ 1');
	await expect(page.getByLabel('Eggs', { exact: true })).toHaveValue('41');
	await look('eggs');
	await press(page, 'Save');
	await expect(hens.getByText('41 eggs today')).toBeVisible();
	await press(page, `Medicine: ${house}`);
	await press(page, 'Save');
	await expect(page.getByText('Write the name on the label.')).toBeVisible();
	await answer(page, /^Example powder$/);
	await expect(page.getByLabel('Waiting days for meat')).toHaveValue('14');
	await look('animals-medicine');
	await press(page, 'Save');
	await expect(hens.getByText(/^Do not eat or sell the eggs before/)).toBeVisible();
	await press(page, `Sold: ${house}`);
	await expect(page.getByText(/^There is medicine in them until/)).toBeVisible();
	await page.getByLabel('Birds').fill('2');
	await look('animals-sold-early');
	await press(page, 'They were sold too early');
	await press(page, `Died: ${house}`);
	await page.getByLabel('Birds').fill('90');
	await press(page, 'Save');
	await expect(page.getByText('There are only 58 now.')).toBeVisible();
	await page.getByLabel('Birds').fill('4');
	await press(page, 'Save');
	await expect(hens.getByText('4 died this week. That is too many.')).toBeVisible();
	await press(page, `Problem: ${house}`);
	await answer(page, /^Cough$/);
	const camera = page.waitForEvent('filechooser');
	await press(page, 'Photo of the animals');
	await (await camera).setFiles('assets/icon.png');
	await expect(page.getByRole('button', { name: 'The photo is ready' })).toBeVisible();
	await look('animals-sick');
	await press(page, 'Ask for help');
	await expect(hens.getByText('Waiting')).toBeVisible();
	await look('animals-after');

	// A pond of another farmer.
	await press(page, 'Menu');
	await press(page, 'Farmers');
	await press(page, 'Thandi');
	await press(page, 'Animals');
	await press(page, 'Water: Tilapia');
	await answer(page, /^Dark green$/);
	await page.getByLabel('How warm, in °C?').fill('24,5');
	await look('animals-pond');
	await press(page, 'Save');
	await expect(page.getByText('Water: dark green, 24.5 °C').first()).toBeVisible();
	await press(page, /All is safe/);
	await expect(page.getByText('Eggs: 41')).toBeVisible();
	await look('animals-outbox');

	// The network is back, and the office sees the animals and the photo.
	await context.setOffline(false);
	await press(page, 'Send now');
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible();
	const office = await browser.newPage();
	await signInToOffice(office, 'ward-manager@example.com');
	await office.goto(`${site}/hq/farmers?search=Nomsa`);
	await office.getByRole('link', { name: /Nomsa Dlamini/ }).click();
	await office.waitForURL(/farmers\/[0-9a-f-]{36}/);
	await office.goto(`${office.url()}/animals`);
	await expect(office.getByRole('heading', { name: `54 laying hens, ${house}` })).toBeVisible();
	await expect
		.poll(() =>
			office.evaluate(() =>
				[...document.images].some((one) => /photo/.test(one.src) && one.naturalWidth > 0),
			),
		)
		.toBe(true);
	await office.close();
	expect(problems).toEqual([]);
});

async function signIn(page: Page, phone: string) {
	await page.goto('/');
	await page.getByLabel('Phone number').fill(phone);
	await press(page, 'Next');
	const demo = page.getByText(/The numbers are \d{6}/);
	await expect(demo).toBeVisible();
	await page.getByLabel('The 6 numbers').fill((await demo.innerText()).slice(-6));
	await pin(page, '2580');
	await pin(page, '2580');
	await expect(page.getByText('Everything is sent')).toBeVisible();
}

test('a day at the scale without network, and a grade without a name', async ({ browser }, info) => {
	test.setTimeout(150_000);
	const at = info.project.name;
	const open = async () => {
		const context = await browser.newContext({ ...info.project.use, baseURL: 'http://127.0.0.1:8020' });
		return { context, page: await context.newPage() };
	};
	const problems: string[] = [];
	const clerk = await open();
	const { page } = clerk;
	const look = (name: string) => easy(page, name, at);
	page.on('pageerror', (error) => problems.push(error.message));
	await signIn(page, '082 000 0005');
	// A clerk changes nothing about farmers.
	await expect(page.getByRole('button', { name: 'Add a farmer' })).toHaveCount(0);
	await look('clerk-home');

	await clerk.context.setOffline(true);
	await press(page, 'Weigh food');
	await page.getByLabel('Name, phone or number').fill('jabu');
	await look('weigh-who');
	await press(page, 'Jabu Ndlovu');
	await look('weigh-what');
	await press(page, 'Peach');
	await press(page, 'Show the farmer');
	await expect(page.getByText('Write the weight.')).toBeVisible();
	await page.getByLabel('Kg on the scale').fill('14,5');
	await press(page, 'One more crate');
	await page.getByLabel('Crate 2, in kg').fill('12');
	await page.getByLabel('One empty crate, in kg').fill('1,5');
	await answer(page, /^Clinic road$/);
	await expect(page.getByText('23,5 kg')).toBeVisible();
	await look('weigh-much');
	await press(page, 'Show the farmer');
	await expect(page.getByText('Is this right?')).toBeVisible();
	await look('weigh-agree');
	await press(page, 'Yes');
	await expect(page.getByRole('heading', { name: 'The slip is ready' })).toBeVisible();
	await look('weigh-slip');
	const number = await page.getByText(/^\d{6}-[2-9A-Z]{5}-[2-9A-Z]{5}$/).innerText();

	// Food with spray on it.
	await press(page, 'Weigh the next');
	await page.getByLabel('Name, phone or number').fill('nomsa');
	await press(page, 'Nomsa Dlamini');
	await press(page, /^Cabbage. Wait until/);
	await expect(page.getByText(/^There is spray on it until/)).toBeVisible();
	await page.getByLabel('Kg on the scale').fill('6');
	await look('weigh-spray');
	await press(page, 'Show the farmer');
	await press(page, 'Yes');
	await expect(page.getByText(/^Refused: there is spray on it until/)).toBeVisible();
	await press(page, 'Back');
	await expect(page.getByRole('heading', { name: 'My slips today' })).toBeVisible();
	await look('weigh-slips');
	// The newest stands on top.
	await page.getByRole('button', { name: 'Jabu Ndlovu, 23,5 kg' }).first().click();
	await press(page, 'Something is wrong');
	await page.getByLabel('How many kg really, without crates?').fill('22,5');
	await press(page, 'Send');
	await expect(page.getByText('Write why, in a few words.')).toBeVisible();
	await page.getByLabel('Why? In a few words').fill('One crate was not full');
	await press(page, 'Send');
	await expect(page.getByText('Your ward manager decides about the change.')).toBeVisible();
	await clerk.context.setOffline(false);
	// It goes out by itself when the network is back.
	await press(page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({ timeout: 20_000 });

	// Another person, another phone: the food, and not the name.
	const checker = await open();
	checker.page.on('pageerror', (error) => problems.push(error.message));
	const see = (name: string) => easy(checker.page, name, at);
	await signIn(checker.page, '082 000 0006');
	await see('checker-home');
	await press(checker.page, /to grade/);
	await expect(checker.page.getByText('Jabu')).toHaveCount(0);
	await see('grade-list');
	await checker.context.setOffline(true);
	await press(checker.page, `Peach, 23,5 kg, ${number.slice(7)}`);
	await answer(checker.page, /^Refused$/);
	await press(checker.page, 'Save');
	await expect(checker.page.getByText('Choose why.')).toBeVisible();
	await answer(checker.page, /^Too small$/);
	await press(checker.page, 'Save');
	await expect(checker.page.getByText('Take a photo, so that the farmer sees why.')).toBeVisible();
	const camera = checker.page.waitForEvent('filechooser');
	await press(checker.page, 'Photo of the food');
	await (await camera).setFiles('assets/icon.png');
	await expect(checker.page.getByRole('button', { name: 'The photo is ready' })).toBeVisible();
	await see('grade');
	await press(checker.page, 'Save');
	await expect(checker.page.getByRole('button', { name: new RegExp(number.slice(7)) })).toHaveCount(0);
	await checker.context.setOffline(false);
	// It goes out by itself when the network is back.
	await press(checker.page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(checker.page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({
		timeout: 20_000,
	});

	// Anybody can check the slip that was made without network.
	const office = await browser.newPage();
	await office.goto(`${site}/slip/${number}`);
	await expect(
		office.getByRole('heading', { name: 'This food was refused. Do not buy or eat it' }),
	).toBeVisible();
	await signInToOffice(office, 'ward-manager@example.com');
	await office.goto(`${site}/hq/weighing/slips/${number}`);
	await expect(office.getByAltText('What the checker saw')).toBeVisible();
	await expect(office.getByText('“One crate was not full”')).toBeVisible();
	await office.close();
	await clerk.context.close();
	await checker.context.close();
	expect(problems).toEqual([]);
});

test('a round without network: a job from the office, and a visit', async ({ browser }, info) => {
	test.setTimeout(120_000);
	const words = `Look at the well, ${info.project.name}`;
	const office = await browser.newPage();
	await signInToOffice(office, 'ward-manager@example.com');
	await office.goto(`${site}/hq/jobs`);
	await office.getByRole('button', { name: 'New job' }).click();
	await office.getByRole('button', { name: 'Something else' }).click();
	await office.getByLabel('What should be done?').fill(words);
	await office.getByRole('button', { name: /Vusi/ }).click();
	await office.getByRole('button', { name: 'Today' }).click();
	await office.getByRole('button', { name: 'Give the job' }).click();
	await expect(office.getByText('Vusi has a new job.')).toBeVisible();

	const context = await browser.newContext({ ...info.project.use, baseURL: 'http://127.0.0.1:8020' });
	const page = await context.newPage();
	const problems: string[] = [];
	page.on('pageerror', (error) => problems.push(error.message));
	const look = (name: string) => easy(page, name, info.project.name);
	await signIn(page, '082 000 0041');
	await look('round-home');
	await context.setOffline(true);
	await press(page, /^My round/);
	await expect(page.getByText(words)).toBeVisible();
	await look('round');
	await press(page, `Done: ${words}`);
	await page.getByLabel('How did it go? If you want').fill('There is water again');
	await look('round-done');
	await press(page, 'It is done');
	await expect(page.getByText(words)).toHaveCount(0);

	await press(page, /^Nomsa Dlamini/);
	await press(page, 'I was here');
	await press(page, 'Save the visit');
	await expect(page.getByText('Touch a face.')).toBeVisible();
	await answer(page, /^Needs help$/);
	await press(page, 'Save the visit');
	await expect(page.getByText('Write what is wrong, in a few words.')).toBeVisible();
	await page.getByLabel('What is wrong?').fill('The fence is open');
	await answer(page, /^Animals$/);
	await answer(page, /^In a week$/);
	await look('visit');
	await press(page, 'Save the visit');
	await expect(page.getByRole('heading', { name: 'The visit is saved' })).toBeVisible();
	await look('visit-saved');
	await press(page, 'The next farm');
	await expect(page.getByRole('button', { name: /^Nomsa Dlamini\. (?!Nobody)/ })).toBeVisible();
	await context.setOffline(false);
	await press(page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({ timeout: 20_000 });

	await office.goto(`${site}/hq/jobs?show=done`);
	await expect(
		office.getByRole('listitem').filter({ hasText: words }).getByText('“There is water again”'),
	).toBeVisible();
	await office.goto(`${site}/hq/visits?show=help`);
	await expect(office.getByText('“The fence is open”').first()).toBeVisible();
	await office.close();
	await context.close();
	expect(problems).toEqual([]);
});

test('a day in the nursery without network, and a second person lets plants leave', async ({
	browser,
}, info) => {
	test.setTimeout(150_000);
	const at = info.project.name;
	const open = async () => {
		const context = await browser.newContext({ ...info.project.use, baseURL: 'http://127.0.0.1:8020' });
		return { context, page: await context.newPage() };
	};
	const problems: string[] = [];
	const worker = await open();
	const { page } = worker;
	page.on('pageerror', (error) => problems.push(error.message));
	await signIn(page, '082 000 0008');
	await expect(page.getByRole('button', { name: 'The nursery today' })).toBeVisible();
	await easy(page, 'nursery-home', at);
	await worker.context.setOffline(true);
	await press(page, 'The nursery today');
	await expect(page.getByRole('heading', { name: 'River nursery' })).toBeVisible();
	await easy(page, 'nursery-jobs', at);

	// One press, and the job is gone. Also without network.
	const jobs = page.getByRole('button', { name: /^(Done|Sow|Count|Move): / });
	const before = await jobs.count();
	await page
		.getByRole('button', { name: /^Done: Water/ })
		.first()
		.click();
	await expect(jobs).toHaveCount(before - 1);
	const sow = page.getByRole('button', { name: /^Sow: / });
	if ((await sow.count()) > 0) {
		await sow.click();
		await press(page, 'Save');
		await expect(page.getByText('Choose a place.')).toBeVisible();
		await answer(page, /^Warm room$/);
		await easy(page, 'nursery-sow', at);
		await press(page, 'Save');
		await expect(jobs).toHaveCount(before - 2);
	}
	await page
		.getByRole('button', { name: /^Avocado/ })
		.first()
		.click();
	await easy(page, 'nursery-tree', at);
	await press(page, 'Plants are gone');
	await page.getByLabel('How many plants are gone?').fill('3');
	await press(page, 'Save');
	await expect(page.getByText('Choose why.')).toBeVisible();
	await answer(page, /^Insects$/);
	await easy(page, 'nursery-gone', at);
	await press(page, 'Save');
	await worker.context.setOffline(false);
	await press(page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({ timeout: 20_000 });

	// The officer never worked on these plants.
	const officer = await open();
	officer.page.on('pageerror', (error) => problems.push(error.message));
	await signIn(officer.page, '082 000 0009');
	await easy(officer.page, 'nursery-officer', at);
	await press(officer.page, 'Check plants');
	const waiting = officer.page.getByRole('button', { name: /Ready (in|for|tomorrow)/ });
	await easy(officer.page, 'nursery-checks', at);
	await waiting.first().click();
	for (const one of ['Roots', 'Leaves', 'No insects', 'Size'])
		await officer.page.getByRole('radio', { name: `${one}: good` }).click();
	await officer.page.getByRole('radio', { name: 'Strong: not good' }).click();
	await expect(officer.page.getByRole('button', { name: 'Stop these plants' })).toBeVisible();
	await officer.page.getByRole('radio', { name: 'Strong: good' }).click();
	await easy(officer.page, 'nursery-check', at);
	await press(officer.page, 'They may leave');
	await expect(officer.page.getByRole('heading', { name: 'Check plants' })).toBeVisible();
	await press(officer.page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(officer.page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({
		timeout: 20_000,
	});
	expect(problems).toEqual([]);
	await worker.context.close();
	await officer.context.close();
});

test('a driver fetches food at the farms and brings it to buyers, without network', async ({
	browser,
}, info) => {
	test.setTimeout(120_000);
	const at = info.project.name;
	const context = await browser.newContext({ ...info.project.use, baseURL: 'http://127.0.0.1:8020' });
	const page = await context.newPage();
	const problems: string[] = [];
	page.on('pageerror', (error) => problems.push(error.message));
	await signIn(page, '082 000 0048');
	await expect(page.getByText('Food for buyers today')).toBeVisible();
	await easy(page, 'bring-home', at);
	await context.setOffline(true);
	await press(page, 'Food for buyers');
	await expect(page.getByText('2. Bring it').first()).toBeVisible();
	await easy(page, 'bring-load', at);
	const into = page.getByRole('button', { name: /^All in: / });
	while ((await into.count()) > 0) {
		const left = await into.count();
		await into.first().click();
		await expect(into).toHaveCount(left - 1);
	}
	await expect(page.getByText('All food is in the car').first()).toBeVisible();
	// Two phones walk over the same day. Each has its own buyers.
	const mine = at.includes('phone') ? [/^Hope Home/, /^Ubuntu Foods/] : [/^Sunrise School/, /^Mama Kitchen/];
	await page.getByRole('button', { name: mine[0] }).click();
	await page
		.getByRole('button', { name: /^Less / })
		.first()
		.click();
	await expect(page.getByRole('button', { name: /: too little in the car$/ })).toBeVisible();
	await press(page, 'Handed over');
	await expect(page.getByText('Write who takes it.')).toBeVisible();
	await page.getByLabel('Who takes it?').fill('Ayanda');
	await page.getByTestId('sign').scrollIntoViewIfNeeded();
	const pad = await page.getByTestId('sign').boundingBox();
	if (!pad) throw new Error('No place to sign');
	await page.mouse.move(pad.x + 30, pad.y + 60);
	await page.mouse.down();
	for (const [x, y] of [
		[70, 20],
		[110, 80],
		[150, 30],
		[200, 70],
	] as const)
		await page.mouse.move(pad.x + x, pad.y + y, { steps: 4 });
	await page.mouse.up();
	await expect(page.getByRole('button', { name: 'Again' })).toBeVisible();
	await easy(page, 'bring-hand', at);
	await press(page, 'Handed over');
	await expect(page.getByRole('heading', { name: 'Food for buyers', exact: true })).toBeVisible();
	await easy(page, 'bring-way', at);
	await page.getByRole('button', { name: mine[1] }).click();
	await press(page, 'Nobody is here');
	await expect(page.getByText(/Take the food back with you/)).toBeVisible();
	await press(page, 'Yes, nobody was there');
	await context.setOffline(false);
	await press(page, 'Back');
	await press(page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({ timeout: 20_000 });
	expect(problems).toEqual([]);
	await context.close();
});

test('a driver brings plants without network, and an officer writes what became of them', async ({
	browser,
}, info) => {
	test.setTimeout(150_000);
	const at = info.project.name;
	const open = async () => {
		const context = await browser.newContext({ ...info.project.use, baseURL: 'http://127.0.0.1:8020' });
		return { context, page: await context.newPage() };
	};
	const problems: string[] = [];
	const driver = await open();
	const { page } = driver;
	page.on('pageerror', (error) => problems.push(error.message));
	await signIn(page, '082 000 0010');
	await expect(page.getByText('Your car today')).toBeVisible();
	await easy(page, 'driver-home', at);
	await driver.context.setOffline(true);
	await press(page, 'My car');
	await expect(page.getByText('1. Fill the car').first()).toBeVisible();
	await easy(page, 'driver-load', at);
	await page
		.getByRole('button', { name: /^All in: / })
		.first()
		.click();
	await expect(page.getByText('The car is full').first()).toBeVisible();
	// Two phones walk over the same day. The first takes the morning, the second the afternoon.
	await page
		.getByRole('button', { name: /^(Clinic road|School gate), Ward 12$/ })
		.first()
		.click();
	await expect(page.getByText(/still to come\. Press on who/)).toBeVisible();
	await easy(page, 'driver-stop', at);
	const waits = page.getByRole('button', {
		name: /^(Thandi|Jabu Ndlovu|Bheki Mthembu|Gogo Maseko|Nomsa Dlamini)$/,
	});
	const before = await waits.count();

	await waits.first().click();
	await press(page, 'Handed over');
	await expect(page.getByText('Look at the card, or ask for a signature.')).toBeVisible();
	await answer(page, /^Signs here$/);
	await page.getByTestId('sign').scrollIntoViewIfNeeded();
	const pad = await page.getByTestId('sign').boundingBox();
	if (!pad) throw new Error('No place to sign');
	await page.mouse.move(pad.x + 30, pad.y + 60);
	await page.mouse.down();
	for (const [x, y] of [
		[70, 20],
		[110, 80],
		[150, 30],
		[200, 70],
	] as const)
		await page.mouse.move(pad.x + x, pad.y + y, { steps: 4 });
	await page.mouse.up();
	await expect(page.getByRole('button', { name: 'Again' })).toBeVisible();
	await easy(page, 'driver-sign', at);
	await press(page, 'Handed over');
	await expect(waits).toHaveCount(before - 1);

	await waits.first().click();
	await press(page, 'Some are missing or broken');
	await page.getByLabel('Broken').fill('1');
	await answer(page, /^Somebody else takes it$/);
	await page.getByLabel('Who takes it?').fill('Her son');
	await press(page, 'Handed over');
	await expect(page.getByText(/^There are only \d+ for this person/)).toBeVisible();
	await easy(page, 'driver-hand', at);
	const takes = page.getByLabel('Takes', { exact: true });
	await takes.fill(String(Number(await takes.inputValue()) - 1));
	await press(page, 'Handed over');
	await expect(waits).toHaveCount(before - 2);
	if (before > 2) {
		await press(page, 'Drive on without them');
		await press(page, 'Yes, 1 did not come');
	} else await press(page, 'Drive on');
	await expect(page.getByRole('heading', { name: 'Your car', exact: true })).toBeVisible();
	await driver.context.setOffline(false);
	await press(page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({ timeout: 20_000 });

	const officer = await open();
	officer.page.on('pageerror', (error) => problems.push(error.message));
	await signIn(officer.page, '082 000 0043');
	await press(officer.page, /^\d+ farmers/);
	await officer.page
		.getByRole('button', { name: /Zanele Khumalo/ })
		.first()
		.click();
	await press(officer.page, /^Plants/);
	await easy(officer.page, 'plants-farmer', at);
	await press(officer.page, 'Write down a wish');
	await answer(officer.page, /^Onion$/);
	await officer.page.getByLabel('How many?').fill('70');
	await easy(officer.page, 'plants-wish', at);
	await press(officer.page, 'Save the wish');
	await expect(officer.page.getByText('70 onion')).toBeVisible();
	await press(officer.page, 'How many died: spinach');
	await officer.page.getByLabel('Dead plants').fill('12');
	await answer(officer.page, /^Insects$/);
	await easy(officer.page, 'plants-died', at);
	await press(officer.page, 'Save');
	await expect(officer.page.getByText('12 died')).toBeVisible();
	await press(officer.page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(officer.page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({
		timeout: 20_000,
	});
	expect(problems).toEqual([]);
	await driver.context.close();
	await officer.context.close();
});

test('an officer asks where the money goes, without network, and a farmer signs', async ({
	browser,
}, info) => {
	test.setTimeout(150_000);
	const at = info.project.name;
	const problems: string[] = [];
	const context = await browser.newContext({ ...info.project.use, baseURL: 'http://127.0.0.1:8020' });
	const page = await context.newPage();
	page.on('pageerror', (error) => problems.push(error.message));
	await signIn(page, '082 000 0044');
	await press(page, /^\d+ farmers/);
	await page
		.getByRole('button', { name: /Thandi/ })
		.first()
		.click();
	await context.setOffline(true);
	await press(page, /^Money/);
	await easy(page, 'money-farmer', at);
	await press(page, 'Show the farmer how much');
	await expect(page.getByText('R 691,50', { exact: true })).toBeVisible();
	await press(page, /^Payment of/);
	await expect(page.getByText('Gets', { exact: true })).toBeVisible();
	await easy(page, 'money-slip', at);
	await press(page, 'Close');
	// Two devices share one farmer. Who comes later finds the yes.
	if ((await page.getByRole('button', { name: 'Ask for one bag of seed' }).count()) > 0) {
		await press(page, 'Ask for one bag of seed');
		await press(page, 'The farmer says yes');
		await expect(page.getByText('The farmer signs for a yes.', { exact: true })).toBeVisible();
		const pad = await page.getByLabel('Sign here with a finger').boundingBox();
		if (!pad) throw new Error('No place to sign');
		await page.mouse.move(pad.x + 40, pad.y + 60);
		await page.mouse.down();
		for (let step = 1; step <= 8; step++)
			await page.mouse.move(pad.x + 40 + step * 20, pad.y + (step % 2 ? 30 : 75));
		await page.mouse.up();
		await easy(page, 'money-sign', at);
		await press(page, 'The farmer says yes');
	}
	await expect(page.getByRole('button', { name: 'Ask for one bag of seed' })).toHaveCount(0);
	await press(page, 'Change it');
	await page.getByLabel('Number of the account').fill('0000004321');
	await press(page, 'Save');
	await expect(page.getByText('Choose the bank.')).toBeVisible();
	await answer(page, /^Capitec$/);
	await easy(page, 'money-way', at);
	await press(page, 'Save');
	await expect(page.getByText('Capitec, ends with 4321')).toBeVisible();
	await expect(page.getByText('A second person looks')).toBeVisible();
	await easy(page, 'money-next', at);
	await context.setOffline(false);
	await press(page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({ timeout: 20_000 });
	expect(problems).toEqual([]);
	await context.close();
});

test('an officer writes down a cost with a photo, without network', async ({ browser }, info) => {
	test.setTimeout(120_000);
	const at = info.project.name;
	const problems: string[] = [];
	const context = await browser.newContext({ ...info.project.use, baseURL: 'http://127.0.0.1:8020' });
	const page = await context.newPage();
	page.on('pageerror', (error) => problems.push(error.message));
	await signIn(page, '082 000 0045');
	await context.setOffline(true);
	await press(page, /^Costs/);
	await easy(page, 'costs', at);
	await press(page, 'Write down a cost');
	await press(page, 'Save');
	await expect(page.getByText('Write how much.')).toBeVisible();
	const chosen = page.waitForEvent('filechooser');
	await press(page, 'Photo of the receipt');
	await (await chosen).setFiles('assets/icon.png');
	await expect(page.getByRole('button', { name: 'The photo is ready' })).toBeVisible();
	await page.getByLabel('How many rand?').fill('120,50');
	await answer(page, /^Fuel$/);
	await page.getByLabel('In a few words').fill(`Diesel ${at}`);
	await easy(page, 'costs-new', at);
	await press(page, 'Save');
	await expect(page.getByLabel(`Diesel ${at}, R 120,50, Waits for a yes`)).toBeVisible();
	await easy(page, 'costs-after', at);
	await context.setOffline(false);
	await press(page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({ timeout: 20_000 });
	expect(problems).toEqual([]);
	await context.close();
});

test('a manager says yes without network, and only after looking at the photo', async ({ browser }, info) => {
	const at = info.project.name;
	const problems: string[] = [];
	const context = await browser.newContext({ ...info.project.use, baseURL: 'http://127.0.0.1:8020' });
	const page = await context.newPage();
	page.on('pageerror', (error) => problems.push(error.message));
	await signIn(page, '082 000 0046');
	await press(page, /things? waits? for you/);
	const what = at === 'tablet' ? 'New wheel' : 'New chain';
	// Nobody can say yes to a receipt that they did not see.
	await expect(page.getByRole('button', { name: `Yes to ${what}` })).toHaveCount(0);
	await easy(page, 'yes', at);
	await press(page, `Look at the photo for ${what}`);
	await expect(page.getByRole('img', { name: `The photo for ${what}` })).toBeVisible();
	await easy(page, 'yes-photo', at);
	await context.setOffline(true);
	await press(page, `Yes to ${what}`);
	await expect(page.getByRole('button', { name: `No to ${what}` })).toHaveCount(0);
	await context.setOffline(false);
	await press(page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({ timeout: 20_000 });
	expect(problems).toEqual([]);
	await context.close();
});

test('an officer asks and answers by voice, without network', async ({ browser }, info) => {
	test.setTimeout(120_000);
	const at = info.project.name;
	const problems: string[] = [];
	const context = await browser.newContext({ ...info.project.use, baseURL: 'http://127.0.0.1:8020' });
	// A phone with ears. The test decides what was said.
	await context.addInitScript(() => {
		class Ears extends EventTarget {
			lang = '';
			start() {
				setTimeout(() => this.dispatchEvent(new Event('start')), 20);
				setTimeout(() => {
					const one = Object.assign([{ transcript: 'How do I keep eggs clean?', confidence: 0.9 }], {
						isFinal: true,
					});
					this.dispatchEvent(Object.assign(new Event('result'), { results: [one], resultIndex: 0 }));
					setTimeout(() => this.dispatchEvent(new Event('end')), 1200);
				}, 200);
			}
			stop() {}
			abort() {}
		}
		Object.assign(window, { SpeechRecognition: Ears, webkitSpeechRecognition: Ears });
	});
	const page = await context.newPage();
	page.on('pageerror', (error) => problems.push(error.message));
	await signIn(page, '082 000 0049');
	await expect(page.getByRole('button', { name: /questions? for you/ })).toBeVisible();
	await easy(page, 'ask-home', at);
	await context.setOffline(true);
	await press(page, /questions? for you/);
	await easy(page, 'ask', at);

	await press(page, 'Press and speak');
	await expect(page.getByText('We keep no recording.')).toBeVisible();
	await easy(page, 'ask-may', at);
	await press(page, 'Yes, listen');
	await expect(page.getByText('Keep the eggs in a cool place, out of the sun.')).toBeVisible();
	await expect(page.getByText('From: Clean eggs sell better. Checked by Demo.')).toBeVisible();
	await easy(page, 'ask-answer', at);

	await press(page, 'Write it');
	await page.getByLabel('Your question').fill(`Which medicine for a goat? ${at}`);
	await press(page, 'Ask this');
	await expect(page.getByText('Nobody may guess about this. An expert gets your question.')).toBeVisible();
	await expect(page.getByText('Nobody may guess about this. An expert gets your question.')).toBeInViewport();
	await expect(page.getByText('On its way')).toBeVisible();
	await easy(page, 'ask-person', at);

	const open = page.getByRole('button', { name: / asks: / });
	const before = await open.count();
	await open.first().click();
	await press(page, 'Answer');
	await expect(page.getByText('Write your answer.')).toBeVisible();
	await page.getByLabel('Your answer').fill('I come on Friday and look with you.');
	await easy(page, 'ask-reply', at);
	await press(page, 'Answer');
	await expect(open).toHaveCount(before - 1);

	await context.setOffline(false);
	await press(page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({ timeout: 20_000 });
	await press(page, 'Back');
	await press(page, /^Ask|questions? for you/);
	await expect(page.getByText('An expert has it').first()).toBeVisible({ timeout: 20_000 });
	expect(problems).toEqual([]);
	await context.close();
});

test('a farmer says that something is wrong, without network', async ({ browser }, info) => {
	const at = info.project.name;
	const problems: string[] = [];
	const context = await browser.newContext({ ...info.project.use, baseURL: 'http://127.0.0.1:8020' });
	const page = await context.newPage();
	page.on('pageerror', (error) => problems.push(error.message));
	await signIn(page, '082 000 0090');
	await context.setOffline(true);
	await press(page, 'Menu');
	await press(page, 'Farmers');
	await page.getByText(at === 'tablet' ? 'Nomsa Dlamini' : 'Zanele Khumalo').click();
	await press(page, 'Privacy');
	await easy(page, 'rights', at);
	await press(page, 'Something is wrong');
	await press(page, 'Write it down');
	await expect(page.getByText('Write what is wrong.')).toBeVisible();
	await easy(page, 'rights-wrong', at);
	await page.getByLabel('What is wrong?').fill('I have three children, and not four.');
	await press(page, 'Write it down');
	await expect(page.getByText('It is written down')).toBeInViewport();
	await easy(page, 'rights-done', at);
	await context.setOffline(false);
	await press(page, /waiting to go|All is safe|Sending|Everything is sent/);
	await expect(page.getByRole('heading', { name: 'Everything is sent' })).toBeVisible({ timeout: 20_000 });
	expect(problems).toEqual([]);
	await context.close();
});
