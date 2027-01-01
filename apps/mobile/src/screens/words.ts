import { type PictureName, pictures } from '@art';
import type { Purpose } from '@/core/types';

export const kindPictures: Record<string, PictureName> = {
	vegetables: 'spinach',
	grain: 'maize',
	fruit: 'peach',
	eggs: 'egg',
	chickens: 'hen',
	fish: 'fish',
	seedlings: 'tray',
};
export const purposeNames: Record<Purpose, string> = {
	photo: 'Keep a photo',
	place: 'Keep the place of the farm',
	messages: 'Send messages',
	share: 'Show name and harvest to funders',
};
export const factNames: Record<string, string> = {
	name: 'Name',
	phone: 'Phone number',
	farms: 'What they farm',
	adults: 'Adults',
	children: 'Children',
	born: 'Year of birth',
	sex: 'Woman or man',
	face: 'Drawn face',
	language: 'Language',
};
export const factText = (value: unknown) =>
	Array.isArray(value)
		? value.join(', ') || 'Nothing'
		: value === null || value === undefined || value === ''
			? 'Nothing'
			: String(value);

export const months = 'Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec'.split(' ');
/** 2027-01-08 in the time of this phone. */
export const dayOf = (date = new Date()) =>
	`${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
export function when(day: string) {
	const now = new Date();
	if (day === dayOf(now)) return 'Today';
	if (day === dayOf(new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1))) return 'Tomorrow';
	return new Date(`${day}T12:00`).toLocaleDateString('en-ZA', {
		weekday: 'long',
		day: 'numeric',
		month: 'long',
	});
}
export const picture = (name: string) => (name in pictures ? name : 'star') as PictureName;
export const fits = (farms: string[], mine: string[]) =>
	farms.length === 0 || farms.some((one) => mine.includes(one));
/** First what the season asks for. */
export const inSeason = (lesson: { months: number[] }) => lesson.months.includes(new Date().getMonth() + 1);

export const care: Record<string, { name: string; picture: PictureName }> = {
	water: { name: 'Water', picture: 'can' },
	feed: { name: 'Feed', picture: 'feed' },
	weed: { name: 'Weed', picture: 'weeds' },
	prune: { name: 'Cut', picture: 'scissors' },
	spray: { name: 'Spray', picture: 'spray' },
	harvest: { name: 'Harvest', picture: 'crate' },
};
export const seen: Record<string, { name: string; picture: PictureName }> = {
	worms: { name: 'Worms', picture: 'worm' },
	spots: { name: 'Spots', picture: 'spots' },
	dry: { name: 'Dry', picture: 'dry' },
	weeds: { name: 'Weeds', picture: 'weeds' },
	animals: { name: 'Animals', picture: 'goat' },
	other: { name: 'Something else', picture: 'call' },
	'too-early': { name: 'Picked too early', picture: 'spray' },
};
export const shortDay = (day: string) =>
	new Date(`${day}T12:00`).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long' });
export const kilos = (kg: number) =>
	`${kg.toLocaleString('en-ZA', { maximumFractionDigits: kg < 10 ? 1 : 0 })} kg`;
