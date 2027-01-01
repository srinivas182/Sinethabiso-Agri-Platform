import { DatabaseSync } from 'node:sqlite';
import { beforeEach, describe, expect, it } from 'vitest';
import { type Api, Offline, SignedOut } from './api';
import { cleanId, cleanPhone } from './id-number';
import { easyPin, Pin } from './pin';
import { alike, Store } from './store';
import { Sync } from './sync';
import type { Day, Db, Farmer, NewFarmer, Page, Result, WorkRow } from './types';

/** The real SQLite, in memory. */
function memory(): Db {
	const db = new DatabaseSync(':memory:');
	return {
		run: async (sql, params = []) => void db.prepare(sql).run(...params),
		all: async <T>(sql: string, params: (string | number | null)[] = []) =>
			db.prepare(sql).all(...params) as T[],
		tx: async (work) => {
			db.exec('BEGIN');
			try {
				await work();
				db.exec('COMMIT');
			} catch (problem) {
				db.exec('ROLLBACK');
				throw problem;
			}
		},
	};
}

let count = 0;
const id = () => `id-${++count}`;
const thandi = (more: Partial<NewFarmer> = {}): NewFarmer => ({
	id: 'thandi',
	name: 'Thandi Nkosi',
	area: 'w12',
	phone: null,
	farms: ['eggs'],
	adults: 2,
	children: 1,
	born: null,
	sex: null,
	face: 0,
	language: 'en',
	id_number: null,
	latitude: null,
	longitude: null,
	answers: {},
	...more,
});
const atServer = (more: Partial<Farmer> = {}): Farmer => ({
	id: 'nomsa',
	number: 'T-AAAA-BBBB',
	name: 'Nomsa',
	area: 'w12',
	phone: null,
	farms: [],
	adults: 1,
	children: 0,
	born: null,
	sex: null,
	face: 2,
	language: 'en',
	answers: {},
	photo: false,
	place: false,
	idEnd: null,
	...more,
});
const page = (farmers: Page['farmers'] = [], more: Partial<Page> = {}): Page => ({
	me: { name: 'Sipho', roles: [] },
	wards: [{ id: 'w12', name: 'Ward 12' }],
	packs: null,
	farmers,
	more: false,
	since: 's1',
	...more,
});

/** A server that does each piece once, like the real one, and a network that can break anywhere. */
class FakeServer {
	done = new Map<string, Result>();
	order: string[] = [];
	photos: string[] = [];
	answers: (item: WorkRow) => Partial<Result> = () => ({ status: 'done' });
	pages: Page[] = [];
	breaks: 'never' | 'before' | 'after' = 'never';
	signedOut: boolean | null = null;
	api = {
		send: async (items: WorkRow[]) => {
			this.cut('before');
			const results = items.map((item) => {
				if (!this.done.has(item.id)) {
					this.order.push(`${item.kind}:${item.farmer}`);
					this.done.set(item.id, { status: 'done', ...this.answers(item), id: item.id });
				}
				return this.done.get(item.id) as Result;
			});
			this.cut('after');
			return { results };
		},
		fetch: async () => {
			this.cut('before');
			return this.pages.shift() ?? page();
		},
		sendPhoto: async (photo: string, farmer: string) => {
			this.cut('before');
			this.photos.push(farmer);
			return { id: photo, status: 'done' as const };
		},
	} as unknown as Api;
	private cut(when: string) {
		if (this.signedOut !== null) throw new SignedOut(this.signedOut);
		if (this.breaks === when) throw new Offline();
	}
}

let store: Store;
let server: FakeServer;
let sync: Sync;
beforeEach(async () => {
	store = new Store(memory(), id);
	await store.open();
	server = new FakeServer();
	sync = new Sync(store, server.api);
	await sync.now();
});

describe('work without network', () => {
	it('is there at once, waits, and goes out one time', async () => {
		server.breaks = 'before';
		await store.add(thandi());
		expect(await sync.now()).toBe('offline');
		expect((await store.farmers()).map((one) => one.name)).toEqual(['Thandi Nkosi']);
		expect(await store.counts()).toMatchObject({ farmers: 1, waiting: 1, problems: 0 });

		server.breaks = 'never';
		server.answers = () => ({ number: 'T-1' });
		expect(await sync.now()).toBe('fresh');
		expect(await store.counts()).toMatchObject({ waiting: 0 });
		expect((await store.farmer('thandi'))?.number).toBe('T-1');
	});

	it('is not doubled when the answer of the server gets lost', async () => {
		await store.add(thandi());
		server.breaks = 'after';
		await sync.now();
		expect(await store.counts()).toMatchObject({ waiting: 1 });
		server.breaks = 'never';
		await sync.now();
		expect(server.order).toEqual(['farmer.add:thandi']);
		expect(await store.counts()).toMatchObject({ waiting: 0, farmers: 1 });
	});

	it('keeps a change that was made after the first try, when the answer got lost', async () => {
		await store.add(thandi());
		server.breaks = 'after';
		await sync.now();
		await store.change('thandi', { children: 5 });
		server.breaks = 'never';
		await sync.now();
		expect(server.order).toEqual(['farmer.add:thandi', 'farmer.change:thandi']);
		expect((await store.farmer('thandi'))?.children).toBe(5);
	});

	it('rewrites a farmer that never left the phone', async () => {
		await store.add(thandi());
		await store.change('thandi', { name: 'Thandiwe Nkosi' });
		await store.answer('thandi', 'share', false, 'May we?');
		const [only, ...rest] = await store.work();
		expect(rest).toEqual([]);
		expect(only?.data).toMatchObject({
			name: 'Thandiwe Nkosi',
			answers: { share: { answer: false, words: 'May we?' } },
		});
	});
});

