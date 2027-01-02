import { readFileSync } from 'node:fs';
import { DatabaseSync } from 'node:sqlite';
import { beforeEach, describe, expect, it } from 'vitest';
import { applyAnimals, fewer, groupStage } from './animals';
import { type Api, Offline, SignedOut } from './api';
import { applyAsk, passagesOf, type Questions } from './ask';
import {
	applyBring,
	type Bring,
	type BringLoad,
	type BringStop,
	type BringWork,
	lotCode,
	placesOf,
} from './bring';
import { applyCost, type CostNews, toCents } from './costs';
import { sureness } from './eyes';
import { addDays, applyFarm, expected, harvestTime, landSize, stage } from './farm';
import { applyPlants, applyTrip, loadsOf, peopleOf, signLine, type Trip } from './giving';
import { cleanId, cleanPhone } from './id-number';
import { applyPay, bankNames, wrongWay } from './money';
import { applyNursery, batchCode, jobsOf, type Nursery, toCheck } from './nursery';
import { easyPin, Pin } from './pin';
import { rightProblem } from './rights';
import { inOrder, nextFor } from './round';
import { alike, Store } from './store';
import { Sync } from './sync';
import type {
	AnimalKind,
	AnimalWork,
	Corner,
	Crop,
	Day,
	Db,
	Farm,
	Farmer,
	Group,
	NewFarmer,
	Page,
	Planting,
	Product,
	Result,
	WeighWork,
	WorkRow,
} from './types';
import { cardNumber, netOf, readScaleLine, sells, slipNumber } from './weighing';
import type { YesCard } from './yes';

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
		sendPhoto: async (photo: string, farmer: string, _image: string, about: string | null) => {
			this.cut('before');
			this.photos.push(about ?? farmer);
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

describe('the farm', () => {
	const spinach: Crop = {
		...{ id: 'spinach', picture: 'spinach', name: { en: 'Spinach' }, kind: 'crop', days: 60, weeks: 12 },
		...{ harvestMonths: [], fullAfterYears: null, kgPerPlant: 1, months: [] },
	};
	const peach: Crop = {
		...spinach,
		id: 'peach',
		kind: 'tree',
		days: null,
		weeks: null,
		harvestMonths: [11, 12, 1],
		fullAfterYears: 5,
		kgPerPlant: 25,
	};
	const f = { farmer: 'nomsa' };
	const planted = {
		kind: 'planting.add',
		data: { ...f, id: 'p1', crop: 'spinach', plot: null, day: '2026-11-01', plants: 200, variety: null },
	} as const;
	const spray = (day: string, wait: number) =>
		({
			kind: 'crop.care',
			data: { ...f, planting: 'p1', kind: 'spray', day, spray: 'Green bottle', wait },
		}) as const;
	const pick = (day: string, kg: number) =>
		({ kind: 'crop.harvest', data: { ...f, planting: 'p1', kg, day } }) as const;
	const worms = {
		kind: 'crop.problem',
		data: { ...f, id: 'w1', planting: 'p1', kind: 'worms', note: null },
	} as const;

	// The same numbers as in tests/Feature/CropsTest.php, so that phone and server never disagree.
	it('counts like the server', () => {
		expect(harvestTime(spinach, '2026-12-01', '2027-01-15')).toEqual({
			first: '2027-01-30',
			last: '2027-04-23',
		});
		expect(harvestTime(peach, '2018-08-01', '2027-01-15')).toEqual({
			first: '2026-11-01',
			last: '2027-01-31',
		});
		expect(harvestTime(peach, '2018-08-01', '2027-02-01')).toEqual({
			first: '2027-11-01',
			last: '2028-01-31',
		});
		const kg = (day: string, lost = 0) => expected(peach, { plants: 10, lost, day }, '2027-11-01');
		expect([kg('2026-08-01'), kg('2024-08-01'), kg('2015-08-01'), kg('2015-08-01', 20)]).toEqual([
			0, 125, 250, 200,
		]);
		const square: Corner[] = [
			[-27.75, 29.93],
			[-27.75, 29.931015],
			[-27.749102, 29.931015],
			[-27.749102, 29.93],
		];
		expect(landSize(square)).toBeGreaterThan(9900);
		expect(landSize(square)).toBeLessThan(10100);
		expect(landSize(square.slice(0, 2))).toBe(0);
	});
	it('knows what to wait for', () => {
		const farm = [planted, spray('2027-01-14', 7), spray('2027-01-15', 0), pick('2027-01-15', 2.5)].reduce(
			(now: Farm | null, work) => applyFarm(now, work, 'Sipho', true),
			null,
		);
		const one = farm?.plantings[0] as Planting;
		expect(one).toMatchObject({ safe: '2027-01-21', kg: 2.5 });
		expect(one.diary[0]).toMatchObject({ kind: 'harvest', early: true, by: 'Sipho' });
		expect(stage(spinach, one, '2027-01-15')).toMatchObject({ now: true, part: 1, kg: 200 });
	});
	it('works a day on a farm without network, and the photo of the plant goes last', async () => {
		await store.receive(page([atServer({ answers: { place: false } })]));
		server.breaks = 'before';
		await store.farm({ kind: 'plot.add', data: { ...f, id: 'l1', name: 'River', m2: 400, shape: null } });
		await store.farm(planted);
		await store.farm(pick('2027-01-15', 3));
		await store.farm(worms, 'plant');
		await sync.now();
		expect((await store.farmer('nomsa'))?.farm).toMatchObject({
			plots: [{ name: 'River', walked: false }],
			plantings: [{ kg: 3, problems: [{ kind: 'worms', open: true }] }],
		});
		// A photo of a plant is no photo of her, and her "no" does not erase it.
		expect(await store.photoOf('nomsa')).toBeNull();
		await store.answer('nomsa', 'photo', false, 'May we?');
		server.breaks = 'never';
		server.pages = [page([])];
		await sync.now();
		expect(server.order.map((one) => one.split(':')[0])).toEqual([
			'plot.add',
			'planting.add',
			'crop.harvest',
			'crop.problem',
			'farmer.answer',
		]);
		expect(server.photos).toEqual(['problem:w1']);
		expect(await store.counts()).toMatchObject({ waiting: 0 });
		// Sent, and still on the screen before the news comes.
		expect((await store.farmer('nomsa'))?.farm?.plantings[0]?.kg).toBe(3);
		expect((await store.farmer('nomsa'))?.photo).toBe(false);
	});
	it('asks the photo AI without network, and the answer of the officer is what stays', async () => {
		await store.receive(page([atServer()]));
		await store.farm(planted);
		await store.farm(worms, 'plant', true);
		expect((await store.farmer('nomsa'))?.seen?.w1?.status).toBe('waiting');
		expect(await store.waitsForEyes()).toBe(true);
		server.pages = [page([])];
		await sync.now();
		expect(server.order.map((one) => one.split(':')[0])).toEqual([
			'planting.add',
			'crop.problem',
			'photo.ask',
		]);
		expect(server.photos).toEqual(['problem:w1']);
		await store.farm({
			kind: 'photo.decide',
			data: { ...f, problem: 'w1', right: 'none', answer: 'Give less water' },
		});
		const nomsa = await store.farmer('nomsa');
		expect(nomsa?.seen?.w1?.right).toBe('none');
		expect(nomsa?.farm?.plantings[0]?.problems[0]?.answer).toBe('Give less water');
		// Without a photo there is nothing to ask.
		await store.farm({ ...worms, data: { ...worms.data, id: 'w2' } }, null, true);
		expect((await store.farmer('nomsa'))?.seen?.w2).toBeUndefined();
		expect([39, 40, 70].map(sureness)).toEqual(['Not sure', 'Maybe', 'Quite sure']);
	});
	it('throws a refused planting away with everything that hangs on it', async () => {
		await store.receive(page([atServer()]));
		server.answers = (item) => ({ status: item.kind === 'planting.add' ? 'refused' : 'done' });
		await store.farm(planted);
		await store.farm(worms, 'plant', true);
		await store
			.nextWork(1)
			.then((items) => server.api.send(items))
			.then(({ results }) => store.finish(results));
		const [refused] = await store.work('refused');
		await store.throwAway(refused?.id ?? '');
		expect(await store.counts()).toMatchObject({ waiting: 0, problems: 0 });
		expect((await store.farmer('nomsa'))?.farm?.plantings ?? []).toEqual([]);
	});
	it('opens on a phone that had the app before', async () => {
		const db = memory();
		await db.run(
			`CREATE TABLE photos (id TEXT PRIMARY KEY, farmer TEXT NOT NULL, image TEXT NOT NULL, state TEXT NOT NULL DEFAULT 'waiting', message TEXT)`,
		);
		await db.run(`INSERT INTO photos (id, farmer, image) VALUES ('a', 'nomsa', 'face')`);
		const old = new Store(db, id);
		await old.open();
		await old.open();
		expect(await old.photoOf('nomsa')).toBe('face');
	});
});

describe('the animals', () => {
	const layers: AnimalKind = {
		...{ id: 'layers', picture: 'hen', name: { en: 'Laying hens' }, type: 'eggs' },
		...{ layFrom: 20, readyWeeks: null, kgEach: null, deathsLimit: 1, plan: [] },
	};
	const today = '2027-01-15';
	const f = { farmer: 'nomsa', group: 'g1' };
	const add = {
		kind: 'animals.add',
		data: { farmer: 'nomsa', id: 'g1', animals: 'layers', name: null, number: 100, weeks: 30, day: today },
	} as const;
	const empty = { broken: null, kg: null, temperature: null, colour: null };
	const on = (kind: string, count: number | null, day = today) =>
		({ kind: 'animals.day', data: { ...f, ...empty, kind, day, count } }) as const;
	const medicine = (day: string, waitEggs: number, waitMeat: number) =>
		({
			kind: 'animals.medicine',
			data: { ...f, kind: 'medicine', day, medicine: 'White bag', waitEggs, waitMeat },
		}) as const;
	const cough = { kind: 'animals.problem', data: { ...f, id: 'w1', kind: 'cough', note: null } } as const;
	const after = (...work: AnimalWork[]) =>
		work.reduce((now: Group[], one) => applyAnimals(now, one, 'Sipho', today), [])[0] as Group;

	// The same numbers as in tests/Feature/LivestockTest.php, so that phone and server never disagree.
	it('counts like the server', () => {
		const one = after(add, on('eggs', 60), on('eggs', 20), on('dead', 1), on('sold', 9));
		expect(one).toMatchObject({
			eggs: 80,
			number: 90,
			dead: 1,
			sold: 9,
			eggDays: { [today]: 80 },
			deadWeek: 1,
		});
		expect(groupStage(one, layers, today)).toMatchObject({ now: true, many: false, wait: null });
		expect(groupStage(after(add, on('dead', 3)), layers, today).many).toBe(true);
		expect(groupStage(after(add, on('dead', 3, '2027-01-08')), layers, today).many).toBe(false);
	});
	it('keeps the longest waiting time, and eggs in it are no harvest', () => {
		const one = after(
			add,
			medicine('2027-01-14', 7, 14),
			medicine('2027-01-14', 0, 0),
			on('eggs', 50),
			on('sold', 1),
		);
		expect(one).toMatchObject({
			eggsSafe: '2027-01-21',
			meatSafe: '2027-01-28',
			eggs: 0,
			eggDays: { [today]: 50 },
		});
		expect(one.diary.slice(0, 2).map((row) => row.early)).toEqual([true, true]);
		expect(groupStage(one, layers, '2027-01-21').wait).toBeNull();
	});
	it('sees that there are far fewer eggs', () => {
		const days = (...counts: number[]) =>
			Object.fromEntries(counts.map((count, n) => [addDays(today, n - counts.length), count]));
		expect(fewer(days(62, 64, 61, 63, 65, 62, 60, 41, 38, 36), today)).toBe(true);
		expect(fewer(days(62, 64, 61, 63, 65, 62, 60, 61, 58, 56), today)).toBe(false);
		expect(fewer(days(62, 20, 20, 20), today)).toBe(false);
	});
	it('works a day without network, and throws refused animals away with all that hangs on them', async () => {
		await store.receive(page([atServer()]));
		server.breaks = 'before';
		await store.farm(add);
		await store.farm(on('eggs', 70));
		await store.farm(cough, 'hen');
		await sync.now();
		expect((await store.farmer('nomsa'))?.animals).toMatchObject([
			{ number: 100, eggs: 70, problems: [{ kind: 'cough' }] },
		]);
		server.breaks = 'never';
		server.pages = [page([])];
		await sync.now();
		expect(server.photos).toEqual(['animal:w1']);
		expect(await store.counts()).toMatchObject({ waiting: 0 });

		server.answers = (item) => ({ status: item.kind === 'animals.add' ? 'refused' : 'done' });
		const second = { ...add, data: { ...add.data, id: 'g2' } };
		await store.farm(second);
		await store.farm({ ...cough, data: { ...cough.data, id: 'w2', group: 'g2' } }, 'hen');
		await store
			.nextWork(1)
			.then((items) => server.api.send(items))
			.then(({ results }) => store.finish(results));
		const [refused] = await store.work('refused');
		await store.throwAway(refused?.id ?? '');
		expect(await store.counts()).toMatchObject({ waiting: 0, problems: 0 });
		expect((await store.farmer('nomsa'))?.animals).toHaveLength(1);
	});
});

describe('the scale', () => {
	const products: Product[] = [
		{ key: 'crop:cabbage', name: { en: 'Cabbage' }, picture: 'cabbage', unit: 'kg' },
		{ key: 'eggs:layers', name: { en: 'Eggs' }, picture: 'egg', unit: 'eggs' },
	];
	const queue = ['270115-AAAAA-AAAAA', '270115-BBBBB-BBBBB'].map((number) => ({
		...{
			number,
			name: 'Spinach',
			picture: 'spinach',
			unit: 'kg' as const,
			net: 5,
			crates: 1,
			point: null,
			at: '',
		},
	}));
	const news = { weighing: { mark: 'a', value: { weigh: true, grade: true, products, points: [], queue } } };
	const number = '270115-K7QM4-XZPRT';
	const add: WeighWork & { kind: 'weigh.add' } = {
		kind: 'weigh.add',
		data: {
			farmer: 'nomsa',
			number,
			product: 'crop:cabbage',
			crates: [12.5, 11.25],
			tare: 1.5,
			point: null,
			agreed: true,
			source: 'hand',
		},
	};
	const planting = {
		id: 'p',
		crop: 'cabbage',
		plot: null,
		day: '2026-11-01',
		plants: 1,
		variety: null,
		lost: 0,
		kg: 0,
		safe: '2027-01-20',
		diary: [],
		problems: [],
	};

	it('makes numbers that the server knows, and adds up crates', () => {
		const made = slipNumber('2027-01-15', '00011f20ff1f10090807');
		expect(made).toBe('270115-23Z2Z-ZJBA9');
		expect(made).toMatch(/^\d{6}-[2-9A-HJ-NP-Z]{5}-[2-9A-HJ-NP-Z]{5}$/);
		expect([netOf([12.5, 11.25, 9], 1.5, 'kg'), netOf([30, 30, 12], 1.5, 'eggs')]).toEqual([28.25, 72]);
		expect(cardNumber('https://x/t-24c6-n8mz')).toBe('T-24C6-N8MZ');
		expect(cardNumber('hello')).toBeNull();
	});
	it('reads what most scales send', () => {
		expect(readScaleLine('ST,GS,+  12.34kg')).toEqual({ kg: 12.34, steady: true });
		expect(readScaleLine('US,NT,-  500 g')).toEqual({ kg: -0.5, steady: false });
		expect(readScaleLine('hello')).toBeNull();
	});
	it('refuses food with spray on it, also without network', async () => {
		await store.receive(page([atServer({ farm: { plots: [], plantings: [planting] } })], { news }));
		const nomsa = (await store.farmer('nomsa')) as Farmer;
		expect(sells(nomsa, '2027-01-15')['crop:cabbage']).toEqual({ until: '2027-01-20', why: 'spray' });
		expect(sells(nomsa, '2027-01-20')['crop:cabbage']).toBeNull();
		await store.weigh(add);
		expect((await store.farmer('nomsa'))?.slips).toMatchObject([
			{ number, net: 20.75, state: 'refused', reason: 'spray' },
		]);
	});
	it('keeps a slip through a day without network, and throws a refused one away with its change', async () => {
		await store.receive(page([atServer()], { news }));
		server.breaks = 'before';
		await store.weigh(add);
		const change = {
			...{ farmer: 'nomsa', number, id: 'c1', kind: 'weight' as const },
			now: 20,
			why: 'Wrong',
		};
		await store.weigh({ kind: 'weigh.change', data: change });
		await sync.now();
		expect(await store.mySlips('2027-01-15')).toMatchObject([
			{ number, net: 20.75, asked: true, farmer: { id: 'nomsa' } },
		]);
		server.breaks = 'never';
		server.answers = (item) => ({ status: item.kind === 'weigh.add' ? 'refused' : 'done' });
		await store
			.nextWork(1)
			.then((items) => server.api.send(items))
			.then(({ results }) => store.finish(results));
		const [refused] = await store.work('refused');
		await store.throwAway(refused?.id ?? '');
		expect(await store.counts()).toMatchObject({ waiting: 0, problems: 0 });
		expect((await store.farmer('nomsa'))?.slips ?? []).toEqual([]);
	});
	it('grades food that belongs to nobody on this phone, with the photo last', async () => {
		await store.receive(page([atServer()], { news }));
		server.breaks = 'before';
		await store.grade(
			{ kind: 'weigh.grade', data: { number: '270115-AAAAA-AAAAA', grade: 'refused', reason: 'dirty' } },
			'food',
		);
		await sync.now();
		expect((await store.toGrade()).map((one) => one.number)).toEqual(['270115-BBBBB-BBBBB']);
		server.breaks = 'never';
		server.pages = [page([])];
		await sync.now();
		expect(server.photos).toEqual(['slip:270115-AAAAA-AAAAA']);
		expect(await store.counts()).toMatchObject({ farmers: 1, waiting: 0 });
		expect(await store.toGrade()).toHaveLength(1);
	});
});

describe('the round', () => {
	const visit = (more: object = {}) => ({
		...{ farmer: 'nomsa', id: 'v1', state: 'good' as const, about: [], note: null, next: null, card: false },
		...more,
	});
	const job = (id: string, more: object = {}) => ({
		...{
			id,
			kind: 'other',
			words: 'Count the crates',
			due: '2027-01-15',
			by: 'Naledi',
			late: false,
			farmer: null,
		},
		...more,
	});
	const news = (jobs: ReturnType<typeof job>[]) => ({
		news: { round: { mark: 'r', value: { visits: true, every: 30, jobs } } },
	});

	it('puts who needs us most on top', () => {
		const known = (id: string, last: string, more: object = {}) =>
			atServer({ id, name: id, visit: { last, state: 'good', next: null, by: 'Sipho', ...more } });
		const sick = { id: 'x', kind: 'worms', note: null, photo: false, answer: null, by: null, open: true };
		const planting = {
			id: 'p',
			crop: 'c',
			plot: null,
			day: '2026-11-01',
			plants: 1,
			variety: null,
			lost: 0,
			kg: 0,
		};
		const all = [
			known('anna', '2026-12-10'),
			known('bheki', '2026-12-01'),
			known('cindy', '2027-01-10', { next: '2027-01-14' }),
			known('dumi', '2027-01-12', { state: 'help' }),
			known('elsie', '2027-01-13'),
			atServer({ id: 'fana', name: 'fana' }),
			{
				...known('gugu', '2027-01-14'),
				farm: { plots: [], plantings: [{ ...planting, safe: null, diary: [], problems: [sick] }] },
			},
		];
		const order = inOrder(all, '2027-01-15', 30).map(({ farmer, next }) => `${farmer.id}:${next.why}`);
		expect(order).toEqual([
			'dumi:help',
			'gugu:help',
			'cindy:promised',
			'fana:never',
			'bheki:long',
			'anna:long',
		]);
		expect(nextFor(all[6] as Farmer, '2027-01-15', 30)?.problem).toBe('worms');
	});
	it('takes a farm from the list at once, also without network, and the job to go there', async () => {
		const go = job('j1', { kind: 'visit', farmer: { id: 'nomsa', name: 'Nomsa', phone: null } });
		await store.receive(page([atServer()], news([go, job('j2')])));
		expect((await store.toVisit('2027-01-15', 5)).amount).toBe(1);
		server.breaks = 'before';
		await store.visit({ kind: 'visit.add', data: visit() });
		await store.jobDone({ kind: 'job.done', data: { task: 'j2', title: 'Count', answer: null } });
		await sync.now();
		expect((await store.toVisit(new Date().toISOString().slice(0, 10), 5)).amount).toBe(0);
		expect(await store.myJobs()).toEqual([]);
		expect(await store.counts()).toMatchObject({ farmers: 1, waiting: 2 });
		server.breaks = 'never';
		server.pages = [page([])];
		await sync.now();
		expect(server.order).toEqual(['visit.add:nomsa', 'job.done:j2']);
		// Sent, and still not on the list before the next news.
		expect(await store.myJobs()).toEqual([]);
		expect((await store.farmer('nomsa'))?.visit).toMatchObject({ state: 'good', by: 'Sipho' });
	});
	it('gives a job back when the office refuses it and somebody throws it away', async () => {
		await store.receive(page([], news([job('j2')])));
		server.answers = () => ({ status: 'refused', message: 'This job was taken back.' });
		await store.jobDone({ kind: 'job.done', data: { task: 'j2', title: 'Count', answer: 'x' } });
		await sync.now();
		const [refused] = await store.work('refused');
		await store.throwAway(refused?.id ?? '');
		expect((await store.myJobs()).map((one) => one.id)).toEqual(['j2']);
	});
});

describe('the nursery', () => {
	const file = JSON.parse(readFileSync('../web/tests/Fixtures/nursery-jobs.json', 'utf8'));
	const way = { ...file.batches[0].way, cells: 200, sprout_percent: 80, hold_days: 10 };
	const known = (): Nursery => ({
		write: true,
		release: false,
		nurseries: [{ id: 'n', name: 'River nursery' }],
		places: file.places,
		batches: file.batches.map((one: object) => ({
			...one,
			way,
			trays: 10,
			seeds: 2000,
			alive: 1800,
			look: null,
			safe: null,
		})),
		lots: [{ id: 'lot', nursery: 'n', left: 5000, crop: 'spinach' } as Nursery['lots'][number]],
		sprays: [],
	});

	it('finds the same jobs as the server', () => {
		expect(
			jobsOf(file.batches, file.places, file.day).map((one) => [one.kind, one.place, one.batch, one.late]),
		).toEqual(file.jobs);
	});

	it('puts unsent work on top, so that a job is gone at once', () => {
		const day = file.day;
		let now = applyNursery(
			known(),
			{ kind: 'nursery.water', data: { at: 'tunnel', day } },
			`${day}T08:00:00Z`,
		);
		expect(jobsOf(now.batches, now.places, day).filter((one) => one.kind === 'water')).toHaveLength(1);
		now = applyNursery(
			now,
			{ kind: 'nursery.sow', data: { batch: 'late', lot: 'lot', place: 'warm', trays: 12, day } },
			`${day}T08:00:00Z`,
		);
		expect(now.lots[0]?.left).toBe(2600);
		expect(now.batches.find((one) => one.id === 'late')).toMatchObject({
			state: 'growing',
			seeds: 2400,
			ready: '2027-03-17',
			old: '2027-03-27',
		});
		now = applyNursery(
			now,
			{ kind: 'nursery.lose', data: { batch: 'up', plants: 1800, reason: 'dry', day } },
			`${day}T08:00:00Z`,
		);
		expect(now.batches.some((one) => one.id === 'up')).toBe(false);
	});

	it('knows what waits for the officer', () => {
		expect(toCheck(known().batches, file.day).map((one) => one.id)).toEqual(['strong']);
		const points = { roots: false, leaves: true, pests: true, size: true, outside: true };
		const later = applyNursery(
			known(),
			{ kind: 'nursery.check', data: { batch: 'strong', id: 'c', points, result: 'later', note: 'Thin' } },
			'2027-02-10T08:00:00Z',
		);
		expect(toCheck(later.batches, file.day)).toEqual([]);
		expect(toCheck(later.batches, '2027-02-13')).toHaveLength(1);
		expect(batchCode('https://tshala.example/plants/b-4k7m-2qxr')).toBe('B-4K7M-2QXR');
	});

	it('keeps the work of a nursery until it is sent, also a photo of a check', async () => {
		const store = new Store(memory(), id, () => new Date('2027-02-10T08:00:00Z'));
		await store.open();
		await store.receive({
			me: { name: 'Mpho', roles: [] },
			wards: [],
			farmers: [],
			packs: null,
			news: { nursery: { mark: 'a', value: known() } },
			more: false,
			since: 's',
		} as unknown as Page);
		await store.grow({ kind: 'nursery.feed', data: { batch: 'up', day: file.day } });
		const points = { roots: true, leaves: true, pests: true, size: true, outside: true };
		await store.grow(
			{ kind: 'nursery.check', data: { batch: 'strong', id: 'check-1', points, result: 'yes', note: null } },
			'photo',
		);
		expect((await store.nursery())?.batches.find((one) => one.id === 'strong')?.state).toBe('ready');
		const rows = await store.nextWork(10);
		expect(rows.map((one) => one.kind)).toEqual(['nursery.feed', 'nursery.check']);
		await store.finish(rows.map((one) => ({ id: one.id, status: 'done' }) as Result));
		expect((await store.nursery())?.batches.find((one) => one.id === 'up')?.fed).toBe(file.day);
		const photo = await store.nextPhoto();
		expect(photo?.about).toBe('plants:check-1');
		await store.finishPhoto({ id: photo?.id ?? '', status: 'done' } as Result);
		expect(await store.counts()).toMatchObject({ farmers: 0, waiting: 0, problems: 0 });
	});
});

describe('the day of a driver', () => {
	const parcel = (id: string, farmer: string, more = {}) => ({
		id,
		farmer,
		name: farmer,
		number: `T-${farmer}`,
		phone: null,
		face: 0,
		load: 'B-1',
		what: 'Spinach',
		picture: 'spinach' as const,
		unit: 'plants',
		cells: 200,
		amount: 100,
		got: null,
		stopped: false,
		...more,
	});
	const trip = (): Trip => ({
		id: 'trip',
		day: '2027-02-10',
		car: null,
		state: 'planned',
		from: 'River nursery',
		loaded: {},
		stops: [
			{
				id: 's1',
				place: 'Clinic',
				time: null,
				ward: 'Ward 12',
				done: false,
				people: [
					parcel('a', 'Thandi'),
					parcel('b', 'Jabu'),
					parcel('c', 'Thandi', { load: 'goods:x', amount: 2 }),
					parcel('d', 'Gogo', { stopped: true }),
				],
			},
			{
				id: 's2',
				place: 'School',
				time: null,
				ward: 'Ward 31',
				done: false,
				people: [parcel('e', 'Zanele')],
			},
		],
	});

	it('adds up the car, without what was stopped, and sees one person once', () => {
		expect(loadsOf(trip()).map((one) => [one.load, one.amount, one.has])).toEqual([
			['B-1', 300, null],
			['goods:x', 2, null],
		]);
		const people = peopleOf(trip().stops[0] as Trip['stops'][number]);
		expect(people.map((one) => [one.name, one.parcels.length, one.done])).toEqual([
			['Jabu', 1, false],
			['Thandi', 2, false],
			['Gogo', 1, true],
		]);
	});

	it('knows what was done, and lets a finished trip go', () => {
		let trips = applyTrip([trip()], { kind: 'trip.load', data: { trip: 'trip', thing: 'B-1', amount: 290 } });
		trips = applyTrip(trips, {
			kind: 'trip.give',
			data: { trip: 'trip', allotment: 'a', got: 95, broken: 5, proof: 'card', name: null, sign: null },
		});
		expect(trips[0]?.loaded).toEqual({ 'B-1': 290 });
		expect(trips[0]?.stops[0]?.people[0]?.got).toBe(95);
		trips = applyTrip(trips, { kind: 'trip.stop', data: { trip: 'trip', stop: 's1' } });
		expect(trips).toHaveLength(1);
		expect(applyTrip(trips, { kind: 'trip.stop', data: { trip: 'trip', stop: 's2' } })).toEqual([]);
	});

	it('keeps a signature as a short text that the server takes', () => {
		const line = signLine([
			[
				[10.4, 10],
				[11, 10],
				[60, 50.6],
				[90, -3],
			],
			[[5, 5]],
			[
				[100, 20],
				[120, 40],
			],
		]);
		expect(line).toBe('M10 10L60 51L90 0M100 20L120 40');
		const long = signLine([
			Array.from({ length: 5000 }, (_, n) => [n % 300, (n * 7) % 120] as [number, number]),
		]);
		expect(long.length).toBeLessThanOrEqual(6000);
		expect(long).toMatch(/^[ML0-9 ]+$/);
	});

	it('changes a wish in place, and writes down what was planted and what died', () => {
		let now = applyPlants(null, {
			kind: 'wish.add',
			data: { farmer: 'f', id: 'w1', thing: 'crop:1', week: '2027-03-01', asked: 50 },
		});
		now = applyPlants(now, {
			kind: 'wish.add',
			data: { farmer: 'f', id: 'w2', thing: 'crop:1', week: '2027-03-01', asked: 80 },
		});
		expect(now.wishes.map((one) => one.asked)).toEqual([80]);
		now = applyPlants(
			{ ...now, plants: [{ id: 'p', amount: 80, died: null, planted: null } as never] },
			{ kind: 'plants.died', data: { farmer: 'f', allotment: 'p', plants: 8, why: 'dry' } },
		);
		expect(now.plants[0]?.died).toBe(8);
	});

	it('gives in the right order from the queue', async () => {
		const store = new Store(memory(), id, () => new Date('2027-02-10T08:00:00Z'));
		await store.open();
		await store.receive({
			me: { name: 'Sello', roles: [] },
			wards: [],
			farmers: [],
			packs: null,
			news: { trips: { mark: 'a', value: [trip()] } },
			more: false,
			since: 's',
		} as unknown as Page);
		await store.drive([{ kind: 'trip.load', data: { trip: 'trip', thing: 'B-1', amount: 300 } }]);
		await store.drive([
			{
				kind: 'trip.give',
				data: { trip: 'trip', allotment: 'a', got: 100, broken: 0, proof: 'card', name: null, sign: null },
			},
			{ kind: 'trip.stop', data: { trip: 'trip', stop: 's1' } },
		]);
		expect((await store.trips())?.[0]?.stops[0]?.done).toBe(true);
		const rows = await store.nextWork(10);
		expect(rows.map((one) => one.kind)).toEqual(['trip.load', 'trip.give', 'trip.stop']);
		await store.finish(rows.map((one) => ({ id: one.id, status: 'done' }) as Result));
		expect((await store.trips())?.[0]?.stops[0]?.people[0]?.got).toBe(100);
		expect(await store.counts()).toMatchObject({ waiting: 0, problems: 0 });
	});
});

describe('food for buyers', () => {
	const load = (number: string, ward: string): BringLoad => ({
		number,
		ward,
		place: 'Behind the school',
		name: 'Spinach',
		picture: 'spinach',
		unit: 'kg',
		grade: 'A',
		amount: 20,
		has: null,
	});
	const stop = (id: string): BringStop => ({
		id,
		number: `B-${id}`,
		buyer: `Shop ${id}`,
		phone: null,
		address: 'Main Road',
		area: 'Ward 12',
		note: null,
		done: false,
		lines: [],
	});
	const drive = (): Bring => ({
		id: 'd',
		day: '2027-02-11',
		car: null,
		state: 'planned',
		loads: [load('L1', 'Ward 1'), load('L2', 'Ward 1'), load('L3', 'Ward 2')],
		stops: [stop('a'), stop('b')],
	});
	const hand = (order: string): BringWork => ({
		kind: 'bring.hand',
		data: { drive: 'd', order, lines: [], proof: 'name', name: 'Ayanda', sign: null },
	});

	it('knows what is in the car, and lets a finished car go', () => {
		expect(placesOf(drive()).map((one) => one.loads.length)).toEqual([2, 1]);
		let all = applyBring([drive()], { kind: 'bring.load', data: { drive: 'd', offer: 'L2', amount: 18 } });
		expect(all[0]?.loads.map((one) => one.has)).toEqual([null, 18, null]);
		all = applyBring(all, hand('a'));
		expect(all[0]?.stops.map((one) => one.done)).toEqual([true, false]);
		expect(applyBring(all, { kind: 'bring.closed', data: { drive: 'd', order: 'b' } })).toEqual([]);
		expect(applyBring(all, hand('b'))).toEqual([]);
	});

	it('reads the label of a load', () => {
		expect(lotCode('https://x.example/check/L270102-G3S4Z-YQDAV')).toBe('L270102-G3S4Z-YQDAV');
		expect(lotCode('B-4K7M-2QXR')).toBeNull();
	});

	it('keeps the work until the office has it', async () => {
		const store = new Store(memory(), id, () => new Date('2027-02-11T08:00:00Z'));
		await store.open();
		await store.receive({
			me: { name: 'Bongani', roles: [] },
			wards: [],
			farmers: [],
			packs: null,
			news: { bring: { mark: 'a', value: [drive()] } },
			more: false,
			since: 's',
		} as unknown as Page);
		await store.bring({ kind: 'bring.load', data: { drive: 'd', offer: 'L1', amount: 20 } });
		await store.bring(hand('a'));
		const rows = await store.nextWork(10);
		expect(rows.map((one) => one.kind)).toEqual(['bring.load', 'bring.hand']);
		await store.finish(rows.map((one) => ({ id: one.id, status: 'done' }) as Result));
		expect((await store.brings())?.[0]?.stops[0]?.done).toBe(true);
		expect(await store.counts()).toMatchObject({ waiting: 0, problems: 0 });
	});
});

describe('the money of a farmer', () => {
	it('knows the same banks as the website and the server', () => {
		const names = (path: string, line: RegExp) =>
			Object.fromEntries([...readFileSync(path, 'utf8').matchAll(line)].map(([, key, name]) => [key, name]));
		const page =
			readFileSync('../web/resources/js/lib/money.ts', 'utf8').match(/banks: [^{]*\{([^}]*)\}/)?.[1] ?? '';
		expect(
			Object.fromEntries([...page.matchAll(/(\w+): '([^']+)'/g)].map(([, key, name]) => [key, name])),
		).toEqual(bankNames);
		expect(names('../web/modules/payments/src/Ways.php', /'(\w+)' => \['([^']+)', '\d{6}'\]/g)).toEqual(
			bankNames,
		);
	});
	it('sees a wrong number in the field', () => {
		expect(wrongWay('bank', '', '0000001234')).toBe('Choose the bank.');
		expect(wrongWay('bank', 'fnb', '12 34')).toContain('7 to 13');
		expect(wrongWay('bank', 'fnb', '0000 001 234')).toBeNull();
		expect(wrongWay('cash', '', '082 000 0001')).toBeNull();
		expect(wrongWay('shap', '', '82 00')).toContain('not a phone number');
	});
	it('shows only the end of the number, and waits for a second person', () => {
		const money = applyPay(
			null,
			{
				kind: 'pay.way',
				data: { farmer: 'f', id: 'w', kind: 'bank', bank: 'fnb', number: '0000 001 234', holder: 'Thandi' },
			},
			'Sipho',
		);
		expect(money.next).toMatchObject({ bank: 'FNB', last: '1234', state: 'asks' });
		expect(JSON.stringify(money)).not.toContain('0000');
		expect(money.way).toBeNull();
	});
	it('keeps the yes of a farmer, and lets a no go', () => {
		const back = {
			id: 'b',
			what: 'Seed',
			cents: 3000,
			left: 3000,
			part: 10,
			state: 'asks' as const,
			agreed: null,
		};
		const known = { owed: 0, year: 0, payments: [], way: null, next: null, backs: [back] };
		const say = (yes: boolean) =>
			applyPay(known, { kind: 'pay.say', data: { farmer: 'f', back: 'b', yes, sign: null } }, 'Sipho').backs;
		expect(say(true)[0]?.state).toBe('agreed');
		expect(say(false)).toEqual([]);
	});
});

describe('a yes', () => {
	const card = { kind: 'cost', id: 'a', title: 'Diesel' } as YesCard;
	it('does not show again what was answered without network', async () => {
		const store = new Store(memory(), id, () => new Date('2027-02-10T08:00:00Z'));
		await store.open();
		expect(await store.yeses()).toBeNull();
		await store.receive({
			me: { name: 'Naledi', roles: [] },
			wards: [],
			farmers: [],
			packs: null,
			news: { yes: { mark: 'a', value: [card, { ...card, id: 'b' }, { ...card, kind: 'weight' }] } },
			more: false,
			since: 's',
		} as unknown as Page);
		await store.sayYes({
			kind: 'yes.say',
			data: { kind: 'cost', id: 'a', yes: true, why: null, title: 'Diesel' },
		});
		expect((await store.yeses())?.map((one) => one.kind + one.id)).toEqual(['costb', 'weighta']);
		const [row] = await store.nextWork(10);
		expect(row?.data).toMatchObject({ yes: true });
		// Somebody else was faster: then it stands in the list of problems, with the reason.
		await store.finish([{ id: row?.id ?? '', status: 'refused', message: 'Somebody decided already.' }]);
		expect((await store.work('refused'))[0]?.message).toBe('Somebody decided already.');
	});
});

describe('questions', () => {
	const known = { open: [{ id: 'a' }, { id: 'b' }], mine: [] } as unknown as Questions;
	it('takes what was answered or passed on away at once, and shows my own question', () => {
		expect(
			applyAsk(known, { kind: 'ask.reply', data: { id: 'a', text: 'Grass.' } }, 'now').open.map(
				(one) => one.id,
			),
		).toEqual(['b']);
		expect(applyAsk(known, { kind: 'ask.pass', data: { id: 'b' } }, 'now').open).toHaveLength(1);
		const sent = { kind: 'ask.send' as const, data: { id: 'c', words: 'What do goats eat?', voice: true } };
		const after = applyAsk(known, sent, 'now');
		expect(after.mine[0]).toMatchObject({ id: 'c', state: 'thinking' });
		// The office knows it already.
		expect(applyAsk(after, sent, 'now').mine).toHaveLength(1);
		const judged = applyAsk(after, { kind: 'ask.helped', data: { id: 'c', yes: false } }, 'now');
		expect(judged.mine[0]?.helped).toBe(false);
	});
	it('leaves out the advice of another month', () => {
		const advice = (id: string, months: number[]) => ({
			id,
			picture: 'sun',
			text: { en: id },
			farms: [],
			months,
			lesson: null,
			wards: null,
		});
		expect(
			passagesOf([], [advice('a', [7]), advice('b', []), advice('c', [1])], [], 1).map((one) => one.source),
		).toEqual(['b', 'c']);
	});
	it('keeps an answer until it arrived', async () => {
		await store.receive(
			page([], { news: { questions: { mark: 'a', value: known } } } as unknown as Partial<Page>),
		);
		await store.ask({ kind: 'ask.reply', data: { id: 'a', text: 'Grass.' } });
		expect((await store.questions())?.open.map((one) => one.id)).toEqual(['b']);
		const [work] = await store.nextWork(25);
		expect(work?.kind).toBe('ask.reply');
		await store.finish([{ id: work?.id ?? '', status: 'done' }]);
		expect(await store.nextWork(25)).toEqual([]);
	});
});

describe('costs', () => {
	const news: CostNews = { alone: 50000, areas: [{ id: 'w', name: 'Ward 12' }], mine: [] };
	const cost = {
		kind: 'cost.add' as const,
		data: {
			id: 'c1',
			kind: 'fuel',
			what: 'Diesel',
			cents: 30000,
			day: '2027-02-10',
			area: 'w',
			paid: 'own' as const,
		},
	};

	it('knows the same kinds as the server', () => {
		const keys = (path: string, from: RegExp, line: RegExp) =>
			[...(readFileSync(path, 'utf8').match(from)?.[1] ?? '').matchAll(line)].map(
				([, key, name]) => `${key} ${name}`,
			);
		const site = keys(
			'../web/resources/js/lib/accounts.ts',
			/costKinds: [^=]*= \{([\s\S]*?)\n\};/,
			/(\w+): \{ name: '([^']+)'/g,
		);
		expect(site).toHaveLength(14);
		expect(
			keys('../web/modules/budgets/src/Pots.php', /KINDS = \[([\s\S]*?)\];/, /'(\w+)' => \['([^']+)'/g),
		).toEqual(site);
	});
	it('reads rand like people write it', () => {
		expect(toCents('R 1 200')).toBe(120000);
		expect(toCents('12,5')).toBe(1250);
		expect(toCents('0')).toBeNull();
		expect(toCents('a lot')).toBeNull();
	});
	it('keeps a cost and its photo until both arrived', async () => {
		const store = new Store(memory(), id, () => new Date('2027-02-10T08:00:00Z'));
		await store.open();
		await store.receive({
			me: { name: 'Sello', roles: [] },
			wards: [],
			farmers: [],
			packs: null,
			news: { costs: { mark: 'a', value: news } },
			more: false,
			since: 's',
		} as unknown as Page);
		await store.spend(cost, 'photo');
		expect((await store.costs())?.mine[0]).toMatchObject({ what: 'Diesel', state: 'asks' });
		// The photo waits until the server knows the cost.
		expect(await store.nextPhoto()).toBeNull();
		const [row] = await store.nextWork(10);
		await store.finish([{ id: row?.id ?? '', status: 'done' }]);
		const photo = await store.nextPhoto();
		expect(photo?.about).toBe('cost:c1');
		await store.finishPhoto({ id: photo?.id ?? '', status: 'done' });
		expect(await store.nextPhoto()).toBeNull();
	});
	it('shows a cost once, also when the server tells about it again', () => {
		const once = applyCost(news, cost);
		expect(applyCost(once, cost).mine).toHaveLength(1);
	});
});

describe('what a farmer may ask about the own data', () => {
	it('wants words for a mistake and for a stop, and none for the rest', () => {
		expect(rightProblem('see', '')).toBeNull();
		expect(rightProblem('erase', ' ')).toBeNull();
		expect(rightProblem('correct', ' ')).toBe('Write what is wrong.');
		expect(rightProblem('stop', '')).toBe('Write what we must stop.');
		expect(rightProblem('stop', 'The SMS')).toBeNull();
	});
});
