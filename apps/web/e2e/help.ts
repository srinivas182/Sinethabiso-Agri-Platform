import { createHmac } from 'node:crypto';
import AxeBuilder from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';

export const owner = { email: 'asha@example.com', password: 'a-long-test-password' };

export async function signIn(page: Page, email = owner.email, lands = /\/hq$/) {
	await page.goto('/sign-in?with=email');
	await page.getByLabel('Email').fill(email);
	await page.getByLabel('Password', { exact: true }).fill(owner.password);
	await page.getByRole('button', { name: 'Sign in' }).click();
	await expect(page).toHaveURL(lands);
}

/** The rules every page must keep: nothing sticks out, everything can be read and touched. */
export async function expectEasyPage(page: Page) {
	await page.evaluate(() => document.fonts.ready);
	// Colours are measured when a change of colour has finished, not halfway.
	await page.waitForFunction(
		() =>
			!document.querySelector('[aria-busy="true"]') &&
			document
				.getAnimations()
				.every((a) => a.playState !== 'running' || a.effect?.getTiming().iterations === Infinity),
	);
	const wide = await page.evaluate(
		() => document.documentElement.scrollWidth - document.documentElement.clientWidth,
	);
	expect(wide, 'the page can be moved sideways').toBeLessThanOrEqual(0);

	// Also when the page cuts it off, so that nobody can move it: words must end before the edge.
	const cut = await page.evaluate(() =>
		[...document.querySelectorAll<HTMLElement>('h1, h2, h3, p, a, button, input, label, li, img')]
			.filter((element) => {
				const box = element.getBoundingClientRect();
				if (box.width < 2 || element.closest('[aria-hidden="true"], svg')) return false;
				return box.right > document.documentElement.clientWidth + 1 || (box.left < -1 && box.right > 0);
			})
			.map((element) => element.outerHTML.slice(0, 120)),
	);
	expect(cut, 'cut off at the edge').toEqual([]);

	const small = await page.evaluate(() =>
		[...document.querySelectorAll<HTMLElement>('a, button, input')]
			.filter((element) => {
				if (element.closest('[aria-hidden="true"]')) return false;
				// Inside a label, the whole label can be touched.
				const box = (element.closest('label') ?? element).getBoundingClientRect();
				return box.width > 1 && box.height > 1 && (box.height < 40 || box.width < 40);
			})
			.map((element) => element.outerHTML.slice(0, 120)),
	);
	expect(small, 'too small for a thumb').toEqual([]);

	const result = await new AxeBuilder({ page })
		.withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'])
		.analyze();
	expect(result.violations.map((v) => `${v.id}: ${v.nodes[0]?.html.slice(0, 160)}`)).toEqual([]);
}

/** Pictures for the status update. Only made when SHOTS names a folder. */
export async function picture(page: Page, name: string, project: string) {
	if (process.env.SHOTS) {
		await page.waitForTimeout(250);
		await page.screenshot({
			path: `${process.env.SHOTS}/${name}-${project.replace(' ', '-')}.png`,
			fullPage: true,
		});
	}
}

/** The numbers an authenticator app would show now for the demo finance manager. */
export function numbersNow(secret = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', shift = 0) {
	const bits = [...secret]
		.map((letter) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(letter).toString(2).padStart(5, '0'))
		.join('');
	const key = Buffer.from((bits.match(/.{8}/g) ?? []).map((byte) => Number.parseInt(byte, 2)));
	const time = Buffer.alloc(8);
	time.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000) + shift));
	const hash = createHmac('sha1', key).update(time).digest();
	const at = (hash[19] ?? 0) & 15;
	return String((hash.readUInt32BE(at) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}
