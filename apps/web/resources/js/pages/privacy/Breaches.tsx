import { Link, router } from '@inertiajs/react';
import { Check, Plus } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { ago } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Lines } from '@/ui/HelperTabs';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { PrivacyTabs } from '@/ui/PrivacyTabs';
import { Status } from '@/ui/Status';

export interface BreachData {
	id: string;
	number: string;
	title: string;
	what: string;
	data: string[];
	people: string;
	found: string;
	hours: number;
	steps: { key: 'stopped' | 'regulator' | 'told' | 'learned'; words: string | null; at: string | null }[];
	by: string;
	closed: boolean;
}
const local = () => {
	const now = new Date();
	return new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
};

/** Data that went where it should not. */
export default function Breaches({
	breaches,
	kinds,
	rights,
}: {
	breaches: BreachData[];
	kinds: Record<string, string>;
	rights: { all: boolean };
}) {
	const [open, setOpen] = useState(false);
	const [data, setData] = useState({
		title: '',
		what: '',
		data: [] as string[],
		people: '',
		found_at: local(),
	});
	const [errors, setErrors] = useState<Record<string, string>>({});
	const wait = breaches.filter((one) => !one.closed).length;
	return (
		<Office
			title="Leaks"
			lead={wait === 0 ? 'No leak is open.' : `${wait} ${wait === 1 ? 'leak needs' : 'leaks need'} you.`}
		>
			<PrivacyTabs at="breaches" all={rights.all} />
			<p className="mb-5 max-w-3xl text-lg leading-snug">
				A lost phone without a lock, a list sent to the wrong person, a stolen password. Also a mistake
				counts. Write it down at once, and the page tells you what comes next.
			</p>
			<Button
				large
				tone="danger"
				icon={Plus}
				onClick={() => {
					setErrors({});
					setOpen(true);
				}}
			>
				Something leaked
			</Button>
			<ul aria-label="Leaks" className="mt-7 grid gap-3">
				{breaches.map((one) => (
					<li key={one.id}>
						<Link
							href={`/hq/privacy/breaches/${one.id}`}
							className={`flex flex-wrap items-center gap-4 rounded-[28px] p-5 text-lg leading-snug hover:outline-3 hover:outline-soil ${one.closed ? 'bg-mist' : 'bg-tomato-soft'}`}
						>
							<Picture name="lost" size={56} />
							<span className="min-w-0 flex-1 basis-52">
								<strong className="block text-xl">{one.title}</strong>
								{`${one.data.join(', ')}. ${one.people}. Found ${ago(one.found)}.`}
							</span>
							<Status kind={one.closed ? 'good' : one.steps[1]?.at ? 'wait' : 'bad'}>
								{one.closed ? 'Closed' : one.steps[1]?.at ? 'Reported' : 'Not reported'}
							</Status>
						</Link>
					</li>
				))}
			</ul>
			{open && (
				<Panel title="What happened?" onClose={() => setOpen(false)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/privacy/breaches',
								{ ...data, found_at: new Date(data.found_at).toISOString() },
								{ onError: setErrors },
							);
						}}
					>
						<Field
							label="In a few words"
							value={data.title}
							onChange={(event) => setData({ ...data, title: event.target.value })}
							error={errors.title}
						/>
						<Lines
							label="What happened?"
							most={1000}
							value={data.what}
							onChange={(what) => setData({ ...data, what })}
							error={errors.what}
							help="Write no names here."
						/>
						<fieldset>
							<legend className="mb-2 text-lg font-semibold">Which data?</legend>
							<div className="flex flex-wrap gap-2">
								{Object.entries(kinds).map(([key, name]) => {
									const on = data.data.includes(key);
									return (
										<button
											key={key}
											type="button"
											aria-pressed={on}
											onClick={() =>
												setData({
													...data,
													data: on ? data.data.filter((one) => one !== key) : [...data.data, key],
												})
											}
											className={`min-h-12 rounded-xl border-2 px-3.5 text-lg font-semibold ${on ? 'border-soil bg-soil text-white' : 'border-line'}`}
										>
											{name}
										</button>
									);
								})}
							</div>
							{errors.data && (
								<p role="alert" className="mt-2 font-semibold text-tomato-dark">
									{errors.data}
								</p>
							)}
						</fieldset>
						<Field
							label="About how many people?"
							value={data.people}
							onChange={(event) => setData({ ...data, people: event.target.value })}
							error={errors.people}
							placeholder="About 200 farmers"
						/>
						<Field
							label="When did somebody see it?"
							type="datetime-local"
							value={data.found_at}
							onChange={(event) => setData({ ...data, found_at: event.target.value })}
							error={errors.found_at}
						/>
						<Button type="submit" large icon={Check}>
							Write it down
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
