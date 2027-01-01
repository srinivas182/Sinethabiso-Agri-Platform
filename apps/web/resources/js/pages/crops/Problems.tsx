import { problems as kinds } from '@/lib/crops';
import { AiBox } from '@/ui/AiBox';
import { HelpList, type HelpOne } from '@/ui/HelpList';

export default function Problems({
	problems,
	...page
}: {
	problems: (Omit<HelpOne, 'of'> & { crop: string })[];
	next: string | null;
	done: boolean;
}) {
	return (
		<HelpList
			title="Help with plants"
			base="/hq/crops/problems"
			farm="farm"
			kinds={kinds}
			problems={problems.map((one) => ({ ...one, of: one.crop }))}
			aside={(one, write) =>
				one.ai && <AiBox ai={one.ai} problem={one.id} write={one.write} onWords={write} />
			}
			{...page}
		/>
	);
}
