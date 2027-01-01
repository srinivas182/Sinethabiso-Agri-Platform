import type { PictureName } from '@/art/art';
import type { Pack } from './texts';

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
	picture: PictureName;
	title: Words;
	steps: { id: string; picture: PictureName; text: Words }[];
	questions: {
		id: string;
		text: Words;
		options: { picture: PictureName; text: Words }[];
		right: number;
	}[];
	farms: string[];
	months: number[];
	minutes: number;
	languages: string[];
	open: boolean;
	checkedBy: string | null;
	files: LessonFile[];
}
export interface Day {
	id: string;
	place: string;
	day: string;
	time: string | null;
	area: string;
	trainer: string;
	came: number;
	done: boolean;
	cancelled: boolean;
	lesson: { id: string; name: string; picture: PictureName };
}

export const months = 'Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec'.split(' ');
export const when = (day: string) =>
	new Intl.DateTimeFormat('en-ZA', { weekday: 'long', day: 'numeric', month: 'long' }).format(
		new Date(`${day}T12:00`),
	);

/** The lesson in one language, in the same shape as every other text, so that the same voice reads it. */
export function lessonPack(lesson: Lesson, language: string, farmer: Pack): Pack {
	const spoken = lesson.languages.includes(language) ? language : 'en';
	const words = (one: Words) => one[spoken] ?? one.en ?? '';
	const texts: Words = { ...farmer.texts, title: words(lesson.title) };
	for (const step of lesson.steps) texts[step.id] = words(step.text);
	for (const question of lesson.questions) {
		texts[question.id] = words(question.text);
		question.options.forEach((option, n) => {
			texts[`${question.id}.${n}`] = words(option.text);
		});
	}
	const voices = { ...farmer.voices };
	for (const file of lesson.files)
		if (file.kind === 'sound' && file.language === spoken) voices[file.part] = file.url;
	return { language: spoken, texts, voices };
}
