import { type PictureName, pictures } from '@art';
import type { Job, Purpose, VisitState } from '@/core/types';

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

export const jobs: Record<string, { name: string; picture: PictureName }> = {
	eggs: { name: 'Eggs', picture: 'egg' },
	feed: { name: 'Feed', picture: 'feed' },
	water: { name: 'Water', picture: 'can' },
	dead: { name: 'Died', picture: 'gone' },
	sold: { name: 'Sold', picture: 'money' },
	pond: { name: 'Water', picture: 'pond' },
	medicine: { name: 'Medicine', picture: 'medicine' },
	vaccine: { name: 'Vaccine', picture: 'medicine' },
};
export const waters: Record<string, { name: string; picture: PictureName }> = {
	clear: { name: 'Clear', picture: 'water-clear' },
	green: { name: 'Green', picture: 'water-green' },
	dark: { name: 'Dark green', picture: 'water-dark' },
	brown: { name: 'Brown', picture: 'water-brown' },
};
/** What somebody can see. It is never the name of a sickness. */
export const sick: Record<string, { name: string; picture: PictureName }> = {
	cough: { name: 'Cough', picture: 'cough' },
	droppings: { name: 'Bad droppings', picture: 'droppings' },
	tired: { name: 'Tired', picture: 'sick' },
	'few-eggs': { name: 'Few eggs', picture: 'few-eggs' },
	animals: { name: 'Wild animals', picture: 'dog' },
	gasping: { name: 'Fish at the top', picture: 'gasping' },
	'fish-spots': { name: 'Spots', picture: 'fish-spots' },
	water: { name: 'Bad water', picture: 'water-brown' },
	other: { name: 'Something else', picture: 'call' },
	deaths: { name: 'Too many died', picture: 'gone' },
	'too-early': { name: 'Sold too early', picture: 'medicine' },
};

export const states: Record<VisitState, { name: string; picture: PictureName }> = {
	good: { name: 'Good', picture: 'glad' },
	watch: { name: 'Look again soon', picture: 'unsure' },
	help: { name: 'Needs help', picture: 'sad' },
};
export const abouts: Record<string, { name: string; picture: PictureName }> = {
	crops: { name: 'Crops', picture: 'spinach' },
	animals: { name: 'Animals', picture: 'hen' },
	water: { name: 'Water', picture: 'can' },
	advice: { name: 'Advice', picture: 'star' },
	papers: { name: 'Papers', picture: 'slip' },
	other: { name: 'Something else', picture: 'call' },
};
export const jobPictures: Record<string, PictureName> = {
	visit: 'boots',
	call: 'call',
	bring: 'truck',
	repair: 'spanner',
	question: 'mic',
	other: 'star',
};
/** "Visit Gogo Maseko", or what somebody wrote. */
export const jobTitle = (one: Pick<Job, 'kind' | 'words' | 'farmer'>) =>
	one.farmer
		? `${{ call: 'Call', bring: 'Bring to' }[one.kind] ?? 'Visit'} ${one.farmer.name}`
		: (one.words ?? 'Job');
export function ago(day: string) {
	const days = Math.round((Date.parse(`${dayOf()}T12:00Z`) - Date.parse(`${day}T12:00Z`)) / 86_400_000);
	if (days <= 0) return days === 0 ? 'today' : `in ${-days} ${days === -1 ? 'day' : 'days'}`;
	return days === 1 ? 'yesterday' : `${days} days ago`;
}

export const whyNot: Record<string, { name: string; picture: PictureName }> = {
	dirty: { name: 'Dirty', picture: 'dirty' },
	rotten: { name: 'Rotten', picture: 'rotten' },
	small: { name: 'Too small', picture: 'small' },
	insects: { name: 'Insects', picture: 'worm' },
	broken: { name: 'Broken', picture: 'cracked' },
	other: { name: 'Something else', picture: 'call' },
	spray: { name: 'Spray on it', picture: 'spray' },
	medicine: { name: 'Medicine in it', picture: 'medicine' },
};
