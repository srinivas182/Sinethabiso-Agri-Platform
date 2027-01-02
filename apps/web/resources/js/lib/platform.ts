import type { StatusKind } from '@/ui/Status';

export type Channel = 'test' | 'few' | 'all';
export type State = 'new' | 'good' | 'bad' | 'quiet' | 'stopped';
export interface Customer {
	id: string;
	name: string;
	address: string;
	country: string;
	contact: string | null;
	channel: Channel;
	state: State;
	trouble: string[];
	seen: string | null;
	version: string | null;
	backup: { at: string; mb: number; elsewhere: boolean } | null;
	practice: { at: string; seconds: number; ok: boolean } | null;
	freeGb: number | null;
}
export type Channels = Record<Channel, [string, string]>;
export const states: Record<State, { kind: StatusKind; word: string; look: string }> = {
	bad: { kind: 'bad', word: 'Needs us', look: 'bg-tomato-soft' },
	quiet: { kind: 'bad', word: 'Quiet', look: 'bg-tomato-soft' },
	new: { kind: 'wait', word: 'Not there yet', look: 'bg-maize-soft' },
	good: { kind: 'good', word: 'Works', look: 'bg-mist' },
	stopped: { kind: 'none', word: 'Left', look: 'bg-mist' },
};
export const size = (mb: number) => (mb >= 1024 ? `${(mb / 1024).toFixed(1)} GB` : `${mb} MB`);
/** "34 seconds", "3 minutes" */
export const took = (seconds: number) =>
	seconds < 90 ? `${seconds} seconds` : `${Math.round(seconds / 60)} minutes`;
