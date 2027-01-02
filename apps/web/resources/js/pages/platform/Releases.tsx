import { router } from '@inertiajs/react';
import { ArrowRight, Check, FileUp, KeyRound, OctagonX, Plus } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { longDay } from '@/lib/privacy';
import { ago } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Lines } from '@/ui/HelperTabs';
import { Panel } from '@/ui/Panel';
import { Status } from '@/ui/Status';

type Stage = 'ready' | 'test' | 'few' | 'all' | 'stopped';
interface Release {
	id: string;
	version: string;
	stage: Stage;
	next: 'test' | 'few' | 'all' | null;
	urgent: boolean;
	ends: string;
	notes: string[];
	by: string;
	at: string;
	signed: string[];
	trial: { on: number; back: number; wait: number; hours: number; no: string | null };
}
interface Props {
	releases: Release[];
	keys: { id: string; name: string; at: string }[];
	who: { test: number; few: number; all: number };
}
const stages = [
	['test', 'Test'],
	['few', 'A few'],
	['all', 'All'],
] as const;
const nextWords = {
	test: 'Give it to the test platform',
	few: 'Give it to a few',
	all: 'Give it to everybody',
};

/** From the test platform to everybody, one step after the other. */
export default function Releases({ releases, keys, who }: Props) {
	const [open, setOpen] = useState<'file' | 'keys' | Release | null>(null);
	const [file, setFile] = useState<File | null>(null);
	const [problem, setProblem] = useState('');
	const moving = releases.filter((one) => one.next !== null);
	const live = releases.find((one) => one.stage === 'all');
	const send = (url: string) =>
		router.post(
			url,
			{},
			{ preserveScroll: true, onError: (errors) => setProblem(Object.values(errors)[0] ?? '') },
		);
	return (
		<Office
			title="Releases"
			lead={
				releases.length === 0
					? 'No release is here yet.'
					: `${live ? `Everybody gets ${live.version}.` : 'Nobody gets a release yet.'}${moving.length ? ` ${moving.length} on the way.` : ''}`
			}
		>
			<div className="mb-7 flex flex-wrap gap-3">
				<Button
					large
					icon={FileUp}
					onClick={() => {
						setProblem('');
						setOpen('file');
					}}
				>
					Bring a signed release
				</Button>
				<Button
					large
					tone="quiet"
					icon={KeyRound}
					onClick={() => {
						setProblem('');
						setOpen('keys');
					}}
				>
					{`Who may sign (${keys.length})`}
				</Button>
			</div>
			{problem && open === null && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{problem}
				</p>
			)}
			<ul aria-label="Releases" className="grid gap-4">
				{releases.map((one) => {
					const at = one.stage === 'stopped' ? -1 : ['ready', 'test', 'few', 'all'].indexOf(one.stage);
					const no = one.stage === 'ready' || one.next === null ? null : one.trial.no;
					return (
						<li
							key={one.id}
							aria-label={one.version}
							className={`rounded-[30px] p-5 sm:p-6 ${one.stage === 'stopped' ? 'bg-mist' : one.next ? 'border-3 border-soil' : 'border-2 border-line'}`}
						>
							<div className="flex flex-wrap items-start justify-between gap-4">
								<div className="min-w-0 flex-1 basis-60 text-lg leading-snug">
									<h2 className="flex flex-wrap items-center gap-3 text-3xl">
										{one.version}
										{one.urgent && <Status kind="bad">Urgent</Status>}
										{one.stage === 'stopped' && <Status kind="none">Stopped</Status>}
									</h2>
									<ul className="mt-2">
										{one.notes.map((line) => (
											<li key={line}>{line}</li>
										))}
									</ul>
									<p className="mt-1 text-soil-soft">{`Signed by ${one.signed.join(' and ')}, ${ago(one.at)}. Good until ${longDay(one.ends)}.`}</p>
								</div>
								{one.stage !== 'stopped' && (
									<ol aria-label="Who gets it" className="flex w-full gap-1.5 sm:w-auto">
										{stages.map(([key, name], n) => (
											<li
												key={key}
												className={`grid min-w-0 flex-1 justify-items-center gap-0.5 rounded-2xl px-3 py-3 text-center text-base leading-tight sm:w-28 sm:flex-none ${at > n ? 'bg-spinach text-white' : 'bg-mist'}`}
											>
												{at > n ? (
													<Check size={24} strokeWidth={3} aria-label="Gets it" />
												) : (
													<span className="h-6 text-lg font-bold">{n + 1}</span>
												)}
												<strong>{name}</strong>
												{who[key]}
											</li>
										))}
									</ol>
								)}
							</div>
							{one.next && (
								<div className="mt-5 flex flex-wrap items-center gap-4">
									<Button
										large
										icon={ArrowRight}
										disabled={no !== null}
										onClick={() => {
											setProblem('');
											send(`/hq/releases/${one.id}/step`);
										}}
									>
										{nextWords[one.next]}
									</Button>
									<p className="min-w-0 flex-1 basis-56 text-lg leading-snug">
										{at > 0 && (
											<strong className="block">{`${one.trial.on} have it, ${one.trial.wait} wait for their night${one.trial.back ? `, ${one.trial.back} went back` : ''}.`}</strong>
										)}
										{no ??
											(at > 0 ? 'It runs well with all who have it.' : 'Nobody gets it before you press.')}
									</p>
									{at > 0 && (
										<Button
											tone="quiet"
											icon={OctagonX}
											className="min-h-13 text-lg"
											onClick={() => setOpen(one)}
										>
											Stop it
										</Button>
									)}
								</div>
							)}
						</li>
					);
				})}
			</ul>
			{open === 'file' && (
				<Panel title="A signed release" onClose={() => setOpen(null)}>
					<p className="text-xl leading-snug">
						A release is made and signed on the computer of a person. This page cannot sign. Choose the file
						release.json.
					</p>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/releases',
								{ file },
								{
									forceFormData: true,
									onSuccess: () => setOpen(null),
									onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
								},
							);
						}}
					>
						<label className="grid gap-2 text-lg font-semibold">
							File
							<input
								type="file"
								accept=".json,application/json"
								onChange={(event) => setFile(event.target.files?.[0] ?? null)}
								className="min-h-15 w-full rounded-xl border-2 border-soil-soft p-3 text-lg"
							/>
						</label>
						{problem && (
							<p role="alert" className="text-lg font-semibold text-tomato-dark">
								{problem}
							</p>
						)}
						<Button type="submit" large icon={FileUp}>
							Look at it
						</Button>
					</form>
				</Panel>
			)}
			{open === 'keys' && (
				<Panel title="Who may sign" onClose={() => setOpen(null)}>
					<Keys keys={keys} problem={problem} setProblem={setProblem} />
				</Panel>
			)}
			{open !== null && typeof open === 'object' && (
				<Panel title={`Stop ${open.version}?`} onClose={() => setOpen(null)}>
					<p className="text-xl leading-snug">
						Nobody else gets it. Who has it already keeps it until a newer version comes.
					</p>
					<Button
						large
						tone="danger"
						icon={OctagonX}
						onClick={() =>
							router.post(`/hq/releases/${open.id}/stop`, {}, { onSuccess: () => setOpen(null) })
						}
					>
						Stop it
					</Button>
				</Panel>
			)}
		</Office>
	);
}

