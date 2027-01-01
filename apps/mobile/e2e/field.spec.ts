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
