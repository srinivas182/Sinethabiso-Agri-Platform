import { router } from '@inertiajs/react';
import { Check, Hand, Plus, Trash2, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { type Lot, number, shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { NurseryTabs } from '@/ui/NurseryParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

function NewSeed({
	nursery,
	crops,
	onClose,
}: {
	nursery: string;
	crops: { id: string; name: string; picture: PictureName }[];
	onClose: () => void;
}) {
	const [data, setData] = useState({
		crop: '',
		variety: '',
		supplier: '',
		number: '',
		seeds: '',
		percent: '',
		best: '',
	});
	const [errors, setErrors] = useState<Record<string, string>>({});
	const change = (more: Partial<typeof data>) => setData({ ...data, ...more });
	return (
		<Panel title="Seed came" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					router.post(`/hq/nursery/${nursery}/seed`, data, {
						preserveScroll: true,
						onSuccess: onClose,
						onError: setErrors,
					});
				}}
			>
				<fieldset>
					<legend className="mb-2 text-lg font-semibold">Seed of</legend>
					<div className="grid grid-cols-3 gap-2">
						{crops.map((one) => (
							<button
								key={one.id}
								type="button"
								aria-pressed={data.crop === one.id}
								onClick={() => change({ crop: one.id })}
								className={`flex min-h-22 flex-col items-center justify-center rounded-2xl border-3 p-1 font-semibold ${data.crop === one.id ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
							>
								<Picture name={one.picture} size={42} />
								{one.name}
							</button>
						))}
					</div>
					{errors.crop && (
						<p role="alert" className="mt-2 font-semibold text-tomato-dark">
							{errors.crop}
						</p>
					)}
				</fieldset>
				<Field
					label="Number on the packet"
					value={data.number}
					onChange={(event) => change({ number: event.target.value })}
					error={errors.number}
					help="With it we find every plant again that grew from this seed."
				/>
				<Field
					label="How many seeds?"
					inputMode="numeric"
					value={data.seeds}
					onChange={(event) => change({ seeds: event.target.value.replace(/\D/g, '') })}
					error={errors.seeds}
				/>
				<Field
					label="How many of 100 come up?"
					inputMode="numeric"
					value={data.percent}
					onChange={(event) => change({ percent: event.target.value.replace(/\D/g, '') })}
					error={errors.percent}
					help="It is on the packet as germination."
				/>
				<Field
					label="Use before"
					type="date"
					value={data.best}
					onChange={(event) => change({ best: event.target.value })}
					error={errors.best}
				/>
				<Field
					label="Variety"
					value={data.variety}
					onChange={(event) => change({ variety: event.target.value })}
				/>
				<Field
					label="Bought from"
					value={data.supplier}
					onChange={(event) => change({ supplier: event.target.value })}
				/>
				<Button type="submit" large icon={Check}>
					Put it in the store
				</Button>
			</form>
		</Panel>
	);
}

export default function Seed({
	nurseries,
	nursery,
	lots,
	crops,
	can,
}: {
	nurseries: { id: string; name: string }[];
	nursery: { id: string; name: string } | null;
	lots: (Lot & { batches: number })[];
	crops: { id: string; name: string; picture: PictureName }[];
	can: { plan: boolean; stop: boolean };
}) {
	const [adding, setAdding] = useState(false);
	const [bad, setBad] = useState<(Lot & { batches: number }) | null>(null);
	const old = lots.filter((one) => one.old).length;
	return (
		<Office
			title="Seed"
			lead={
				old > 0
					? `${old} ${old === 1 ? 'packet is' : 'packets are'} too old to sow.`
					: 'Every packet keeps its number, so we find each plant that grew from it.'
			}
		>
			<NurseryTabs at="seed" nurseries={nurseries} nursery={nursery?.id} />
			{can.plan && nursery && (
				<Button large icon={Plus} onClick={() => setAdding(true)} className="mb-6">
					Seed came
				</Button>
			)}
			{lots.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">The store is empty.</p>}
			<ul className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
				{lots.map((one) => (
					<li key={one.id} className="flex flex-col rounded-[28px] border-2 border-line p-5">
						<div className="flex items-start gap-3">
							<Picture name={one.picture} size={54} />
							<div className="min-w-0 flex-1 leading-tight">
								<h2 className="text-xl">{one.name}</h2>
								<p className="text-lg break-words">{[one.number, one.variety].filter(Boolean).join(', ')}</p>
							</div>
							{one.old ? (
								<Status kind="bad">Too old</Status>
							) : one.left === 0 ? (
								<Status kind="none">Empty</Status>
							) : null}
						</div>
						<div className="mt-4 h-5 overflow-hidden rounded-full bg-line">
							<div
								className={`h-full rounded-full ${one.old ? 'bg-tomato' : 'bg-maize'}`}
								style={{ width: `${(one.left / one.seeds) * 100}%` }}
							/>
						</div>
						<p className="mt-2 text-lg">
							<strong>{number(one.left)}</strong> of {number(one.seeds)} seeds are left
						</p>
						<p className="mb-4 leading-snug">
							{[
								one.percent && `${one.percent} of 100 come up`,
								one.best && `use before ${shortDay(one.best, true)}`,
								one.supplier,
								`${one.batches} ${one.batches === 1 ? 'batch' : 'batches'} sown`,
							]
								.filter(Boolean)
								.join(', ')}
						</p>
						<div className="mt-auto flex flex-wrap gap-2">
							{can.plan && (one.left === 0 || one.old) && (
								<Button
									tone="quiet"
									icon={Trash2}
									onClick={() =>
										router.post(`/hq/nursery/seed/${one.id}/close`, {}, { preserveScroll: true })
									}
								>
									Take away
								</Button>
							)}
							{can.stop && (
								<Button tone="quiet" icon={TriangleAlert} onClick={() => setBad(one)}>
									This seed is bad
								</Button>
							)}
						</div>
					</li>
				))}
			</ul>
			{adding && nursery && <NewSeed nursery={nursery.id} crops={crops} onClose={() => setAdding(false)} />}
			{bad && (
				<Panel title={`Is ${bad.number} bad?`} onClose={() => setBad(null)}>
					<p className="text-lg">
						{`Nobody can sow it any more. ${bad.batches === 0 ? 'Nothing grew from it yet.' : `All plants from it stop, also those that could leave already. Until now ${bad.batches} ${bad.batches === 1 ? 'batch was' : 'batches were'} sown from it.`}`}
					</p>
					<Button
						className="mt-5 w-full"
						large
						tone="danger"
						icon={Hand}
						onClick={() =>
							router.post(
								`/hq/nursery/seed/${bad.id}/close`,
								{ bad: true },
								{ preserveScroll: true, onSuccess: () => setBad(null) },
							)
						}
					>
						Yes, stop it all
					</Button>
				</Panel>
			)}
		</Office>
	);
}