function Keys({
	keys,
	problem,
	setProblem,
}: {
	keys: Props['keys'];
	problem: string;
	setProblem: (words: string) => void;
}) {
	const [data, setData] = useState({ id: '', name: '', pem: '' });
	return (
		<div className="grid gap-5">
			<ul aria-label="Keys" className="grid gap-2.5">
				{keys.map((one) => (
					<li key={one.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-mist p-4 text-lg">
						<KeyRound size={26} aria-hidden="true" />
						<span className="min-w-0 flex-1 basis-32">
							<strong className="block">{one.name}</strong>
							{`Since ${longDay(one.at)}`}
						</span>
						<Button
							tone="quiet"
							onClick={() =>
								router.delete(`/hq/releases/keys/${one.id}`, {
									onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
								})
							}
						>
							Take away
						</Button>
					</li>
				))}
			</ul>
			{problem && (
				<p role="alert" className="text-lg font-semibold text-tomato-dark">
					{problem}
				</p>
			)}
			<form
				className="grid gap-4"
				onSubmit={(event) => {
					event.preventDefault();
					setProblem('');
					router.post('/hq/releases/keys', data, {
						onSuccess: () => setData({ id: '', name: '', pem: '' }),
						onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
					});
				}}
			>
				<h3 className="text-xl">Add a person</h3>
				<Field
					label="Name"
					value={data.name}
					onChange={(event) => setData({ ...data, name: event.target.value })}
				/>
				<Field
					label="Short name"
					value={data.id}
					onChange={(event) => setData({ ...data, id: event.target.value.toLowerCase() })}
					help="Small letters, the same as when signing."
				/>
				<Lines
					label="Public key"
					most={400}
					value={data.pem}
					onChange={(pem) => setData({ ...data, pem })}
					help="Never the secret one. Servers that run already learn it with the next release."
				/>
				<Button type="submit" large icon={Plus}>
					Add
				</Button>
			</form>
		</div>
	);
}
