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
	| { kind: 'farmer.change'; data: { farmer: string; was: Partial<Facts>; now: Partial<Facts> } };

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
	me: { name: string; roles: { name: string; area: string }[] };
	wards: { id: string; name: string }[];
	packs: Record<string, { name: string; texts: Record<string, string> }> | null;
	farmers: ServerFarmer[];
	more: boolean;
	since: string;
}
