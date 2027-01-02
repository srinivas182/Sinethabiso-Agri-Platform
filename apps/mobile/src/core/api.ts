import type { Page, Result, WorkRow } from './types';

/** No network, or the server does not answer. Nothing is wrong with the work itself. */
export class Offline extends Error {}
/** The server does not know this phone any more. With erase: everything on it must go. */
export class SignedOut extends Error {
	constructor(readonly erase: boolean) {
		super('signed out');
	}
}
/** The server explains what is wrong, for a person. */
export class Refused extends Error {}

export type SignInStep =
	| { step: 'who'; ticket: string; people: { id: string; name: string }[] }
	| { step: 'second'; ticket: string }
	| { step: 'done'; token: string; id: string; name: string };

export class Api {
	constructor(
		private readonly address: string,
		private readonly version: string,
		public token: string | null = null,
	) {}

	private async call<T>(path: string, body?: unknown, seconds = 20): Promise<T> {
		const stop = new AbortController();
		const timer = setTimeout(() => stop.abort(), seconds * 1000);
		let answer: Response;
		let json: { message?: string; erase?: boolean; errors?: Record<string, string[]> };
		try {
			answer = await fetch(`${this.address}/api/v1${path}`, {
				method: body === undefined ? 'GET' : 'POST',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					'X-App-Version': this.version,
					...(this.token ? { Authorization: `Bearer ${this.token}` } : {}),
				},
				body: body === undefined ? undefined : JSON.stringify(body),
				signal: stop.signal,
			});
			// A page of a mobile network ("buy data") is no answer of our server.
			json = await answer.json();
		} catch {
			throw new Offline();
		} finally {
			clearTimeout(timer);
		}
		if (answer.ok) return json as T;
		if (answer.status === 401) throw new SignedOut(json.erase === true);
		if (answer.status === 422)
			throw new Refused(Object.values(json.errors ?? {})[0]?.[0] ?? json.message ?? '');
		throw new Offline();
	}

	askCode(phone: string) {
		return this.call<{ phone: string; demoCode: string | null }>('/sign-in/phone', { phone });
	}
	sendCode(phone: string, code: string, device: string) {
		return this.call<SignInStep>('/sign-in/code', { phone, code, device });
	}
	chooseWho(ticket: string, id: string, device: string) {
		return this.call<SignInStep>('/sign-in/who', { ticket, id, device });
	}
	secondStep(ticket: string, code: string, device: string) {
		return this.call<SignInStep>('/sign-in/second', { ticket, code, device });
	}
	signOut() {
		return this.call('/sign-out', {});
	}
	/** "has" tells which lessons, days and advice are on this phone already, so that they do not travel twice. */
	fetch(since: string | null, has: Record<string, string> = {}) {
		const query = [
			...(since ? [`since=${encodeURIComponent(since)}`] : []),
			...Object.entries(has).map(([name, mark]) => `has[${name}]=${encodeURIComponent(mark)}`),
		].join('&');
		return this.call<Page>(`/sync${query && `?${query}`}`, undefined, 60);
	}
	send(items: WorkRow[]) {
		return this.call<{ results: Result[] }>(
			'/sync',
			{ items: items.map(({ id, kind, at, data }) => ({ id, kind, at, data })) },
			60,
		);
	}
	/** The photo of a receipt, only to look at. It is not kept on the phone. */
	yesPhoto(kind: string, id: string) {
		return this.call<{ image: string }>(`/yes/${kind}/${id}/photo`, undefined, 60);
	}
	sendPhoto(id: string, farmer: string, image: string, about: string | null = null) {
		return this.call<Result>('/photos', { id, farmer, image, about }, 120);
	}
}
