import { Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Copy, Download } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
import { Button } from '@/ui/Button';
import { CodeField, Entrance } from './SignIn';

function Step({ number, title, children }: { number: number; title: string; children?: ReactNode }) {
	return (
		<li className="grid grid-cols-[44px_1fr] gap-x-4">
			<span className="grid size-11 place-items-center rounded-full bg-soil text-xl font-bold text-white">
				{number}
			</span>
			<div className="pt-2">
				<h2 className="text-xl">{title}</h2>
				{children}
			</div>
		</li>
	);
}

export default function SecondStep({
	picture,
	secret,
	spare,
}: {
	picture?: string;
	secret?: string;
	spare?: string[];
}) {
	const form = useForm({ code: '' });
	const [typed, setTyped] = useState(false);

	if (spare) {
		const file = `data:text/plain;charset=utf-8,${encodeURIComponent(`Spare codes. Each one works once.\n\n${spare.join('\n')}\n`)}`;
		return (
			<Entrance title="Keep your spare codes">
				<h1 className="text-[34px]">Done. Keep your spare codes</h1>
				<p className="mt-2 mb-5 text-xl">
					If you lose your phone, each code lets you in once. We show them only now.
				</p>
				<ul className="grid grid-cols-2 gap-2.5">
					{spare.map((code) => (
						<li key={code} className="rounded-xl bg-mist py-3 text-center text-lg font-bold tabular-nums">
							{code}
						</li>
					))}
				</ul>
				<div className="mt-5 flex flex-wrap gap-3">
					<a
						href={file}
						download="spare-codes.txt"
						className="inline-flex min-h-13 items-center gap-2.5 rounded-xl border-2 border-soil px-5 text-lg font-semibold hover:bg-mist"
					>
						<Download size={22} aria-hidden="true" />
						Save
					</a>
					<Button
						tone="quiet"
						icon={Copy}
						className="min-h-13 text-lg"
						onClick={() => navigator.clipboard?.writeText(spare.join('\n'))}
					>
						Copy
					</Button>
				</div>
				<Link
					href="/home"
					className="mt-7 flex min-h-15 items-center justify-center gap-2.5 rounded-xl bg-main text-xl font-semibold text-on-main"
				>
					I kept them
					<ArrowRight size={26} aria-hidden="true" />
				</Link>
			</Entrance>
		);
	}

	const send = (event: FormEvent) => {
		event.preventDefault();
		form.post('/second-step', { preserveScroll: true, onError: () => form.reset('code') });
	};
	return (
		<Entrance title="Set up your second step">
			<h1 className="text-[34px]">Your role needs a second step</h1>
			<p className="mt-2 mb-7 text-xl">
				You can change money, people or rules. So a stolen phone number must not be enough to get in.
			</p>
			<form onSubmit={send} noValidate>
				<ol className="grid gap-7">
					<Step number={1} title="Open an authenticator app on your phone">
						<p className="mt-1 text-lg">
							For example Google Authenticator or Microsoft Authenticator. Both are free.
						</p>
					</Step>
					<Step number={2} title="Scan this picture with the app">
						<img
							src={picture}
							alt="QR code for your authenticator app"
							width={210}
							height={210}
							className="mt-3 rounded-2xl border-2 border-line"
						/>
						<button
							type="button"
							aria-expanded={typed}
							onClick={() => setTyped(!typed)}
							className="mt-2 min-h-11 font-semibold underline underline-offset-4"
						>
							I cannot scan it
						</button>
						{typed && (
							<p className="rounded-xl bg-mist p-4 text-lg leading-relaxed font-bold break-words">{secret}</p>
						)}
					</Step>
					<Step number={3} title="Write the 6 numbers from the app">
						<div className="mt-3 -ml-15 sm:ml-0">
							<CodeField
								label="The 6 numbers from the app"
								value={form.data.code}
								onChange={(code) => form.setData('code', code)}
								error={form.errors.code}
								first={false}
							/>
						</div>
					</Step>
				</ol>
				<Button type="submit" large busy={form.processing} className="mt-6 w-full">
					{form.processing ? 'One moment' : 'Turn it on'}
				</Button>
			</form>
			<button
				type="button"
				onClick={() => router.post('/sign-out')}
				className="mt-5 min-h-11 text-lg font-semibold underline underline-offset-4"
			>
				Later. Sign me out
			</button>
		</Entrance>
	);
}
