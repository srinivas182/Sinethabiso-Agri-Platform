import { applyAnimals, isAnimals } from './animals';
import { type AskWork, applyAsk, type Questions } from './ask';
import { applyBring, type Bring, type BringWork, isBring } from './bring';
import { applyCost, type CostNews, type CostWork } from './costs';
import { applyPhoto, isPhoto } from './eyes';
import { applyFarm, isFarm } from './farm';
import { applyPlants, applyTrip, isPlants, isTrip, type PlantWork, type Trip, type TripWork } from './giving';
import { applyPay, isPay, type PayWork } from './money';
import { applyNursery, isNursery, type Nursery, type NurseryWork } from './nursery';
import type { RightWork } from './rights';
import { applyVisit, inOrder, isVisit } from './round';
import type {
	AnimalWork,
	Answer,
	Day,
	Db,
	Facts,
	Farmer,
	FarmWork,
	Job,
	NewDay,
	NewFarmer,
	News,
	Page,
	PhotoWork,
	Product,
	Purpose,
	Result,
	RoundWork,
	Slip,
	ToGrade,
	WeighWork,
	Work,
	WorkRow,
	WorkState,
} from './types';
import { applySlips, isWeighing } from './weighing';
import { stillWaits, type YesCard, type YesWork } from './yes';

/*
| What the phone knows.
|
| For each farmer there are two versions. "base" is what the server told us last. "local" is base with all
| the work on top that was not sent yet, and it is what the screens show. So news from the server never
| wipes out what somebody wrote down in the field, and nothing disappears before the server said "done".
*/

const schema = [
	`CREATE TABLE IF NOT EXISTS meta (key TEXT PRIMARY KEY, value TEXT NOT NULL)`,
	`CREATE TABLE IF NOT EXISTS wards (id TEXT PRIMARY KEY, name TEXT NOT NULL, place INTEGER NOT NULL)`,
	`CREATE TABLE IF NOT EXISTS farmers (id TEXT PRIMARY KEY, area TEXT NOT NULL, plain TEXT NOT NULL, asked INTEGER NOT NULL, base TEXT, local TEXT NOT NULL)`,
	`CREATE INDEX IF NOT EXISTS farmers_plain ON farmers (plain)`,
	`CREATE TABLE IF NOT EXISTS work (n INTEGER PRIMARY KEY AUTOINCREMENT, id TEXT NOT NULL UNIQUE, kind TEXT NOT NULL, farmer TEXT NOT NULL,
		at TEXT NOT NULL, data TEXT NOT NULL, tries INTEGER NOT NULL DEFAULT 0, state TEXT NOT NULL DEFAULT 'waiting', message TEXT, here TEXT)`,
	`CREATE INDEX IF NOT EXISTS work_farmer ON work (farmer)`,
	`CREATE TABLE IF NOT EXISTS news (name TEXT PRIMARY KEY, mark TEXT NOT NULL, value TEXT)`,
	`CREATE TABLE IF NOT EXISTS photos (id TEXT PRIMARY KEY, farmer TEXT NOT NULL, image TEXT NOT NULL, state TEXT NOT NULL DEFAULT 'waiting', message TEXT, about TEXT)`,
];

interface RawWork {
	id: string;
	kind: string;
	farmer: string;
	at: string;
	data: string;
	tries: number;
	state: WorkState;
	message: string | null;
	here: string | null;
}

/** "Thandiwe  Nkosì" and "thandiwe nkosi" are the same when you search. */
export const plain = (text: string) =>
	text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/\s+/g, ' ').trim();

const pairs = (text: string) => {
	const padded = ` ${plain(text)} `;
	return new Set(Array.from({ length: padded.length - 1 }, (_, n) => padded.slice(n, n + 2)));
};
/** 1 is the same name, 0 has nothing in common. */
export const alike = (one: string, other: string) => {
	const [a, b] = [pairs(one), pairs(other)];
	const both = [...a].filter((pair) => b.has(pair)).length;
	return (2 * both) / (a.size + b.size);
};

const fresh = (data: NewFarmer): Farmer => ({
	id: data.id,
	number: null,
	area: data.area,
	name: data.name,
	phone: data.phone,
	farms: data.farms,
	adults: data.adults,
	children: data.children,
	born: data.born,
	sex: data.sex,
	face: data.face,
	language: data.language,
	answers: Object.fromEntries(Object.entries(data.answers).map(([key, one]) => [key, one.answer])),
	photo: false,
	place: data.answers.place?.answer === true && data.latitude !== null,
	idEnd: data.id_number ? data.id_number.slice(-3) : null,
});

/** Work that belongs to no farmer on this phone: a training day, a slip that waits for a grade, or plants in a nursery. */
const isDay = (kind: string) =>
	kind === 'training.add' ||
	kind === 'training.done' ||
	kind === 'weigh.grade' ||
	kind === 'job.done' ||
	kind === 'cost.add' ||
	kind === 'yes.say' ||
	kind.startsWith('ask.') ||
	isNursery(kind) ||
	isTrip(kind) ||
	isBring(kind);

