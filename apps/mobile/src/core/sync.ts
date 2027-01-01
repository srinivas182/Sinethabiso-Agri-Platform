import { type Api, Offline, SignedOut } from './api';
import type { Store } from './store';

export type SyncState = 'sending' | 'fresh' | 'offline' | 'signed-out' | 'erase';

/** First everything goes out, then the news comes in, and photos last. It can stop anywhere and start again. */
export class Sync {
	private running: Promise<SyncState> | null = null;
	private askedAgain = false;

	constructor(
		private readonly store: Store,
		private readonly api: Api,
		private readonly tell: (state: SyncState) => void = () => {},
	) {}

	/** Pressing twice, or a network that comes back while we send, never starts it twice. */
	now(): Promise<SyncState> {
		if (this.running) {
			this.askedAgain = true;
			return this.running;
		}
		this.running = this.work().finally(() => {
			this.running = null;
		});
		return this.running;
	}

	private async work(): Promise<SyncState> {
		this.tell('sending');
		let state: SyncState = 'fresh';
		try {
			do {
				this.askedAgain = false;
				await this.round();
			} while (this.askedAgain);
		} catch (problem) {
			if (problem instanceof SignedOut) state = problem.erase ? 'erase' : 'signed-out';
			else if (problem instanceof Offline) state = 'offline';
			else throw problem;
		}
		this.tell(state);
		return state;
	}

	private async round() {
		for (let items = await this.store.nextWork(25); items.length > 0; items = await this.store.nextWork(25)) {
			const { results } = await this.api.send(items);
			const mine = results.filter((one) => items.some((item) => item.id === one.id));
			await this.store.finish(mine);
			// An answer that says nothing about our work must not send it for ever.
			if (mine.length === 0) throw new Offline();
		}
		for (let more = true; more; ) {
			const page = await this.api.fetch(await this.store.meta('since'), await this.store.marks());
			await this.store.receive(page);
			more = page.more;
		}
		for (let photo = await this.store.nextPhoto(); photo; photo = await this.store.nextPhoto()) {
			const result = await this.api.sendPhoto(photo.id, photo.farmer, photo.image, photo.about);
			await this.store.finishPhoto({ ...result, id: photo.id });
		}
	}
}
