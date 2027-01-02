import type { AskWork, HelperNews, Questions } from './ask';
import type { Bring, BringWork } from './bring';
import type { CostNews, CostWork } from './costs';
import type { FarmerPlants, PlantWork, Thing, Trip, TripWork } from './giving';
import type { FarmerMoney, PayWork } from './money';
import type { Nursery, NurseryWork } from './nursery';
import type { RightWork } from './rights';
import type { YesCard, YesWork } from './yes';

/** The small part of SQLite that we use. The phone, the browser and the tests each bring their own. */
export interface Db {
	run(sql: string, params?: (string | number | null)[]): Promise<void>;
	all<T>(sql: string, params?: (string | number | null)[]): Promise<T[]>;
	/** Everything inside happens, or nothing. */
	tx(work: () => Promise<void>): Promise<void>;
}

export type Purpose = 'photo' | 'place' | 'messages' | 'share';
export const purposes: Purpose[] = ['photo', 'place', 'messages', 'share'];
export const kinds = ['vegetables', 'grain', 'fruit', 'eggs', 'chickens', 'fish', 'seedlings'] as const;

/** What can be changed field by field. */
export interface Facts {
	name: string;
	phone: string | null;
	farms: string[];
	adults: number | null;
	children: number | null;
	born: number | null;
	sex: string | null;
	face: number;
	language: string;
}
export interface Farmer extends Facts {
	id: string;
	number: string | null;
	area: string;
	answers: Partial<Record<Purpose, boolean>>;
	photo: boolean;
	place: boolean;
	idEnd: string | null;
	/** Lesson id => heard it, or answered the questions well. */
	learned?: Record<string, 'came' | 'passed'> | null;
	/** What grows. Missing when the module is off or nothing is written yet. */
	farm?: Farm | null;
	/** Flocks and ponds. */
	animals?: Group[] | null;
	/** The last visit. */
	visit?: Visited | null;
	/** What the photo AI saw, by problem. Only officers get this. */
	seen?: Record<string, Seen> | null;
	/** What she wished for and got from the nursery. */
	plants?: FarmerPlants | null;
	/** What was earned, paid, and where it goes. Only phones of officers get this. */
	money?: FarmerMoney | null;
	/** The last five. */
	slips?: Slip[] | null;
}
export interface Answer {
	answer: boolean;
	words: string;
	at: string;
}
export interface NewFarmer extends Facts {
	id: string;
	area: string;
	id_number: string | null;
	latitude: number | null;
	longitude: number | null;
	answers: Partial<Record<Purpose, Answer>>;
}
export type Work =
	| { kind: 'farmer.add'; data: NewFarmer }
	| { kind: 'farmer.answer'; data: { farmer: string; purpose: Purpose; answer: boolean; words: string } }
	| { kind: 'farmer.change'; data: { farmer: string; was: Partial<Facts>; now: Partial<Facts> } }
	| DayWork
	| FarmWork
	| AnimalWork
	| WeighWork
	| RoundWork
	| PhotoWork
	| NurseryWork
	| TripWork
	| BringWork
	| PayWork
	| CostWork
	| AskWork
	| YesWork
	| PlantWork
	| RightWork
	| { kind: 'lesson.done'; data: { farmer: string; lesson: string; answers: number[]; passed: boolean } };
/** A corner of the land: latitude and longitude. */
export type Corner = [number, number];
export interface Plot {
	id: string;
	name: string;
	m2: number | null;
	walked: boolean;
}
export interface Planting {
	id: string;
	plot: string | null;
	crop: string;
	variety: string | null;
	day: string;
	plants: number | null;
	lost: number;
	/** Picked in this harvest time. */
	kg: number;
	/** No picking before this day, because of a spray. */
	safe: string | null;
	diary: { kind: string; day: string; kg: number | null; spray: string | null; early: boolean; by: string }[];
	problems: {
		id: string;
		kind: string;
		note: string | null;
		photo: boolean;
		answer: string | null;
		by: string | null;
		open: boolean;
	}[];
}
export interface Farm {
	plots: Plot[];
	plantings: Planting[];
}
export interface Crop {
	id: string;
	picture: string;
	name: Record<string, string>;
	kind: 'crop' | 'tree';
	days: number | null;
	weeks: number | null;
	harvestMonths: number[];
	fullAfterYears: number | null;
	kgPerPlant: number | null;
	months: number[];
}
/** Work on a farm. */
export type FarmWork =
	| {
			kind: 'plot.add';
			data: { farmer: string; id: string; name: string; m2: number | null; shape: Corner[] | null };
	  }
	| {
			kind: 'planting.add';
			data: {
				farmer: string;
				id: string;
				crop: string;
				plot: string | null;
				day: string;
				plants: number | null;
				variety: string | null;
			};
	  }
	| {
			kind: 'crop.care';
			data: {
				farmer: string;
				planting: string;
				kind: string;
				day: string;
				spray: string | null;
				wait: number | null;
			};
	  }
	| { kind: 'crop.harvest'; data: { farmer: string; planting: string; kg: number; day: string } }
	| {
			kind: 'crop.problem';
			data: { farmer: string; id: string; planting: string; kind: string; note: string | null };
	  }
	| { kind: 'planting.end'; data: { farmer: string; planting: string; reason: string } };