/** What a farmer knows after this. Knowing stays, also when somebody takes back that she came. */
function learn(farmer: Farmer, lesson: string, now: 'came' | 'passed' | null): Farmer {
	const { [lesson]: before, ...others } = farmer.learned ?? {};
	const next = before === 'passed' ? 'passed' : now;
	return { ...farmer, learned: next ? { ...others, [lesson]: next } : others };
}
/** Puts one piece of work on top of the training days. */
function applyDay(days: Day[], work: Work, trainer: string): Day[] {
	if (work.kind === 'training.add')
		return days.some((one) => one.id === work.data.id)
			? days
			: [...days, { ...work.data, trainer, done: false, guests: [] }];
	if (work.kind === 'training.done')
		return days.map((one) => (one.id === work.data.training ? { ...one, done: work.data.done } : one));
	if (work.kind !== 'training.came') return days;
	const { training, farmer, came } = work.data;
	return days.map((one) =>
		one.id === training
			? { ...one, guests: [...one.guests.filter((guest) => guest !== farmer), ...(came ? [farmer] : [])] }
			: one,
	);
}

/** Puts one piece of work on top of what we know. */
function apply(
	farmer: Farmer | null,
	work: Work & { at?: string },
	by: string,
	products: Product[],
): Farmer | null {
	if (work.kind === 'farmer.add') return fresh(work.data);
	if (!farmer) return null;
	if (work.kind === 'farmer.change') return { ...farmer, ...work.data.now };
	if (isFarm(work.kind)) {
		const farm = applyFarm(farmer.farm, work as FarmWork, by, farmer.answers.place === true);
		return { ...farmer, farm };
	}
	if (isPlants(work.kind)) return { ...farmer, plants: applyPlants(farmer.plants, work as PlantWork) };
	if (isPay(work.kind)) return { ...farmer, money: applyPay(farmer.money, work as PayWork, by) };
	if (isPhoto(work.kind)) return applyPhoto(farmer, work as PhotoWork, by);
	if (isWeighing(work.kind)) {
		const slips = applySlips(farmer, work as WeighWork, products, by, work.at ?? '');
		return { ...farmer, slips };
	}
	if (isVisit(work.kind) && work.kind === 'visit.add')
		return { ...farmer, visit: applyVisit(farmer.visit, work, by, work.at ?? '') };
	if (isAnimals(work.kind)) {
		const today = new Date().toISOString().slice(0, 10);
		return { ...farmer, animals: applyAnimals(farmer.animals, work as AnimalWork, by, today) };
	}
	if (work.kind === 'training.came') return learn(farmer, work.data.lesson, work.data.came ? 'came' : null);
	if (work.kind === 'lesson.done')
		return work.data.passed ? learn(farmer, work.data.lesson, 'passed') : farmer;
	if (work.kind !== 'farmer.answer') return farmer;
	const { purpose, answer } = work.data;
	return {
		...farmer,
		answers: { ...farmer.answers, [purpose]: answer },
		photo: purpose === 'photo' && !answer ? false : farmer.photo,
		place: purpose === 'place' && !answer ? false : farmer.place,
	};
}

export class Store {
	private listeners = new Set<() => void>();
	private queue: Promise<unknown> = Promise.resolve();

	constructor(
		private readonly db: Db,
		private readonly newId: () => string,
		private readonly now: () => Date = () => new Date(),
	) {}

	async open() {
		for (const sql of schema) await this.db.run(sql);
		// Phones that had the app before photos could be of something else.
		const columns = await this.db.all<{ name: string }>('PRAGMA table_info(photos)');
		if (!columns.some((one) => one.name === 'about'))
			await this.db.run('ALTER TABLE photos ADD COLUMN about TEXT');
	}

	/** The screens hear that something changed. */
	onChange(listener: () => void) {
		this.listeners.add(listener);
		return () => {
			this.listeners.delete(listener);
		};
	}

	/** One after the other: a press on a button and news from the server never mix. */
	private write<T>(work: () => Promise<T>): Promise<T> {
		const turn = this.queue.then(async () => {
			let result: T | undefined;
			await this.db.tx(async () => {
				result = await work();
			});
			for (const listener of this.listeners) listener();
			return result as T;
		});
		this.queue = turn.catch(() => undefined);
		return turn;
	}

	async meta(key: string): Promise<string | null> {
		const [row] = await this.db.all<{ value: string }>('SELECT value FROM meta WHERE key = ?', [key]);
		return row?.value ?? null;
	}
	setMeta(key: string, value: string) {
		return this.write(() => this.putMeta(key, value));
	}
	private putMeta(key: string, value: string) {
		return this.db.run(
			'INSERT INTO meta (key, value) VALUES (?, ?) ON CONFLICT (key) DO UPDATE SET value = excluded.value',
			[key, value],
		);
	}

	// What the screens read

