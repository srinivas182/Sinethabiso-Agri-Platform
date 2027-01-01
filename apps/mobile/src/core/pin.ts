/** Four numbers open the app, also without network. After five wrong tries only a new sign-in helps. The work stays safe. */
export interface Safe {
	get(key: string): Promise<string | null>;
	set(key: string, value: string): Promise<void>;
	remove(key: string): Promise<void>;
}
export const MOST_TRIES = 5;

export class Pin {
	constructor(
		private readonly safe: Safe,
		private readonly hash: (text: string) => Promise<string>,
		private readonly salt: () => string,
	) {}

	async exists() {
		return (await this.safe.get('pin')) !== null;
	}
	async choose(pin: string) {
		const salt = this.salt();
		await this.safe.set('pin', `${salt}:${await this.hash(salt + pin)}`);
		await this.safe.remove('pin-tries');
	}
	/** The number of tries that are left, or true when it is right. */
	async check(pin: string): Promise<true | number> {
		const used = Number((await this.safe.get('pin-tries')) ?? 0);
		if (used >= MOST_TRIES) return 0;
		// Counted first: closing the app does not give a try back.
		await this.safe.set('pin-tries', String(used + 1));
		const [salt = '', saved] = ((await this.safe.get('pin')) ?? '').split(':');
		if (saved && (await this.hash(salt + pin)) === saved) {
			await this.safe.remove('pin-tries');
			return true;
		}
		return MOST_TRIES - used - 1;
	}
	async forget() {
		await this.safe.remove('pin');
		await this.safe.remove('pin-tries');
	}
}

/** Too easy to guess: 1111, 1234, 4321. */
export const easyPin = (pin: string) => {
	const steps = [...pin].slice(1).map((digit, n) => Number(digit) - Number(pin[n]));
	return steps.every((step) => step === steps[0]) && Math.abs(steps[0] ?? 0) < 2;
};