/** A flock or a pond. */
export interface Group {
	id: string;
	/** Which kind of animals. */
	animals: string;
	name: string | null;
	number: number;
	came: number;
	cameOn: string;
	born: string;
	dead: number;
	eggs: number;
	feedKg: number;
	sold: number;
	soldKg: number;
	/** No eggs or no meat before this day, because of a medicine. */
	eggsSafe: string | null;
	meatSafe: string | null;
	given: string[];
	due: string | null;
	/** The last 14 days. A day that is missing was not written down. */
	eggDays: Record<string, number>;
	deadWeek: number;
	diary: {
		kind: string;
		day: string;
		count: number | null;
		broken: number | null;
		kg: number | null;
		medicine: string | null;
		temperature: number | null;
		colour: string | null;
		early: boolean;
		by: string;
	}[];
	problems: Planting['problems'];
}
export interface AnimalKind {
	id: string;
	picture: string;
	name: Record<string, string>;
	type: 'eggs' | 'meat' | 'fish';
	layFrom: number | null;
	readyWeeks: number | null;
	kgEach: number | null;
	deathsLimit: number;
	plan: { day: number; name: string }[];
}
type OnGroup<T> = { farmer: string; group: string } & T;
/** Work with animals. */
export type AnimalWork =
	| {
			kind: 'animals.add';
			data: {
				farmer: string;
				id: string;
				animals: string;
				name: string | null;
				number: number;
				weeks: number | null;
				day: string;
			};
	  }
	| {
			kind: 'animals.day';
			data: OnGroup<{
				kind: string;
				day: string;
				count: number | null;
				broken: number | null;
				kg: number | null;
				temperature: number | null;
				colour: string | null;
			}>;
	  }
	| {
			kind: 'animals.medicine';
			data: OnGroup<{
				kind: 'medicine' | 'vaccine';
				day: string;
				medicine: string;
				waitEggs: number | null;
				waitMeat: number;
			}>;
	  }
	| { kind: 'animals.problem'; data: OnGroup<{ id: string; kind: string; note: string | null }> }
	| { kind: 'animals.end'; data: OnGroup<{ reason: string }> };
export type Unit = 'kg' | 'eggs';
export type Grade = 'A' | 'B' | 'C' | 'refused';
export interface Product {
	/** crop:<id>, eggs:<id> or meat:<id> */
	key: string;
	name: Record<string, string>;
	picture: string;
	unit: Unit;
	/** Cents for one kg or one egg, by grade, as they are today. */
	prices?: Record<string, number>;
}
export type Hold = { until: string; why: 'spray' | 'medicine' } | null;
export interface Slip {
	number: string;
	day: string;
	at: string;
	product: string;
	name: Record<string, string>;
	picture: string;
	unit: Unit;
	net: number;
	first: number;
	grade: Grade | null;
	reason: string | null;
	hold: Hold;
	state: 'waiting' | 'good' | 'refused' | 'cancelled';
	lot: string | null;
	by: string;
	/** Somebody asked to change it, and nobody decided yet. */
	asked?: boolean;
}
/** Food that waits for a grade. Without the farmer: a grade is for the food and not for the person. */
export interface ToGrade {
	number: string;
	name: string;
	picture: string;
	unit: Unit;
	net: number;
	crates: number;
	point: string | null;
	at: string;
}
export type WeighWork =
	| {
			kind: 'weigh.add';
			data: {
				farmer: string;
				number: string;
				product: string;
				crates: number[];
				tare: number;
				point: string | null;
				agreed: true;
				source: 'hand' | 'scale';
			};
	  }
	| {
			kind: 'weigh.change';
			data: {
				farmer: string;
				number: string;
				id: string;
				kind: 'weight' | 'cancel';
				now: number | null;
				why: string;
			};
	  }
	| { kind: 'weigh.grade'; data: { number: string; grade: Grade; reason: string | null } };