	wards() {
		return this.db.all<{ id: string; name: string }>('SELECT id, name FROM wards ORDER BY place');
	}
	async farmers({ search = '', ask = false, limit = 60 } = {}): Promise<Farmer[]> {
		const words = plain(search).replace(/[%_]/g, '');
		const digits = search.replace(/\D/g, '').replace(/^(0|27)/, '');
		const number = search
			.toUpperCase()
			.replace(/[^0-9A-Z]/g, '')
			.replace(/^(T)(\w{4})(\w{4})$/, '$1-$2-$3');
		const rows = await this.db.all<{ local: string }>(
			`SELECT local FROM farmers WHERE (? = '' OR plain LIKE ? OR (? <> '' AND local LIKE ?) OR local LIKE ?) ${ask ? 'AND asked < 4' : ''} ORDER BY plain, id LIMIT ?`,
			[words, `%${words}%`, digits.length > 5 ? digits : '', `%${digits}%`, `%"number":"${number}"%`, limit],
		);
		return rows.map((row) => JSON.parse(row.local) as Farmer);
	}
	async farmer(id: string): Promise<Farmer | null> {
		const [row] = await this.db.all<{ local: string }>('SELECT local FROM farmers WHERE id = ?', [id]);
		return row ? (JSON.parse(row.local) as Farmer) : null;
	}
	async counts() {
		const [row] = await this.db.all<{ farmers: number; ask: number; waiting: number; problems: number }>(
			`SELECT (SELECT count(*) FROM farmers) AS farmers, (SELECT count(*) FROM farmers WHERE asked < 4) AS ask,
				(SELECT count(*) FROM work WHERE state = 'waiting') + (SELECT count(*) FROM photos WHERE state = 'waiting') AS waiting,
				(SELECT count(*) FROM work WHERE state <> 'waiting') + (SELECT count(*) FROM photos WHERE state <> 'waiting') AS problems`,
		);
		return row ?? { farmers: 0, ask: 0, waiting: 0, problems: 0 };
	}
	async work(state?: WorkState, farmer?: string): Promise<WorkRow[]> {
		const rows = await this.db.all<RawWork>(
			`SELECT id, kind, farmer, at, data, tries, state, message, here FROM work WHERE (? IS NULL OR state = ?) AND (? IS NULL OR farmer = ?) ORDER BY n`,
			[state ?? null, state ?? null, farmer ?? null, farmer ?? null],
		);
		return rows.map(
			(row) =>
				({ ...row, data: JSON.parse(row.data), here: row.here ? JSON.parse(row.here) : null }) as WorkRow,
		);
	}
	// Training

	async news<K extends keyof News>(name: K): Promise<News[K] | null> {
		const [row] = await this.db.all<{ value: string | null }>('SELECT value FROM news WHERE name = ?', [
			name,
		]);
		return row?.value ? (JSON.parse(row.value) as News[K]) : null;
	}
	async marks(): Promise<Record<string, string>> {
		const rows = await this.db.all<{ name: string; mark: string }>('SELECT name, mark FROM news');
		return Object.fromEntries(rows.map((row) => [row.name, row.mark]));
	}
	/** The training days, with everything on top that was not sent yet. The first one is today or the next. */
	async days(): Promise<Day[]> {
		const me = await this.meta('me');
		const trainer = me ? (JSON.parse(me) as Page['me']).name : '';
		const days = (await this.work()).reduce(
			(all, work) => applyDay(all, work, trainer),
			(await this.news('days')) ?? [],
		);
		return days.sort((a, b) => `${a.day}${a.time ?? ''}`.localeCompare(`${b.day}${b.time ?? ''}`));
	}
	async day(id: string): Promise<Day | null> {
		return (await this.days()).find((one) => one.id === id) ?? null;
	}
	/** Everybody of a ward, for the list of a training day. */
	async ward(area: string, search = ''): Promise<Farmer[]> {
		const rows = await this.db.all<{ local: string }>(
			'SELECT local FROM farmers WHERE area = ? AND plain LIKE ? ORDER BY plain, id',
			[area, `%${plain(search).replace(/[%_]/g, '')}%`],
		);
		return rows.map((row) => JSON.parse(row.local) as Farmer);
	}
	/** Farmers on this phone who farm this and never heard the lesson. */
	async stillNeed(lesson: { id: string; farms: string[] }): Promise<Farmer[]> {
		const rows = await this.db.all<{ local: string }>('SELECT local FROM farmers ORDER BY plain, id');
		return rows
			.map((row) => JSON.parse(row.local) as Farmer)
			.filter(
				(one) =>
					!one.learned?.[lesson.id] &&
					(lesson.farms.length === 0 || lesson.farms.some((kind) => one.farms.includes(kind))),
			);
	}
	planDay(data: NewDay) {
		return this.write(() => this.note({ kind: 'training.add', data }, data.id));
	}
	/** One touch: she is here, or she is not. Read here and not on the screen, which may be a moment late. */
	touch(day: Day, farmer: string) {
		return this.came(day, farmer, null);
	}
	came(day: Day, farmer: string, wanted: boolean | null) {
		return this.write(async () => {
			const came = wanted ?? !(await this.day(day.id))?.guests.includes(farmer);
			// Touched by mistake and touched again: only the last one goes out.
			for (const row of await this.work('waiting', farmer))
				if (row.kind === 'training.came' && row.data.training === day.id && row.tries === 0)
					await this.db.run('DELETE FROM work WHERE id = ?', [row.id]);
			const before = (await this.news('days'))?.find((one) => one.id === day.id)?.guests.includes(farmer);
			const sent = (await this.work(undefined, farmer)).some(
				(row) => row.kind === 'training.came' && row.data.training === day.id,
			);
			if (sent || (before ?? false) !== came)
				await this.note(
					{ kind: 'training.came', data: { training: day.id, farmer, lesson: day.lesson, came } },
					farmer,
				);
			await this.refresh(farmer);
		});
	}
	finishDay(day: Day, done: boolean) {
		return this.write(() =>
			this.note({ kind: 'training.done', data: { training: day.id, lesson: day.lesson, done } }, day.id),
		);
	}
	learned(farmer: string, lesson: string, answers: number[], passed: boolean) {
		return this.write(async () => {
			await this.note({ kind: 'lesson.done', data: { farmer, lesson, answers, passed } }, farmer);
			await this.refresh(farmer);
		});
	}

