import { createHmac } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { expectEasyPage, picture, signIn } from './help';

/** The numbers an authenticator app would show now for the demo finance manager. */
function numbersNow(secret = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', shift = 0) {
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

test('a farmer signs in with a phone that the family shares', async ({ page }, info) => {
	const shot = (name: string) => picture(page, name, info.project.name);
	await page.goto('/sign-in');
	await expectEasyPage(page);
	await shot('sign-in-phone');
	await page.getByLabel('What is your phone number?').fill('12');
	await page.getByRole('button', { name: 'Next' }).click();
	await expect(page.getByRole('alert')).toHaveText('Write it like 082 123 4567.');
	await page.getByLabel('What is your phone number?').fill('082 000 0001');
	await page.getByRole('button', { name: 'Next' }).click();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Write the 6 numbers');
	await expectEasyPage(page);
	await shot('sign-in-code');
	const code = await page.locator('strong').innerText();
	await page.getByLabel('Write the 6 numbers').fill(code);
	// No button needed: six numbers are enough.
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Who are you?');
	await expectEasyPage(page);
	await shot('sign-in-who');
	await page.getByRole('button', { name: /Thandi/ }).click();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Hello, Thandi');
	await expectEasyPage(page);
	await shot('farmer-home');
	await page.getByRole('button', { name: 'Sign out' }).click();
	await expect(page).toHaveURL(/sign-in/);
});

test('a role with money needs the second step', async ({ page }, info) => {
	await signIn(page, 'finance-manager@example.com', /sign-in\/second/);
	await expectEasyPage(page);
	await picture(page, 'second-step', info.project.name);
	// Each number works once, so the three devices take the one before, now, and the next one.
	const shift = { computer: -1, 'small phone': 0, tablet: 1 }[info.project.name] ?? 0;
	await page.getByLabel('Numbers from your app').fill(numbersNow(undefined, shift));
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Hello, Rethabile');
	await expect(page.getByRole('link', { name: 'Integrations' })).toHaveCount(0);
	await expectEasyPage(page);
	await picture(page, 'home-finance', info.project.name);
});

test('setting up the second step is explained in three steps', async ({ page }, info) => {
	await signIn(page, 'payment-approver@example.com', /home/);
	await page.goto('/second-step');
	await expect(page.getByAltText('QR code for your authenticator app')).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'second-step-setup', info.project.name);
});

test('a ward manager adds a field officer in three questions, and blocks him', async ({ page }, info) => {
	const name = `Vusi ${info.project.name}`;
	const shot = (title: string) => picture(page, title, info.project.name);
	await signIn(page, 'ward-manager@example.com', /home/);
	await expectEasyPage(page);
	await shot('home-ward');
	await page.goto('/hq/people/new');
	await page.getByRole('button', { name: 'Next' }).click();
	await expect(page.getByText('Write the name.')).toBeVisible();
	await page.getByLabel('Name', { exact: true }).fill(name);
	await page.getByLabel('Phone number').fill('083 555 0101');
	await expectEasyPage(page);
	await shot('person-new-1');
	await page.getByRole('button', { name: 'Next' }).click();
	await expect(page.getByText('Payment approver')).toHaveCount(0);
	await expect(page.getByText('Ward manager')).toHaveCount(0);
	await page.getByRole('radio', { name: /^Field officer/ }).check();
	await expectEasyPage(page);
	await shot('person-new-2');
	await page.getByRole('button', { name: 'Next' }).click();
	// She has one ward, so it is chosen already.
	await expect(page.getByText(`${name} will be Field officer in Ward 12.`)).toBeVisible();
	await expectEasyPage(page);
	await shot('person-new-3');
	await page.getByRole('button', { name: 'Add this person' }).click();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText(name);
	await expect(page.getByText('KwaZulu-Natal, Region 7, Ward 12')).toBeVisible();
	await expectEasyPage(page);
	await shot('person');
	await page.getByRole('button', { name: 'Block' }).click();
	await expectEasyPage(page);
	await page.getByRole('dialog').getByRole('button', { name: 'Block' }).click();
	await expect(page.getByText('Write the reason.')).toBeVisible();
	await page.getByLabel('Why?').fill('He left the programme');
	await page.getByRole('dialog').getByRole('button', { name: 'Block' }).click();
	await expect(page.getByRole('heading', { name: `Blocked. ${name} cannot sign in` })).toBeVisible();
	await expectEasyPage(page);
});

test('an administrator walks down the areas, adds wards and changes a role', async ({ page }, info) => {
	await signIn(page, 'programme-administrator@example.com', /home/);
	await page.goto('/hq/areas');
	await page.getByRole('link', { name: /KwaZulu-Natal/ }).click();
	await page.getByRole('link', { name: /Region 7/ }).click();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Region 7');
	await expectEasyPage(page);
	await picture(page, 'area-region', info.project.name);
	await page.getByRole('button', { name: 'Add wards' }).click();
	const number = { computer: 51, 'small phone': 61, tablet: 71 }[info.project.name] ?? 81;
	await page.getByRole('textbox').fill(`Ward ${number}\nWard ${number + 1}\nWard 12`);
	await expectEasyPage(page);
	await picture(page, 'areas-add', info.project.name);
	await page.getByRole('button', { name: 'Add 3 wards' }).click();
	await expect(page.getByText('2 areas added. One was there already')).toBeVisible();

	await page.goto('/hq/roles');
	await page.getByRole('button', { name: /^Payment approver/ }).click();
	await page.getByLabel('Prepare payments').check();
	await page.getByRole('button', { name: 'Save' }).click();
	await expect(page.getByText('"Prepare payments" and "Approve payments" must be two people.')).toBeVisible();
	await expectEasyPage(page);
	await picture(page, 'role-change', info.project.name);
});
