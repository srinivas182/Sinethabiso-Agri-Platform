import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, ChevronRight, Phone, Search, Square, Volume2 } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { useReader } from '@/lib/voice';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Lines } from '@/ui/HelperTabs';
import { Logo } from '@/ui/Logo';
import { Picture } from '@/ui/Picture';

interface Props {
	topics: {
		key: string;
		title: string;
		picture: PictureName;
		words: string;
		steps: { picture: PictureName; text: string }[];
	}[];
	about: { key: string; name: string; picture: PictureName }[];
	who: { name: string; phone: string | null } | null;
	sent: string | null;
	open: string | null;
}

/** Help without signing in: a picture, three steps, and a person who calls back. */
export default function Help({ topics, about, who, sent, open }: Props) {
	const [at, setAt] = useState<string | null>(null);
	const [words, setWords] = useState('');
	const [call, setCall] = useState(open !== null);
	const [data, setData] = useState({
		name: who?.name ?? '',
		phone: who?.phone ?? '',
		about: open ?? '',
		words: '',
	});
	const [errors, setErrors] = useState<Record<string, string>>({});
	const reader = useReader('en');
	const topic = topics.find((one) => one.key === at);
	const asked = words.toLowerCase().split(/\s+/).filter(Boolean);
	const shown = topics.filter((one) =>
		asked.every((word) => `${one.title} ${one.words}`.toLowerCase().includes(word)),
	);
	const close = () => {
		reader.stop();
		setAt(null);
		setCall(false);
	};
	const back = topic || call ? close : null;
	return (
		<main className="min-h-dvh pb-14 font-field text-soil">
			<Head title="Help" />
			<header className="bg-spinach px-4 py-5 text-white">
				<div className="mx-auto flex max-w-3xl items-center gap-2">
					{back ? (
						<button
							type="button"
							onClick={back}
							aria-label="Back"
							className="grid size-14 flex-none place-items-center rounded-full"
						>
							<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
						</button>
					) : (
						<Link
							href={who ? '/home' : '/sign-in'}
							aria-label="Back"
							className="grid size-14 flex-none place-items-center rounded-full"
						>
							<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
						</Link>
					)}
					<h1 className="min-w-0 flex-1 text-[30px] leading-tight tracking-normal">
						{topic ? topic.title : call ? 'We call you' : 'How can we help?'}
					</h1>
					<span className="hidden sm:block">
						<Logo look="white" />
					</span>
				</div>
			</header>
			<div className="mx-auto max-w-3xl p-5">
				{sent && !call && !topic && (
					<div
						role="status"
						className="mb-6 flex flex-wrap items-center gap-4 rounded-[30px] bg-maize p-5 text-[21px] leading-snug"
					>
						<Picture name="call" size={76} />
						<p className="min-w-0 flex-1 basis-44">
							<strong className="block text-[25px]">We call you.</strong>
							{`Your number is ${sent}. We never ask for your PIN or for the six numbers.`}
						</p>
					</div>
				)}
				{topic ? (
					<>
						<ol className="grid gap-4">
							{topic.steps.map((step, n) => (
								<li
									key={step.text}
									className={`flex items-center gap-4 rounded-[30px] p-4 text-[22px] sm:gap-5 sm:p-5 sm:text-[23px] leading-snug font-bold ${['bg-maize', 'bg-spinach-soft', 'bg-water-soft'][n % 3]} ${reader.reading === String(n) ? 'outline-5 outline-beetroot' : ''}`}
								>
									<Picture name={step.picture} size={66} />
									<span className="min-w-0 flex-1">{step.text}</span>
								</li>
							))}
						</ol>
						{reader.can([{ id: 'x' }]) && (
							<button
								type="button"
								onClick={() =>
									reader.reading
										? reader.stop()
										: reader.read(topic.steps.map((step, n) => ({ id: String(n), text: step.text })))
								}
								className="mt-5 flex min-h-18 w-full items-center justify-center gap-3 rounded-3xl bg-soil text-[23px] font-bold text-white"
							>
								{reader.reading ? (
									<Square size={28} aria-hidden="true" />
								) : (
									<Volume2 size={32} aria-hidden="true" />
								)}
								{reader.reading ? 'Stop' : 'Listen'}
							</button>
						)}
						<button
							type="button"
							onClick={() => {
								reader.stop();
								setAt(null);
								setCall(true);
							}}
							className="mt-3.5 flex min-h-18 w-full items-center justify-center gap-3 rounded-3xl bg-beetroot text-[23px] font-bold text-white"
						>
							<Phone size={30} aria-hidden="true" />
							Please call me
						</button>
					</>
				) : call ? (
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post('/help', data, { onSuccess: () => setCall(false), onError: setErrors });
						}}
					>
						<fieldset>
							<legend className="mb-3 text-[22px] font-bold">What is it about?</legend>
							<div className="grid grid-cols-1 gap-3 min-[400px]:grid-cols-2">
								{about.map((one) => (
									<button
										key={one.key}
										type="button"
										aria-pressed={data.about === one.key}
										onClick={() => setData({ ...data, about: one.key })}
										className={`flex min-h-20 items-center gap-3.5 rounded-[24px] px-4 py-2 text-left text-[20px] leading-tight font-bold ${data.about === one.key ? 'bg-soil text-white' : 'bg-mist'}`}
									>
										<span className="grid size-14 flex-none place-items-center rounded-full bg-white">
											<Picture name={one.picture} size={42} />
										</span>
										{one.name}
									</button>
								))}
							</div>
							{errors.about && (
								<p role="alert" className="mt-2 text-lg font-bold text-tomato-dark">
									{errors.about}
								</p>
							)}
						</fieldset>
						<Field
							label="Your name"
							value={data.name}
							onChange={(event) => setData({ ...data, name: event.target.value })}
							error={errors.name}
							autoComplete="name"
						/>
						<Field
							label="Your phone number"
							inputMode="tel"
							autoComplete="tel"
							value={data.phone}
							onChange={(event) => setData({ ...data, phone: event.target.value })}
							error={errors.phone}
						/>
						<Lines
							label="What happened? You can leave this empty"
							most={500}
							value={data.words}
							onChange={(text) => setData({ ...data, words: text })}
							error={errors.words}
						/>
						<Button type="submit" large icon={Phone} className="min-h-18 text-2xl">
							Please call me
						</Button>
					</form>
				) : (
					<>
						<label className="relative block">
							<span className="sr-only">Look for help</span>
							<Search
								size={28}
								aria-hidden="true"
								className="pointer-events-none absolute top-1/2 left-5 -translate-y-1/2"
							/>
							<input
								value={words}
								onChange={(event) => setWords(event.target.value)}
								placeholder="money, phone, slip"
								className="min-h-17 w-full rounded-3xl border-3 border-soil pr-4 pl-15 text-[22px] placeholder:text-soil-soft"
							/>
						</label>
						<ul aria-label="Help" className="mt-5 grid grid-cols-1 gap-3.5 sm:grid-cols-2">
							{shown.map((one) => (
								<li key={one.key}>
									<button
										type="button"
										onClick={() => setAt(one.key)}
										className="flex h-full min-h-24 w-full items-center gap-4 rounded-[28px] bg-maize-soft p-4 text-left text-[22px] leading-tight font-bold active:scale-[.98]"
									>
										<Picture name={one.picture} size={62} />
										<span className="min-w-0 flex-1">{one.title}</span>
										<ChevronRight size={28} className="flex-none" aria-hidden="true" />
									</button>
								</li>
							))}
						</ul>
						{shown.length === 0 && (
							<p className="mt-5 text-[22px] font-bold">I found nothing. A person can help you.</p>
						)}
						<button
							type="button"
							onClick={() => setCall(true)}
							className="mt-6 flex min-h-20 w-full items-center justify-center gap-3 rounded-3xl bg-beetroot text-[24px] font-bold text-white"
						>
							<Phone size={32} aria-hidden="true" />
							Please call me
						</button>
					</>
				)}
			</div>
		</main>
	);
}