	// The farm

	/** Writes down what grows or lives there, with a photo when there is one. */
	farm(work: FarmWork | AnimalWork | PhotoWork, photo: string | null = null, askAi = false) {
		return this.write(async () => {
			await this.note(work, work.data.farmer);
			if (photo && askAi && work.kind === 'crop.problem') {
				const { farmer, id } = work.data;
				await this.note({ kind: 'photo.ask', data: { farmer, problem: id, no_person: true } }, farmer);
			}
			if (photo && work.kind === 'crop.problem')
				await this.putPhoto(work.data.farmer, photo, `problem:${work.data.id}`);
			if (photo && work.kind === 'animals.problem')
				await this.putPhoto(work.data.farmer, photo, `animal:${work.data.id}`);
			await this.refresh(work.data.farmer);
		});
	}

	/** Somebody asked the photo AI, and the answer is not on this phone yet. */
	async waitsForEyes(): Promise<boolean> {
		const rows = await this.db.all(`SELECT id FROM farmers WHERE local LIKE '%"status":"waiting"%' LIMIT 1`);
		return rows.length > 0;
	}

	// Visits and jobs

	visit(work: Extract<RoundWork, { kind: 'visit.add' }>) {
		return this.write(async () => {
			await this.note(work, work.data.farmer);
			await this.refresh(work.data.farmer);
		});
	}
	jobDone(work: Extract<RoundWork, { kind: 'job.done' }>) {
		return this.write(() => this.note(work, work.data.task));
	}
	/** Without what was done on this phone. A visit also does the job to go there. */
	async myJobs(): Promise<Job[]> {
		const work = await this.work();
		const done = new Set(work.filter((one) => one.kind === 'job.done').map((one) => one.farmer));
		const visited = new Set(work.filter((one) => one.kind === 'visit.add').map((one) => one.farmer));
		return ((await this.news('round'))?.jobs ?? []).filter(
			(one) => !done.has(one.id) && !(one.kind === 'visit' && one.farmer && visited.has(one.farmer.id)),
		);
	}
	async toVisit(today: string, limit: number) {
		const every = (await this.news('round'))?.every ?? 30;
		const rows = await this.db.all<{ local: string }>('SELECT local FROM farmers');
		const all = inOrder(
			rows.map((row) => JSON.parse(row.local) as Farmer),
			today,
			every,
		);
		return { amount: all.length, farms: all.slice(0, limit) };
	}

	// The nursery

	/** What the server told us, with everything on top that was not sent yet. */
	async nursery(): Promise<Nursery | null> {
		const known = await this.news('nursery');
		if (!known) return null;
		return (await this.work())
			.filter((one) => isNursery(one.kind))
			.reduce((all, one) => applyNursery(all, one as unknown as NurseryWork, one.at), known);
	}
	grow(work: NurseryWork, photo: string | null = null) {
		return this.write(async () => {
			const of = work.kind === 'nursery.water' ? work.data.at : work.data.batch;
			await this.note(work, of);
			if (photo && work.kind === 'nursery.check') await this.putPhoto(of, photo, `plants:${work.data.id}`);
		});
	}

	// Costs

	async costs(): Promise<CostNews | null> {
		const known = await this.news('costs');
		if (!known) return null;
		return (await this.work())
			.filter((one) => one.kind === 'cost.add')
			.reduce((all, one) => applyCost(all, one as unknown as CostWork), known);
	}
	spend(work: CostWork, photo: string | null) {
		return this.write(async () => {
			await this.note(work, work.data.id);
			if (photo) await this.putPhoto(work.data.id, photo, `cost:${work.data.id}`);
		});
	}

	// Questions

	async questions(): Promise<Questions | null> {
		const known = await this.news('questions');
		if (!known) return null;
		return (await this.work())
			.filter((one) => one.kind.startsWith('ask.'))
			.reduce((all, one) => applyAsk(all, one as unknown as AskWork, one.at), known);
	}
	ask(work: AskWork) {
		return this.write(() => this.note(work, work.data.id));
	}

	// What waits for a yes

	async yeses(): Promise<YesCard[] | null> {
		const known = await this.news('yes');
		if (!known) return null;
		return stillWaits(
			known,
			(await this.work()).filter((one) => one.kind === 'yes.say') as unknown as YesWork[],
		);
	}
	sayYes(work: YesWork) {
		return this.write(() => this.note(work, work.data.id));
	}

	// Driving and giving

