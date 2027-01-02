import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { rand, toCents } from '@/lib/money';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { YesTabs } from '@/ui/YesTabs';

interface Now {
	alone: number;
	big: number;
	twice: number | null;
	hours: number;
}

/** Who says yes, as steps that grow with the money. */
export default function Rules({
	now,
	who,
	can,
	open,
}: {
	now: Now;
	who: { kind: string; name: string; who: string }[];
	can: boolean;
	open: { words: string[]; reason: string; by: string } | null;
}) {
	const [edit, setEdit] = useState<Record<'alone' | 'big' | 'twice' | 'hours' | 'reason', string> | null>(
		null,
	);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const steps: {
		from: string;
		who: string;
		text: string;
		look: string;
		high: string;
		picture: PictureName;
	}[] = [
		{
			from: `Up to ${rand(now.alone)} a day`,
			who: 'Nobody else',
			text: 'With a photo, and inside the budget.',
			look: 'bg-mist',
			high: 'lg:pt-6',
			picture: 'receipt',
		},
		{
			from: `Up to ${rand(now.big)}`,
			who: 'The manager of the area',
			text: 'The nearest one who did not ask.',
			look: 'bg-spinach-soft',
			high: 'lg:pt-14',
			picture: 'boots',
		},
		{
			from: `From ${rand(now.big)}`,
			who: 'The payment approver',
			text: 'Also for each payment list, price, budget and month.',
			look: 'bg-maize-soft',
			high: 'lg:pt-22',
			picture: 'stamp',
		},
		{
			from: now.twice === null ? 'Not used now' : `From ${rand(now.twice)}`,
			who: 'Two people',
			text: 'Two payment approvers, one after the other.',
			look: now.twice === null ? 'bg-mist' : 'bg-beetroot-soft',
			high: 'lg:pt-30',
			picture: 'pair',
		},
	];
	const field = (key: 'alone' | 'big' | 'twice' | 'hours' | 'reason', label: string, help?: string) =>
		edit && (
			<Field
				label={label}
				inputMode={key === 'reason' ? undefined : 'decimal'}
				value={edit[key]}
				onChange={(event) => setEdit({ ...edit, [key]: event.target.value })}
				error={errors[key]}
				help={help}
			/>
		);
	return (
		<Office
			title="Who says yes"
			lead="Nobody can agree to what they asked for. The more money, the more eyes."
		>
			<YesTabs at="rules" />
			{open && (
				<div className="mb-7 grid gap-2 rounded-3xl bg-maize-soft p-5 text-lg">
					<Status kind="wait">New rules wait for another person</Status>
					{open.words.map((one) => (
						<p key={one} className="font-semibold">
							{one}
						</p>
					))}
					<p>{`${open.by}: ${open.reason}`}</p>
				</div>
			)}
			<ol className="mb-8 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4">
				{steps.map((one) => (
					<li
						key={one.who}
						className={`flex flex-col gap-1 rounded-[28px] p-5 text-lg leading-snug sm:h-full lg:h-auto ${one.look} ${one.high}`}
					>
						<Picture name={one.picture} size={62} />
						<strong className="mt-2 text-xl">{one.from}</strong>
						<span className="font-semibold">{one.who}</span>
						<span>{one.text}</span>
					</li>
				))}
			</ol>
			<p className="mb-6 max-w-2xl text-lg">{`What waits longer than ${now.hours} hours is shown to the next level too, and the person who decides is told.`}</p>
			{can && (
				<Button
					large
					tone="quiet"
					onClick={() =>
						setEdit({
							alone: String(now.alone / 100),
							big: String(now.big / 100),
							twice: now.twice === null ? '' : String(now.twice / 100),
							hours: String(now.hours),
							reason: '',
						})
					}
				>
					Change the rules
				</Button>
			)}
			<h2 className="mt-10 mb-3 text-2xl">For each thing</h2>
			<dl className="grid gap-x-8 sm:grid-cols-2">
				{who.map((one) => (
					<div key={one.kind} className="border-b border-line py-3 text-lg leading-snug">
						<dt className="font-bold">{one.name}</dt>
						<dd>{one.who}</dd>
					</div>
				))}
			</dl>
			{edit && (
				<Panel title="Change the rules" onClose={() => setEdit(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/yes/rules',
								{
									alone: edit.alone.trim() === '0' ? 0 : toCents(edit.alone),
									big: toCents(edit.big),
									twice: edit.twice.trim() === '' ? null : (toCents(edit.twice) ?? 'no'),
									hours: edit.hours,
									reason: edit.reason,
								},
								{
									preserveScroll: true,
									onStart: () => setBusy(true),
									onFinish: () => setBusy(false),
									onError: setErrors,
									onSuccess: () => {
										setEdit(null);
										setErrors({});
									},
								},
							);
						}}
					>
						{field('alone', 'Up to so many rand a day, nobody else')}
						{field('big', 'From so many rand on, the payment approver')}
						{field('twice', 'From so many rand on, two people', 'Leave it empty when one is enough.')}
						{field('hours', 'After how many hours does the next level see it?')}
						{field('reason', 'Why?')}
						{errors.work && (
							<p role="alert" className="text-lg font-semibold text-tomato-dark">
								{errors.work}
							</p>
						)}
						<Button type="submit" large icon={Check} busy={busy}>
							Send to another person
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
