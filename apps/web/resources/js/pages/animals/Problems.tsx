import { problems as kinds } from '@/lib/animals';
import { HelpList, type HelpOne } from '@/ui/HelpList';

export default function Problems({
	problems,
	...page
}: {
	problems: (Omit<HelpOne, 'of'> & { animals: string; number: number })[];
	next: string | null;
	done: boolean;
}) {
	return (
		<HelpList
			title="Help with animals"
			base="/hq/animals/problems"
			farm="animals"
			kinds={kinds}
			problems={problems.map((one) => ({ ...one, of: `${one.number} ${one.animals}` }))}
			{...page}
		/>
	);
}
