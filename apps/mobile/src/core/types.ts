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
	| { kind: 'lesson.done'; data: { farmer: string; lesson: string; answers: number[]; passed: boolean } };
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
	/** Null: every ward on this phone. */
	wards: string[] | null;
}
/** What other modules send. Null: the module is off. */
export interface News {
	lessons: Lesson[];
	advice: Advice[];
	days: Day[];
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