	async trips(): Promise<Trip[] | null> {
		const known = await this.news('trips');
		if (!known) return null;
		return (await this.work())
			.filter((one) => isTrip(one.kind))
			.reduce((all, one) => applyTrip(all, one as unknown as TripWork), known);
	}
	async brings(): Promise<Bring[] | null> {
		const known = await this.news('bring');
		if (!known) return null;
		return (await this.work())
			.filter((one) => isBring(one.kind))
			.reduce((all, one) => applyBring(all, one as unknown as BringWork), known);
	}
	bring(work: BringWork) {
		return this.write(() => this.note(work, work.kind === 'bring.load' ? work.data.drive : work.data.order));
	}
	drive(works: TripWork[]) {
		return this.write(async () => {
			for (const work of works)
				await this.note(
					work,
					work.kind === 'trip.give'
						? work.data.allotment
						: work.kind === 'trip.stop'
							? work.data.stop
							: work.data.trip,
				);
		});
	}
	plants(work: PlantWork) {
		return this.write(async () => {
			await this.note(work, work.data.farmer);
			await this.refresh(work.data.farmer);
		});
	}
	/** Where the money goes, a yes with a signature, or a question. */
	pay(work: PayWork) {
		return this.write(async () => {
			await this.note(work, work.data.farmer);
			await this.refresh(work.data.farmer);
		});
	}
	/** What a farmer asks about the own data. */
	askRight(work: RightWork) {
		return this.write(async () => {
			await this.note(work, work.data.farmer);
			await this.refresh(work.data.farmer);
		});
	}
	/** Farmers on this phone who have plants that the nursery stopped. */
	async badPlants(): Promise<Farmer[]> {
		const rows = await this.db.all<{ local: string }>(
			`SELECT local FROM farmers WHERE local LIKE '%"stopped":true%' ORDER BY plain LIMIT 200`,
		);
		return rows
			.map((row) => JSON.parse(row.local) as Farmer)
			.filter((one) => one.plants?.plants.some((it) => it.stopped && it.state === 'given'));
	}

	// The scale

	/** One slip, or somebody who says that a slip is wrong. */
	weigh(work: Exclude<WeighWork, { kind: 'weigh.grade' }>) {
		return this.write(async () => {
			await this.note(work, work.data.farmer);
			await this.refresh(work.data.farmer);
		});
	}
	grade(work: Extract<WeighWork, { kind: 'weigh.grade' }>, photo: string | null = null) {
		return this.write(async () => {
			const { number } = work.data;
			await this.note(work, number);
			if (photo) await this.putPhoto(number, photo, `slip:${number}`);
		});
	}
	/** What waits for a grade, without what was graded on this phone. */
	async toGrade(): Promise<ToGrade[]> {
		const done = new Set((await this.work()).map((one) => one.farmer));
		return ((await this.news('weighing'))?.queue ?? []).filter((one) => !done.has(one.number));
	}
	/** The slips of this person on one day, the newest first. */
	async mySlips(day: string): Promise<(Slip & { farmer: { id: string; name: string } })[]> {
		const me = await this.myName();
		const rows = await this.db.all<{ local: string }>(`SELECT local FROM farmers WHERE local LIKE ?`, [
			`%"day":"${day}"%`,
		]);
		return rows
			.map((row) => JSON.parse(row.local) as Farmer)
			.flatMap((one) =>
				(one.slips ?? [])
					.filter((slip) => slip.day === day && slip.by === me)
					.map((slip) => ({ ...slip, farmer: { id: one.id, name: one.name } })),
			)
			.sort((a, b) => b.at.localeCompare(a.at));
	}
	/** Where this person weighs. It stays the same the whole morning. */
	keepPlace(id: string) {
		return this.write(() => this.putMeta('place', id));
	}
	/** By the number on a card. */
	async byNumber(number: string): Promise<Farmer | null> {
		const [row] = await this.db.all<{ local: string }>('SELECT local FROM farmers WHERE local LIKE ?', [
			`%"number":"${number.replace(/[%_]/g, '')}"%`,
		]);
		return row ? (JSON.parse(row.local) as Farmer) : null;
	}

	photos() {
		return this.db.all<{ id: string; farmer: string; state: WorkState; message: string | null }>(
			'SELECT id, farmer, state, message FROM photos',
		);
	}
	async photoOf(farmer: string): Promise<string | null> {
		const [row] = await this.db.all<{ image: string }>(
			'SELECT image FROM photos WHERE farmer = ? AND about IS NULL',
			[farmer],
		);
		return row?.image ?? null;
	}
	/** Names that sound like this one, among the farmers on this phone. */
	async doubles(name: string, phone: string | null): Promise<Farmer[]> {
		const first = plain(name).slice(0, 1);
		const rows = await this.db.all<{ local: string }>(
			'SELECT local FROM farmers WHERE plain LIKE ? OR (? IS NOT NULL AND local LIKE ?)',
			[`${first}%`, phone, `%${phone?.replace(/\D/g, '').slice(-9) ?? ''}%`],
		);
		return rows
			.map((row) => JSON.parse(row.local) as Farmer)
			.map((farmer) => ({ farmer, much: alike(farmer.name, name) }))
			.filter(({ much }) => much > 0.66)
			.sort((a, b) => b.much - a.much)
			.slice(0, 4)
			.map(({ farmer }) => farmer);
	}

	// What people write down

	add(data: NewFarmer, photo: string | null = null) {
		return this.write(async () => {
			await this.note({ kind: 'farmer.add', data }, data.id);
			if (photo && data.answers.photo?.answer) await this.putPhoto(data.id, photo);
			await this.refresh(data.id);
		});
	}

	change(id: string, now: Partial<Facts>) {
		return this.write(async () => {
			const farmer = await this.farmer(id);
			if (!farmer) return;
			const keys = (Object.keys(now) as (keyof Facts)[]).filter(
				(key) => JSON.stringify(farmer[key]) !== JSON.stringify(now[key]),
			);
			if (keys.length === 0) return;
			const only = (from: Partial<Facts>) =>
				Object.fromEntries(keys.map((key) => [key, from[key] ?? null])) as Partial<Facts>;
			const add = await this.unsentAdd(id);
			if (add) await this.rewrite(add.id, { ...add.data, ...only(now) });
			else
				await this.note(
					{ kind: 'farmer.change', data: { farmer: id, was: only(farmer), now: only(now) } },
					id,
				);
			await this.refresh(id);
		});
	}

