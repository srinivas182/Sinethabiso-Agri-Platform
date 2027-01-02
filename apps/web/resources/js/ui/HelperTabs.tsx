import { Link } from '@inertiajs/react';

export interface Rights {
	expert: boolean;
	set: boolean;
	look: boolean;
	answer: boolean;
}
const tabs = [
	['questions', '/hq/questions', 'Questions', 'answer'],
	['answers', '/hq/questions/answers', 'Good answers', 'answer'],
	['use', '/hq/questions/use', 'How it goes', 'look'],
] as const;

export const HelperTabs = ({ at, rights }: { at: (typeof tabs)[number][0]; rights: Rights }) => (
	<nav aria-label="Helper" className="mb-7 flex flex-wrap gap-2">
		{tabs
			.filter(([, , , right]) => rights[right])
			.map(([key, href, name]) => (
				<Link
					key={key}
					href={href}
					aria-current={at === key ? 'page' : undefined}
					className={`flex min-h-12 items-center rounded-xl px-4 text-lg font-semibold ${at === key ? 'bg-soil text-white' : 'bg-mist'}`}
				>
					{name}
				</Link>
			))}
	</nav>
);

/** A place for more than one line, with its question and its problem. */
export const Lines = ({
	label,
	value,
	onChange,
	error,
	most,
	help,
}: {
	label: string;
	value: string;
	onChange: (text: string) => void;
	error?: string;
	most: number;
	help?: string;
}) => (
	<label className="grid gap-1.5 text-lg font-semibold">
		{label}
		<textarea
			rows={3}
			maxLength={most}
			value={value}
			aria-invalid={error ? true : undefined}
			onChange={(event) => onChange(event.target.value)}
			className={`w-full rounded-xl border-2 bg-white p-4 text-lg font-normal ${error ? 'border-tomato' : 'border-soil-soft'}`}
		/>
		{error ? (
			<span role="alert" className="text-tomato-dark">
				{error}
			</span>
		) : (
			help && <span className="font-normal text-soil-soft">{help}</span>
		)}
	</label>
);
