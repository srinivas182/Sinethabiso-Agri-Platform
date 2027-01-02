import { Printer } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';
import { selectLook } from '@/ui/Choose';
import { Picture } from '@/ui/Picture';

interface Props {
	guides: {
		key: string;
		name: string;
		first: string;
		never: string;
		steps: { picture: PictureName; text: string }[];
	}[];
	day: { picture: PictureName; name: string; text: string }[];
	open: string;
}
const grounds = ['bg-maize-soft', 'bg-spinach-soft', 'bg-water-soft', 'bg-beetroot-soft'];

/** One page for each kind of work. It fits on one sheet of paper. */
export default function Guides({ guides, day, open }: Props) {
	const [at, setAt] = useState(open);
	const guide = guides.find((one) => one.key === at);
	return (
		<Office title={guide ? guide.name : 'The first day with a team'} lead={guide?.first}>
			<div className="mb-7 flex flex-wrap items-end gap-3 print:hidden">
				<label className="grid min-w-0 flex-1 basis-60 gap-1.5 text-lg font-semibold">
					Whose page?
					<select value={at} onChange={(event) => setAt(event.target.value)} className={selectLook}>
						{guides.map((one) => (
							<option key={one.key} value={one.key}>
								{one.name}
							</option>
						))}
						<option value="day">The first day with a team</option>
					</select>
				</label>
				<Button large icon={Printer} onClick={() => window.print()}>
					Print
				</Button>
			</div>
			<ol
				aria-label="Steps"
				className="grid grid-cols-1 gap-4 min-[560px]:grid-cols-2 xl:grid-cols-3 print:grid-cols-2"
			>
				{(guide ? guide.steps.map((one) => ({ ...one, name: '' })) : day).map((step, n) => (
					<li
						key={step.text}
						className={`flex items-center gap-4 rounded-[30px] p-5 break-inside-avoid ${grounds[n % 4]}`}
					>
						<span className="grid flex-none justify-items-center gap-1.5">
							<Picture name={step.picture} size={80} />
							<strong className="grid size-9 place-items-center rounded-full bg-white text-xl">
								{n + 1}
							</strong>
						</span>
						<p className="min-w-0 flex-1 text-xl font-semibold leading-snug">
							{step.name && <strong className="block text-2xl">{step.name}</strong>}
							{step.text}
						</p>
					</li>
				))}
			</ol>
			{guide && (
				<p className="mt-5 flex items-center gap-4 rounded-[30px] bg-tomato p-5 text-xl font-bold leading-snug text-white break-inside-avoid">
					<Picture name="sad" size={60} />
					<span className="min-w-0 flex-1">{guide.never}</span>
				</p>
			)}
			<p className="mt-5 rounded-[30px] border-3 border-soil p-5 text-xl font-bold">
				I call: ____________________
			</p>
		</Office>
	);
}