	answer(id: string, purpose: Purpose, answer: boolean, words: string) {
		return this.write(async () => {
			const add = await this.unsentAdd(id);
			const one: Answer = { answer, words, at: this.now().toISOString() };
			if (add) {
				const noPlace = purpose === 'place' && !answer ? { latitude: null, longitude: null } : {};
				await this.rewrite(add.id, {
					...add.data,
					...noPlace,
					answers: { ...add.data.answers, [purpose]: one },
				});
			} else await this.note({ kind: 'farmer.answer', data: { farmer: id, purpose, answer, words } }, id);
			// A "no" counts at once, also for a photo that still waits on this phone.
			if (purpose === 'photo' && !answer)
				await this.db.run('DELETE FROM photos WHERE farmer = ? AND about IS NULL', [id]);
			await this.refresh(id);
		});
	}

	keepPhoto(farmer: string, image: string) {
		return this.write(() => this.putPhoto(farmer, image));
	}
	private async putPhoto(farmer: string, image: string, about: string | null = null) {
		await this.db.run('DELETE FROM photos WHERE farmer = ? AND about IS ?', [farmer, about]);
		await this.db.run('INSERT INTO photos (id, farmer, image, about) VALUES (?, ?, ?, ?)', [
			this.newId(),
			farmer,
			image,
			about,
		]);
	}

	// Problems that a person solves

	/** Sends refused work again, with what was repaired. It gets a new id: the server keeps its answer for the old one. */
	again(id: string, repair: Partial<NewFarmer> = {}) {
		return this.write(async () => {
			const [row] = (await this.work()).filter((one) => one.id === id);
			if (!row) return;
			const data = row.kind === 'farmer.add' ? { ...row.data, ...repair } : row.data;
			await this.reopen(id, data);
			if (!isDay(row.kind)) await this.refresh(row.farmer);
		});
	}

	/** Somebody else changed the same thing. Mine: send it again, now knowing what is there. Theirs: let mine go. */
	choose(id: string, mine: boolean) {
		return this.write(async () => {
			const [row] = (await this.work('conflict')).filter((one) => one.id === id);
			if (row?.kind !== 'farmer.change') return;
			const here = row.here ?? {};
			await this.base(row.farmer, (base) => base && { ...base, ...here });
			if (mine) await this.reopen(id, { ...row.data, was: { ...row.data.was, ...here } });
			else {
				// Only the fields that clash are let go. The others were fine.
				const now = Object.fromEntries(Object.entries(row.data.now).filter(([key]) => !(key in here)));
				if (Object.keys(now).length > 0) await this.reopen(id, { ...row.data, now });
				else await this.db.run('DELETE FROM work WHERE id = ?', [id]);
			}
			await this.refresh(row.farmer);
		});
	}

	throwAway(id: string) {
		return this.write(async () => {
			const [row] = (await this.work()).filter((one) => one.id === id);
			if (!row) return;
			if (row.kind === 'training.add') {
				// Without the day there is no list of who came.
				for (const one of await this.work())
					if ('training' in one.data && one.data.training === row.data.id) {
						await this.db.run('DELETE FROM work WHERE id = ?', [one.id]);
						if (!isDay(one.kind)) await this.refresh(one.farmer);
					}
				await this.db.run('DELETE FROM work WHERE id = ?', [id]);
				return;
			}
			const photoOf = (one: WorkRow) =>
				one.kind === 'crop.problem'
					? `problem:${one.data.id}`
					: one.kind === 'animals.problem'
						? `animal:${one.data.id}`
						: one.kind === 'nursery.check'
							? `plants:${one.data.id}`
							: one.kind === 'cost.add'
								? `cost:${one.data.id}`
								: null;
			const gone: WorkRow[] = [row];
			if (row.kind === 'weigh.add')
				for (const one of await this.work(undefined, row.farmer))
					if (one.kind === 'weigh.change' && one.data.number === row.data.number) gone.push(one);
			if (row.kind === 'planting.add' || row.kind === 'animals.add') {
				// What hangs on it goes with it.
				const start = row.data.id;
				for (const one of await this.work(undefined, row.farmer))
					if (
						('planting' in one.data && one.data.planting === start) ||
						('group' in one.data && one.data.group === start)
					)
						gone.push(one);
			}
			// The question to the photo AI goes with its problem.
			const problems = gone.flatMap((one) => (one.kind === 'crop.problem' ? [one.data.id] : []));
			for (const one of await this.work(undefined, row.farmer))
				if (one !== row && 'problem' in one.data && problems.includes(one.data.problem)) gone.push(one);
			for (const one of gone) {
				const about = photoOf(one);
				if (one !== row) await this.db.run('DELETE FROM work WHERE id = ?', [one.id]);
				if (about) await this.db.run('DELETE FROM photos WHERE about = ?', [about]);
			}
			if (row.kind === 'farmer.add') {
				await this.db.run('DELETE FROM work WHERE farmer = ?', [row.farmer]);
				await this.db.run('DELETE FROM photos WHERE farmer = ?', [row.farmer]);
			} else await this.db.run('DELETE FROM work WHERE id = ?', [id]);
			if (!isDay(row.kind)) await this.refresh(row.farmer);
		});
	}
	throwPhotoAway(id: string) {
		return this.write(() => this.db.run('DELETE FROM photos WHERE id = ?', [id]));
	}

