import { Link, router } from '@inertiajs/react';
import { BookOpen, Check, Plug, Plus } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { ago } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { selectLook } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { Problem } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { Status } from '@/ui/Status';

export type May = Record<string, { name: string; text: string; buyer: boolean }>;
export interface PartnerRow {
	id: string;
	name: string;
	buyer: string | null;
	may: string[];
	end: string;
	minute: number;
	stopped: boolean;
	last: string | null;
	hookOff: boolean;
}

/** Which computers of others may talk to ours. */
export default function Index({
	partners,
	buyers,
	rights,
}: {
	partners: PartnerRow[];
	buyers: { id: string; name: string }[];
	rights: May;
}) {
	const [open, setOpen] = useState(false);
	const [data, setData] = useState({ name: '', buyer: '', may: ['stock'], minute: 60 });
	const [errors, setErrors] = useState<Record<string, string>>({});
	const broken = partners.filter((one) => one.hookOff).length;
	const needs = data.may.some((one) => rights[one]?.buyer);
	return (
		<Office
			title="Systems of partners"
			lead={
				broken > 0
					? `${broken} ${broken === 1 ? 'computer does' : 'computers do'} not answer.`
					: partners.length === 0
						? 'No other computer is connected.'
						: `${partners.length} ${partners.length === 1 ? 'system has' : 'systems have'} a key. All is well.`
			}
		>
			<div className="mb-7 flex flex-wrap gap-3">
				<Button
					large
					icon={Plus}
					onClick={() => {
						setErrors({});
						setOpen(true);
					}}
				>
					New system
				</Button>
				<a
					href="/partners"
					className="inline-flex min-h-15 items-center gap-2.5 rounded-xl border-2 border-soil px-6 text-xl font-semibold"
				>
					<BookOpen size={24} aria-hidden="true" />
					The guide for them
				</a>
			</div>
			<ul aria-label="Systems" className="grid grid-cols-1 gap-4 lg:grid-cols-2">
				{partners.map((one) => (
					<li key={one.id}>
						<Link
							href={`/hq/integrations/partners/${one.id}`}
							className={`flex h-full flex-wrap items-center gap-4 rounded-[28px] p-5 text-lg leading-snug hover:outline-3 hover:outline-soil ${one.stopped ? 'bg-tomato-soft' : 'bg-mist'}`}
						>
							<span className="grid size-14 flex-none place-items-center rounded-2xl bg-soil text-white">
								<Plug size={28} aria-hidden="true" />
							</span>
							<span className="min-w-0 flex-1 basis-48">
								<strong className="block text-xl">{one.name}</strong>
								{one.buyer ? `Buys as ${one.buyer}` : 'Only looks'}
								<span className="block">{`Key ends with ${one.end}`}</span>
							</span>
							<span className="grid justify-items-end gap-1.5">
								{one.stopped ? (
									<Status kind="bad">Stopped</Status>
								) : one.hookOff ? (
									<Status kind="bad">Does not answer</Status>
								) : one.last ? (
									<Status kind="good">{`Called ${ago(one.last)}`}</Status>
								) : (
									<Status kind="none">Never called</Status>
								)}
							</span>
						</Link>
					</li>
				))}
			</ul>
			{open && (
				<Panel title="A new system" onClose={() => setOpen(false)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/integrations/partners',
								{ ...data, buyer: data.buyer || null },
								{ onError: setErrors },
							);
						}}
					>
						<Problem text={errors.work ?? errors.may} />
						<Field
							label="What do you call it?"
							value={data.name}
							onChange={(event) => setData({ ...data, name: event.target.value })}
							error={errors.name}
							help="For example: orders of Fresh Corner."
						/>
						<fieldset>
							<legend className="mb-2 text-lg font-semibold">What may it do?</legend>
							<div className="grid gap-2">
								{Object.entries(rights).map(([key, one]) => {
									const on = data.may.includes(key);
									return (
										<button
											key={key}
											type="button"
											aria-pressed={on}
											onClick={() =>
												setData({
													...data,
													may: on ? data.may.filter((it) => it !== key) : [...data.may, key],
												})
											}
											className={`flex min-h-16 items-center gap-3 rounded-2xl border-3 px-4 py-2 text-left text-lg leading-snug ${on ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
										>
											<span
												className={`grid size-8 flex-none place-items-center rounded-lg ${on ? 'bg-spinach text-white' : 'border-3 border-soil-soft'}`}
											>
												{on && <Check size={20} strokeWidth={3.5} aria-hidden="true" />}
											</span>
											<span>
												<strong className="block">{one.name}</strong>
												{one.text}
											</span>
										</button>
									);
								})}
							</div>
						</fieldset>
						<label className="text-lg font-semibold">
							{needs ? 'Which buyer is it?' : 'Which buyer is it? You can leave it empty'}
							<select
								value={data.buyer}
								onChange={(event) => setData({ ...data, buyer: event.target.value })}
								className={`mt-1.5 ${selectLook}`}
							>
								<option value="">Nobody</option>
								{buyers.map((one) => (
									<option key={one.id} value={one.id}>
										{one.name}
									</option>
								))}
							</select>
						</label>
						<Field
							label="How many calls in a minute?"
							inputMode="numeric"
							value={data.minute || ''}
							onChange={(event) =>
								setData({ ...data, minute: Number(event.target.value.replace(/\D/g, '').slice(0, 4)) })
							}
							error={errors.minute}
							help="60 is enough for a shop."
						/>
						<Button type="submit" large icon={Plug}>
							Make the key
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
