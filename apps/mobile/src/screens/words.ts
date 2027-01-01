import type { PictureName } from '@art';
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