	// Sending and receiving

	/** The next work to send, oldest first. Work on a farmer whose start was refused waits until that is solved. */
	nextWork(amount: number): Promise<WorkRow[]> {
		return this.write(async () => {
			const stuck = new Set(
				(await this.work()).filter((one) => one.state !== 'waiting').map((one) => one.farmer),
			);
			const rows = (await this.work('waiting'))
				.filter(
					(one) =>
						!stuck.has(one.farmer) &&
						// A list waits for its day.
						!('training' in one.data && stuck.has(one.data.training)),
				)
				.slice(0, amount);
			// Counted before sending: the answer may get lost, and then this work may not be rewritten any more.
			for (const row of rows) await this.db.run('UPDATE work SET tries = tries + 1 WHERE id = ?', [row.id]);
			return rows;
		});
	}

	finish(results: Result[]) {
		return this.write(async () => {
			for (const result of results) {
				const [row] = (await this.work()).filter((one) => one.id === result.id);
				if (!row) continue;
				if (result.status === 'done' && row.kind.startsWith('training.')) await this.keepDay(row);
				if (result.status === 'done' && row.kind === 'weigh.grade') await this.keepGrade(row.farmer);
				if (result.status === 'done') await this.keepJobs(row);
				if (result.status === 'done' && isNursery(row.kind)) await this.keepNursery(row);
				if (result.status === 'done' && isTrip(row.kind)) await this.keepTrip(row);
				if (result.status === 'done' && isBring(row.kind)) await this.keepBring(row);
				if (result.status === 'done' && isDay(row.kind))
					await this.db.run('DELETE FROM work WHERE id = ?', [row.id]);
				else if (result.status === 'done') {
					const me = await this.myName();
					const products = (await this.news('weighing'))?.products ?? [];
					await this.base(row.farmer, (base) => {
						const next = apply(base, row, me, products);
						return next && result.number ? { ...next, number: result.number } : next;
					});
					await this.db.run('DELETE FROM work WHERE id = ?', [row.id]);
				} else {
					await this.db.run('UPDATE work SET state = ?, message = ?, here = ? WHERE id = ?', [
						result.status,
						result.message ?? null,
						result.here ? JSON.stringify(result.here) : null,
						row.id,
					]);
				}
				if (!isDay(row.kind)) await this.refresh(row.farmer);
			}
		});
	}

	/** A photo whose farmer is already at the server. */
	async nextPhoto(): Promise<{ id: string; farmer: string; image: string; about: string | null } | null> {
		const [row] = await this.db.all<{ id: string; farmer: string; image: string; about: string | null }>(
			`SELECT id, farmer, image, about FROM photos WHERE state = 'waiting' AND farmer NOT IN (SELECT farmer FROM work) LIMIT 1`,
		);
		return row ?? null;
	}
	finishPhoto(result: Result) {
		return this.write(async () => {
			const [row] = await this.db.all<{ farmer: string; about: string | null }>(
				'SELECT farmer, about FROM photos WHERE id = ?',
				[result.id],
			);
			if (!row) return;
			if (result.status === 'done') {
				await this.db.run('DELETE FROM photos WHERE id = ?', [result.id]);
				if (row.about === null) await this.base(row.farmer, (base) => base && { ...base, photo: true });
				if (
					!row.about?.startsWith('slip:') &&
					!row.about?.startsWith('plants:') &&
					!row.about?.startsWith('cost:')
				)
					await this.refresh(row.farmer);
			} else
				await this.db.run(`UPDATE photos SET state = 'refused', message = ? WHERE id = ?`, [
					result.message ?? null,
					result.id,
				]);
		});
	}

	receive(page: Page) {
		return this.write(async () => {
			await this.db.run('DELETE FROM wards');
			for (const [place, ward] of page.wards.entries())
				await this.db.run('INSERT INTO wards (id, name, place) VALUES (?, ?, ?)', [
					ward.id,
					ward.name,
					place,
				]);
			for (const one of page.farmers) {
				if (one.gone) await this.base(one.id, () => null);
				else await this.base(one.id, () => one);
				await this.refresh(one.id);
			}
			// Farmers of a ward where this person works no more do not stay on the phone.
			const away = await this.db.all<{ id: string }>(
				'SELECT id FROM farmers WHERE base IS NOT NULL AND area NOT IN (SELECT id FROM wards)',
			);
			for (const { id } of away) {
				await this.base(id, () => null);
				await this.refresh(id);
			}
			await this.putMeta('me', JSON.stringify(page.me));
			for (const [name, one] of Object.entries(page.news ?? {}))
				await this.db.run(
					'INSERT INTO news (name, mark, value) VALUES (?, ?, ?) ON CONFLICT (name) DO UPDATE SET mark = excluded.mark, value = excluded.value',
					[name, one.mark, one.value === null ? null : JSON.stringify(one.value)],
				);
			if (page.packs) await this.putMeta('packs', JSON.stringify(page.packs));
			await this.putMeta('since', page.since);
			if (!page.more) await this.putMeta('fetched', this.now().toISOString());
		});
	}

	// Small helpers

