import type { PictureName } from '@/art/art';

export interface Yes {
	kind: string;
	id: string;
	picture: PictureName;
	title: string;
	text: string;
	cents?: number | null;
	at: string;
	/** What to see first. */
	warn?: string | null;
	good?: string | null;
	photo?: string | null;
	/** The six numbers are needed. */
	code?: boolean;
	/** Who said the first of two. */
	first?: string | null;
	/** It can only be decided on its own page. */
	look?: string | null;
}
export interface Stand {
	id: string;
	away: string;
	person: string;
	from: string;
	to: string;
	state: 'asks' | 'agreed' | 'refused' | 'ended';
	agreed: string | null;
	why: string | null;
}
export interface Point {
	id: string;
	what: 'proof' | 'finding';
	weight: number;
	title: string;
	label: string | null;
	to: string;
	due: string;
	late: boolean;
	state: 'asked' | 'answered' | 'done';
	by: string;
	at: string;
	audit: string | null;
}
export interface Trail {
	title: string;
	text: string;
	cents: number | null;
	href: string | null;
	steps: { words: string; who: string | null; at: string | null; ok: boolean }[];
	checks: { ok: boolean; words: string }[];
}
export interface Proof {
	lines: number;
	parts: number;
	until: string | null;
	sum: string | null;
	checked: string | null;
	unchecked: number;
	broken: { from: string; to: string; why: string }[];
}

export const weights: Record<number, string> = { 1: 'Small', 2: 'Important', 3: 'Urgent' };
export const pointStates = {
	asked: ['wait', 'Waits for an answer'],
	answered: ['wait', 'Answered. Look at it'],
	done: ['good', 'Finished'],
} as const;

/** "3 days ago", so that nobody has to count. */
export function ago(at: string, now = Date.now()): string {
	const hours = Math.max(0, Math.floor((now - new Date(at).getTime()) / 3_600_000));
	if (hours < 1) return 'just now';
	if (hours < 24) return hours === 1 ? '1 hour ago' : `${hours} hours ago`;
	const days = Math.floor(hours / 24);
	return days === 1 ? 'yesterday' : `${days} days ago`;
}
/** The first letters of a number that somebody writes down by hand. */
export const short = (sum: string) => (sum.slice(0, 32).match(/.{4}/g) ?? []).join(' ');

const both = new Intl.DateTimeFormat('en-ZA', {
	day: 'numeric',
	month: 'short',
	hour: '2-digit',
	minute: '2-digit',
});
const only = new Intl.DateTimeFormat('en-ZA', { day: 'numeric', month: 'short', timeZone: 'UTC' });
export const moment = (at: string) =>
	at.length === 10 ? only.format(new Date(`${at}T12:00:00Z`)) : both.format(new Date(at));
