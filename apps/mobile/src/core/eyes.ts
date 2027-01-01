import type { Farmer, PhotoWork } from './types';

export const isPhoto = (kind: string): kind is PhotoWork['kind'] => kind.startsWith('photo.');

/** A number alone sounds like the truth. The same words as on the website. */
export const sureness = (sure: number) => (sure >= 70 ? 'Quite sure' : sure >= 40 ? 'Maybe' : 'Not sure');

export function applyPhoto(farmer: Farmer, work: PhotoWork, by: string): Farmer {
	const { problem } = work.data;
	const known = farmer.seen?.[problem];
	if (work.kind === 'photo.ask')
		return {
			...farmer,
			seen: {
				...farmer.seen,
				[problem]: {
					status: 'waiting',
					message: null,
					example: false,
					suggestions: [],
					right: null,
					by: null,
				},
			},
		};
	const { right, answer } = work.data;
	return {
		...farmer,
		seen: known ? { ...farmer.seen, [problem]: { ...known, right, by } } : farmer.seen,
		farm: farmer.farm && {
			...farmer.farm,
			plantings: farmer.farm.plantings.map((one) => ({
				...one,
				problems: one.problems.map((row) => (row.id === problem ? { ...row, answer, by } : row)),
			})),
		},
	};
}
