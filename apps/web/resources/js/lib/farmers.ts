import type { PictureName } from '@/art/art';

export interface SmallFarmer {
	id: string;
	number: string;
	name: string;
	area: string;
	farms: string[];
	face: number;
	photo: string | null;
	asked: boolean;
}

/** The picture of each kind of farming, and of each question. */
export const kindPictures: Record<string, PictureName> = {
	vegetables: 'spinach',
	grain: 'maize',
	fruit: 'peach',
	eggs: 'egg',
	chickens: 'hen',
	fish: 'fish',
	seedlings: 'tray',
};
export const kindNames: Record<string, string> = {
	vegetables: 'Vegetables',
	grain: 'Maize and grain',
	fruit: 'Fruit',
	eggs: 'Eggs',
	chickens: 'Chickens',
	fish: 'Fish',
	seedlings: 'Seedlings',
};
export const purposeNames: Record<string, string> = {
	photo: 'Keep a photo',
	place: 'Keep the place of the farm',
	messages: 'Send messages',
	share: 'Show name and harvest to funders',
};