	private async myName(): Promise<string> {
		const me = await this.meta('me');
		return me ? (JSON.parse(me) as Page['me']).name : '';
	}

	/** The server has it. We keep it until the next news, which may be cut off by the network. */
	private async keepDay(work: Work) {
		const me = JSON.parse((await this.meta('me')) ?? '{"name":""}') as Page['me'];
		const days = applyDay((await this.news('days')) ?? [], work, me.name);
		await this.db.run(`UPDATE news SET value = ? WHERE name = 'days'`, [JSON.stringify(days)]);
	}

	/** Graded and sent: it does not wait any more, also before the next news. */
	private async keepGrade(number: string) {
		const news = await this.news('weighing');
		if (!news) return;
		const value = { ...news, queue: news.queue.filter((one) => one.number !== number) };
		await this.db.run(`UPDATE news SET value = ? WHERE name = 'weighing'`, [JSON.stringify(value)]);
	}

	private async keepTrip(work: WorkRow) {
		const value = applyTrip((await this.news('trips')) ?? [], work as unknown as TripWork);
		await this.db.run(`UPDATE news SET value = ? WHERE name = 'trips'`, [JSON.stringify(value)]);
	}
	private async keepBring(work: WorkRow) {
		const value = applyBring((await this.news('bring')) ?? [], work as unknown as BringWork);
		await this.db.run(`UPDATE news SET value = ? WHERE name = 'bring'`, [JSON.stringify(value)]);
	}
	private async keepNursery(work: WorkRow) {
		const known = await this.news('nursery');
		if (!known) return;
		const value = applyNursery(known, work as unknown as NurseryWork, work.at);
		await this.db.run(`UPDATE news SET value = ? WHERE name = 'nursery'`, [JSON.stringify(value)]);
	}

	/** Done and sent: it is not on the list any more, also before the next news. */
	private async keepJobs(work: WorkRow) {
		if (work.kind !== 'job.done' && work.kind !== 'visit.add') return;
		const news = await this.news('round');
		if (!news) return;
		const jobs = news.jobs.filter((one) =>
			work.kind === 'job.done'
				? one.id !== work.farmer
				: one.kind !== 'visit' || one.farmer?.id !== work.farmer,
		);
		await this.db.run(`UPDATE news SET value = ? WHERE name = 'round'`, [JSON.stringify({ ...news, jobs })]);
	}

	private async note(work: Work, farmer: string) {
		await this.db.run('INSERT INTO work (id, kind, farmer, at, data) VALUES (?, ?, ?, ?, ?)', [
			this.newId(),
			work.kind,
			farmer,
			this.now().toISOString(),
			JSON.stringify(work.data),
		]);
	}
	/** A new farmer that never left this phone can simply be rewritten. Once it was on its way, never. */
	private async unsentAdd(farmer: string): Promise<{ id: string; data: NewFarmer } | null> {
		const row = (await this.work('waiting', farmer)).find(
			(one) => one.kind === 'farmer.add' && one.tries === 0,
		);
		return row?.kind === 'farmer.add' ? { id: row.id, data: row.data } : null;
	}
	private rewrite(id: string, data: unknown) {
		return this.db.run('UPDATE work SET data = ? WHERE id = ?', [JSON.stringify(data), id]);
	}
	private reopen(id: string, data: unknown) {
		return this.db.run(
			`UPDATE work SET id = ?, data = ?, tries = 0, state = 'waiting', message = NULL, here = NULL WHERE id = ?`,
			[this.newId(), JSON.stringify(data), id],
		);
	}
	private async base(id: string, change: (base: Farmer | null) => Farmer | null) {
		const [row] = await this.db.all<{ base: string | null }>('SELECT base FROM farmers WHERE id = ?', [id]);
		const next = change(row?.base ? (JSON.parse(row.base) as Farmer) : null);
		if (row)
			await this.db.run('UPDATE farmers SET base = ? WHERE id = ?', [next ? JSON.stringify(next) : null, id]);
		else if (next) await this.put(next, next);
	}
	/** local = base + everything that was not sent yet. */
	private async refresh(id: string) {
		const [row] = await this.db.all<{ base: string | null }>('SELECT base FROM farmers WHERE id = ?', [id]);
		const base = row?.base ? (JSON.parse(row.base) as Farmer) : null;
		const me = await this.myName();
		const products = (await this.news('weighing'))?.products ?? [];
		const local = (await this.work(undefined, id)).reduce<Farmer | null>(
			(farmer, work) => apply(farmer, work, me, products),
			base,
		);
		if (local) await this.put(base, local);
		else {
			await this.db.run('DELETE FROM farmers WHERE id = ?', [id]);
			await this.db.run('DELETE FROM work WHERE farmer = ?', [id]);
			await this.db.run('DELETE FROM photos WHERE farmer = ?', [id]);
		}
	}
	private put(base: Farmer | null, local: Farmer) {
		return this.db.run(
			`INSERT INTO farmers (id, area, plain, asked, base, local) VALUES (?, ?, ?, ?, ?, ?)
			ON CONFLICT (id) DO UPDATE SET area = excluded.area, plain = excluded.plain, asked = excluded.asked, base = excluded.base, local = excluded.local`,
			[
				local.id,
				local.area,
				plain(local.name),
				Object.keys(local.answers).length,
				base ? JSON.stringify(base) : null,
				JSON.stringify(local),
			],
		);
	}
}
