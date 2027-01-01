import type { PictureName } from '@/art/art';
import type { StatusKind } from '@/ui/Status';

export interface MessageRow {
	id: string;
	area: string;
	farms: string[];
	topic: string;
	texts: Record<string, string>;
	urgent: boolean;
	state: 'asks' | 'ready' | 'sending' | 'done' | 'stopped' | 'refused';
	why: string | null;
	people: number;
	parts: number;
	example: boolean;
	goAt: string;
	by: string;
	checkedBy: string | null;
	at: string;
	counts: Partial<Record<'waiting' | 'sent' | 'arrived' | 'failed' | 'full' | 'no' | 'parts', number>>;
}
export type Topics = Record<string, { name: string; picture: PictureName }>;
export const messageStates: Record<MessageRow['state'], { name: string; kind: StatusKind }> = {
	asks: { name: 'A second person looks', kind: 'wait' },
	ready: { name: 'Goes out soon', kind: 'wait' },
	sending: { name: 'Goes out now', kind: 'wait' },
	done: { name: 'Sent', kind: 'good' },
	stopped: { name: 'Stopped', kind: 'bad' },
	refused: { name: 'Not sent', kind: 'bad' },
};
export const when = (at: string) =>
	new Intl.DateTimeFormat('en-ZA', {
		weekday: 'short',
		day: 'numeric',
		month: 'short',
		hour: '2-digit',
		minute: '2-digit',
	}).format(new Date(at));
export const rand = (cents: number) =>
	`R ${(cents / 100).toLocaleString('en-ZA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
export const count = (n: number, one: string, more: string) =>
	`${n.toLocaleString('en-ZA')} ${n === 1 ? one : more}`;