describe('news from the server', () => {
	it('never wipes out what was written in the field', async () => {
		server.pages = [page([atServer()])];
		await sync.now();
		server.breaks = 'before';
		await store.change('nomsa', { children: 4 });
		await store.receive(page([atServer({ adults: 9 })]));
		expect(await store.farmer('nomsa')).toMatchObject({ adults: 9, children: 4 });
	});

	it('removes who is gone, and everybody of a ward that is not mine any more', async () => {
		await store.receive(page([atServer(), atServer({ id: 'b', name: 'B', area: 'w12' })]));
		await store.receive(page([{ id: 'b', gone: true }]));
		expect((await store.farmers()).map((one) => one.id)).toEqual(['nomsa']);
		await store.receive(page([], { wards: [{ id: 'w31', name: 'Ward 31' }] }));
		expect(await store.farmers()).toEqual([]);
	});

	it('comes in pages', async () => {
		server.pages = [
			page([atServer({ id: 'a', name: 'A' })], { more: true }),
			page([atServer({ id: 'b', name: 'B' })]),
		];
		await sync.now();
		expect((await store.counts()).farmers).toBe(2);
	});
});

describe('problems', () => {
	it('shows refused work, holds back what depends on it, and sends it again after the repair', async () => {
		server.answers = (item) =>
			item.kind === 'farmer.add' && item.data.id_number === 'wrong'
				? { status: 'refused', message: 'The ID number has a mistake.' }
				: {};
		await store.add(
			thandi({ id_number: 'wrong', answers: { photo: { answer: true, words: 'x', at: '' } } }),
			'photo-data',
		);
		await store.add(thandi({ id: 'zanele', name: 'Zanele' }));
		await sync.now();
		await store.change('thandi', { adults: 7 });
		await sync.now();
		expect(await store.counts()).toMatchObject({ problems: 1, farmers: 2 });
		expect(server.order).toEqual(['farmer.add:thandi', 'farmer.add:zanele']);
		expect(server.photos).toEqual([]);

		const [problem] = await store.work('refused');
		expect(problem?.message).toBe('The ID number has a mistake.');
		await store.again(problem?.id ?? '', { id_number: null });
		await sync.now();
		expect(await store.counts()).toMatchObject({ problems: 0, waiting: 0 });
		expect(server.order.slice(2)).toEqual(['farmer.add:thandi', 'farmer.change:thandi']);
		expect(server.photos).toEqual(['thandi']);
	});

	it.each([
		[true, 4, [{ was: { adults: 3, children: 0 }, now: { adults: 4, children: 2 } }]],
		[false, 3, [{ was: { adults: 1, children: 0 }, now: { children: 2 } }]],
	])('lets a person choose when two people changed the same (mine: %s)', async (mine, adults, sent) => {
		await store.receive(page([atServer()]));
		server.answers = () => ({
			status: 'conflict',
			message: 'Somebody else changed this farmer too.',
			here: { adults: 3 },
		});
		await store.change('nomsa', { adults: 4, children: 2 });
		await sync.now();
		const [clash] = await store.work('conflict');
		await store.choose(clash?.id ?? '', mine);
		expect(await store.farmer('nomsa')).toMatchObject({ adults, children: 2 });
		expect((await store.work('waiting')).map((one) => one.data)).toMatchObject(sent);
		server.answers = () => ({});
		await sync.now();
		expect(await store.counts()).toMatchObject({ problems: 0, waiting: 0 });
	});

	it('throws a new farmer away with everything that belongs to it', async () => {
		await store.add(thandi({ answers: { photo: { answer: true, words: 'x', at: '' } } }), 'photo-data');
		const [work] = await store.work();
		await store.throwAway(work?.id ?? '');
		expect(await store.counts()).toEqual({ farmers: 0, ask: 0, waiting: 0, problems: 0 });
	});
});