export type VisitState = 'good' | 'watch' | 'help';
export interface Visited {
	last: string;
	state: VisitState;
	next: string | null;
	by: string;
}
/** What the office asked this person to do. */
export interface Job {
	id: string;
	kind: string;
	words: string | null;
	due: string;
	by: string;
	late: boolean;
	farmer: { id: string; name: string; phone: string | null } | null;
}
export interface Seen {
	status: 'waiting' | 'done' | 'failed';
	message: string | null;
	/** Not a real answer, only for showing. */
	example: boolean;
	suggestions: { key: string; name: string; latin: string | null; sure: number }[];
	/** What the officer chose, or "none". */
	right: string | null;
	by: string | null;
}
/** The photo AI. It only gives ideas to the officer. */
export type PhotoWork =
	| { kind: 'photo.ask'; data: { farmer: string; problem: string; no_person: true } }
	| { kind: 'photo.decide'; data: { farmer: string; problem: string; right: string; answer: string } };
export type RoundWork =
	| {
			kind: 'visit.add';
			data: {
				farmer: string;
				id: string;
				state: VisitState;
				about: string[];
				note: string | null;
				next: string | null;
				/** The farmer showed the card, and the camera read it. */
				card: boolean;
			};
	  }
	| { kind: 'job.done'; data: { task: string; title: string; answer: string | null } };
/** Work on a training day. */
export type DayWork =
	| { kind: 'training.add'; data: NewDay }
	| {
			kind: 'training.came';
			data: { training: string; farmer: string; lesson: string; came: boolean };
	  }
	| { kind: 'training.done'; data: { training: string; lesson: string; done: boolean } };
export interface NewDay {
	id: string;
	lesson: string;
	area: string;
	place: string;
	/** 2027-01-31 */
	day: string;
	time: string | null;
}
export interface Day extends NewDay {
	trainer: string;
	done: boolean;
	guests: string[];
}
type Words = Record<string, string>;
export interface LessonFile {
	id: string;
	kind: 'video' | 'sign' | 'sound';
	language: string;
	part: string;
	type: string;
	size: number;
	url: string;
}
export interface Lesson {
	id: string;
	picture: string;
	title: Words;
	steps: { id: string; picture: string; text: Words }[];
	questions: { id: string; text: Words; options: { picture: string; text: Words }[]; right: number }[];
	/** Empty: for every farmer, and the whole year. */
	farms: string[];
	months: number[];
	minutes: number;
	checkedBy?: string | null;
	languages: string[];
	files: LessonFile[];
}
export interface Advice {
	id: string;
	picture: string;
	text: Words;
	farms: string[];
	months: number[];
	lesson: string | null;
	checkedBy?: string | null;
	/** Null: every ward on this phone. */
	wards: string[] | null;
}
export interface Told {
	id: string;
	topic: string;
	words: string;
	farms: string[];
	day: string;
	/** Not really sent, only for showing. */
	example: boolean;
}
/** What other modules send. Null: the module is off. */
export interface News {
	lessons: Lesson[];
	advice: Advice[];
	days: Day[];
	crops: { crops: Crop[]; sprays: { name: string; wait: number }[] };
	animals: {
		kinds: AnimalKind[];
		medicines: { name: string; waitEggs: number; waitMeat: number }[];
		/** Many deaths on several farms of a ward. */
		alarms: { id: string; ward: string; about: 'birds' | 'fish'; farms: number }[];
	};
	/** What the farmers of these wards got by SMS in the last 30 days, the newest first. */
	told: Told[];
	photoAi: { name: string; example: boolean; crops: string[] };
	round: { visits: boolean; every: number; jobs: Job[] };
	weighing: {
		weigh: boolean;
		grade: boolean;
		products: Product[];
		points: { id: string; area: string; name: string }[];
		queue: ToGrade[];
	};
	nursery: Nursery;
	trips: Trip[];
	bring: Bring[];
	things: Thing[];
	costs: CostNews;
	/** What the helper needs to answer without network. */
	helper: HelperNews;
	questions: Questions;
	/** What waits for a yes of this person. */
	yes: YesCard[];
	/** This phone may ask about money. */
	money: boolean;
	/** This phone may write down what a farmer asks about the own data. */
	rights: boolean;
}

export type WorkState = 'waiting' | 'refused' | 'conflict';
export type WorkRow = Work & {
	id: string;
	farmer: string;
	at: string;
	tries: number;
	state: WorkState;
	message: string | null;
	here: Partial<Facts> | null;
};
export interface Result {
	id: string;
	status: 'done' | 'refused' | 'conflict';
	message?: string;
	number?: string;
	here?: Partial<Facts>;
}
export type ServerFarmer = (Farmer & { gone?: false }) | { id: string; gone: true };
export interface Page {
	/** Without "write" this person changes nothing about farmers, like a trainer. */
	me: { name: string; write?: boolean; roles: { name: string; area: string }[] };
	wards: { id: string; name: string }[];
	packs: Record<string, { name: string; texts: Record<string, string> }> | null;
	farmers: ServerFarmer[];
	news?: { [name in keyof News]?: { mark: string; value: News[name] | null } };
	more: boolean;
	since: string;
}