describe('consent', () => {
	it('keeps a photo only after a yes, and lets it go at a no', async () => {
		await store.add(thandi(), 'photo-data');
		expect(await store.photoOf('thandi')).toBeNull();
		await store.answer('thandi', 'photo', true, 'May we?');
		await store.keepPhoto('thandi', 'photo-data');
		expect(await store.photoOf('thandi')).toBe('photo-data');
		await store.answer('thandi', 'photo', false, 'May we?');
		expect(await store.photoOf('thandi')).toBeNull();
	});
	it('forgets the place at a no', async () => {
		await store.add(
			thandi({ latitude: 1, longitude: 2, answers: { place: { answer: true, words: 'x', at: '' } } }),
		);
		expect((await store.farmer('thandi'))?.place).toBe(true);
		await store.answer('thandi', 'place', false, 'x');
		expect((await store.work())[0]?.data).toMatchObject({ latitude: null, longitude: null });
		expect((await store.farmer('thandi'))?.place).toBe(false);
	});
});

describe('the sync itself', () => {
	it('says when this phone may not be used any more', async () => {
		server.signedOut = true;
		expect(await sync.now()).toBe('erase');
		server.signedOut = false;
		expect(await sync.now()).toBe('signed-out');
	});
	it('runs once when it is started many times, and still sends what came in between', async () => {
		await store.add(thandi());
		await Promise.all([sync.now(), sync.now(), store.add(thandi({ id: 'b', name: 'B' })), sync.now()]);
		await sync.now();
		expect(server.order.sort()).toEqual(['farmer.add:b', 'farmer.add:thandi']);
	});
	it('does not run for ever when the server answers nonsense', async () => {
		await store.add(thandi());
		(server.api as { send: unknown }).send = async () => ({ results: [] });
		expect(await sync.now()).toBe('offline');
	});
});

describe('finding people', () => {
	it('finds by a part of the name without accents, by phone and by number', async () => {
		await store.receive(
			page([
				atServer({ name: 'Nomsà Dlamini', phone: '+27821234567' }),
				atServer({ id: 'x', number: 'T-X', name: 'Bheki' }),
			]),
		);
		for (const search of ['dlam', 'NOMSA', '082 123 4567', 't-aaaa-bbbb', 'taaaabbbb'])
			expect((await store.farmers({ search })).map((one) => one.id)).toEqual(['nomsa']);
		expect(await store.farmers({ search: '%' })).toHaveLength(2);
	});
	it('notices a name that sounds the same', async () => {
		await store.receive(page([atServer({ name: 'Nomsa Dlamini' })]));
		expect(await store.doubles('Nomsa Dlamin', null)).toHaveLength(1);
		expect(await store.doubles('Nandi Zulu', null)).toHaveLength(0);
		expect(alike('Thandi', 'thandi')).toBe(1);
	});
});

describe('the four numbers', () => {
	const make = () => {
		const box = new Map<string, string>();
		const safe = {
			get: async (k: string) => box.get(k) ?? null,
			set: async (k: string, v: string) => void box.set(k, v),
			remove: async (k: string) => void box.delete(k),
		};
		return {
			box,
			pin: new Pin(
				safe,
				async (text) => `#${text}`,
				() => 'salt',
			),
		};
	};
	it('opens with the right ones and closes after five wrong tries', async () => {
		const { pin } = make();
		await pin.choose('2580');
		expect(await pin.check('0000')).toBe(4);
		expect(await pin.check('2580')).toBe(true);
		for (const left of [4, 3, 2, 1, 0]) expect(await pin.check('0000')).toBe(left);
		expect(await pin.check('2580')).toBe(0);
	});
	it('warns for numbers that everybody guesses', () => {
		expect(['1111', '1234', '9876'].every(easyPin)).toBe(true);
		expect(['2580', '1357', '1122'].some(easyPin)).toBe(false);
	});
});

it('reads numbers like the server does', () => {
	expect(cleanId('800101 5009 087')).toBe('8001015009087');
	expect(cleanId('8001015009088')).toBeNull();
	expect(cleanPhone('082 123 4567')).toBe('+27821234567');
	expect(cleanPhone('082 123')).toBeNull();
});

describe('training', () => {
	const today = {
		id: 'd1',
		lesson: 'eggs',
		area: 'w12',
		place: 'School hall',
		day: '2027-01-08',
		time: '09:00',
	};
	const atServerDay = (more: Partial<Day> = {}): Day => ({
		...today,
		trainer: 'Lerato',
		done: false,
		guests: [],
		...more,
	});
	const news = (days: Day[], mark = 'm1'): Partial<Page> => ({ news: { days: { mark, value: days } } });
	const dayOne = async () => (await store.day('d1')) as Day;
	beforeEach(() => store.receive(page([atServer()], news([]))));

	it('does a whole training day without network, and the server hears it in the right order', async () => {
		server.breaks = 'before';
		await store.planDay(today);
		await store.came(await dayOne(), 'nomsa', true);
		await store.learned('nomsa', 'eggs', [0, 1, 0], true);
		await store.finishDay(await dayOne(), true);
		expect(await sync.now()).toBe('offline');
		expect(await dayOne()).toMatchObject({ guests: ['nomsa'], done: true, trainer: 'Sipho' });
		expect((await store.farmer('nomsa'))?.learned).toEqual({ eggs: 'passed' });

		server.breaks = 'never';
		await sync.now();
		expect(server.order.map((one) => one.split(':')[0])).toEqual([
			'training.add',
			'training.came',
			'lesson.done',
			'training.done',
		]);
		// The news with the day did not come yet, and it is still on the screen.
		expect(await dayOne()).toMatchObject({ guests: ['nomsa'], done: true });
		expect((await store.farmer('nomsa'))?.learned).toEqual({ eggs: 'passed' });
		expect(await store.counts()).toMatchObject({ waiting: 0, farmers: 1 });
	});
	it('sends only the last touch, and nothing when it is as before', async () => {
		await store.receive(page([], news([atServerDay()], 'm2')));
		await store.came(await dayOne(), 'nomsa', true);
		await store.came(await dayOne(), 'nomsa', false);
		expect(await store.counts()).toMatchObject({ waiting: 0 });
		await store.came(await dayOne(), 'nomsa', true);
		expect(await store.counts()).toMatchObject({ waiting: 1 });
		await sync.now();
		await store.came(await dayOne(), 'nomsa', false);
		expect((await dayOne()).guests).toEqual([]);
		expect((await store.farmer('nomsa'))?.learned).toEqual({});
	});
	it('hears two quick touches as yes and no', async () => {
		await store.receive(page([], news([atServerDay()], 'm2')));
		const day = await dayOne();
		await Promise.all([store.touch(day, 'nomsa'), store.touch(day, 'nomsa')]);
		expect((await dayOne()).guests).toEqual([]);
		expect(await store.counts()).toMatchObject({ waiting: 0 });
	});
	it('takes back a mark that was on its way', async () => {
		await store.receive(page([], news([atServerDay()], 'm2')));
		await store.came(await dayOne(), 'nomsa', true);
		server.breaks = 'after';
		await sync.now();
		await store.came(await dayOne(), 'nomsa', false);
		expect(await store.counts()).toMatchObject({ waiting: 2 });
		server.breaks = 'never';
		await sync.now();
		expect((await dayOne()).guests).toEqual([]);
	});
	it('holds the list back when the day was refused, and throws both away together', async () => {
		server.answers = (item) =>
			item.kind === 'training.add' ? { status: 'refused', message: 'Not your ward.' } : { status: 'done' };
		await store.planDay(today);
		await store
			.nextWork(1)
			.then((items) => server.api.send(items))
			.then(({ results }) => store.finish(results));
		await store.came(await dayOne(), 'nomsa', true);
		await sync.now();
		expect(server.order).toEqual(['training.add:d1']);
		const [refused] = await store.work('refused');
		await store.throwAway(refused?.id ?? '');
		expect(await store.work()).toEqual([]);
		expect(await store.farmers()).toHaveLength(1);
		expect((await store.farmer('nomsa'))?.learned ?? {}).toEqual({});
	});
	it('a new farmer comes to a training before the phone ever had network', async () => {
		server.breaks = 'before';
		await store.add(thandi());
		await store.planDay(today);
		await store.came(await dayOne(), 'thandi', true);
		expect((await store.farmer('thandi'))?.learned).toEqual({ eggs: 'came' });
		server.breaks = 'never';
		await sync.now();
		expect(server.order).toEqual(['farmer.add:thandi', 'training.add:d1', 'training.came:thandi']);
	});
	it('knows who still needs a lesson, and forgets all of it when the module is off', async () => {
		await store.receive(
			page([atServer({ farms: ['eggs'] }), atServer({ id: 'bheki', name: 'Bheki', farms: ['fish'] })]),
		);
		const names = async (farms: string[]) =>
			(await store.stillNeed({ id: 'eggs', farms })).map((one) => one.name);
		expect(await names(['eggs'])).toEqual(['Nomsa']);
		expect(await names([])).toEqual(['Bheki', 'Nomsa']);
		await store.learned('nomsa', 'eggs', [0], true);
		expect(await names(['eggs'])).toEqual([]);
		await store.receive(page([], { news: { days: { mark: 'off', value: null } } }));
		expect(await store.news('days')).toBeNull();
		expect(await store.marks()).toEqual({ days: 'off' });
	});
});
