import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Clock, Send, TriangleAlert, Users } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { kindNames, kindPictures } from '@/lib/farmers';
import { count, rand, when } from '@/lib/messages';
import { Button } from '@/ui/Button';
import { Choice } from '@/ui/FarmParts';
import { Field } from '@/ui/Field';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Place {
	id: string;
	name: string;
	level: string;
}
interface Props {
	area: Place;
	above: Place[];
	below: Place[];
	kinds: string[];
	topics: { key: string; name: string; picture: PictureName; texts: Record<string, string> }[];
	languages: Record<string, string>;
	most: number;
	alone: number;
	service: string | null;
	example: boolean;
}
interface Look {
	people: number;
	languages: Record<string, number>;
	no: number;
	silent: number;
	texts: Record<string, { whole: string; parts: number; dear: string[] }>;
	parts: number;
	left: number;
	price: number | null;
	two: boolean;
	goes: string;
	openNow: boolean;
}
const gap = /\[[^\]]*\]/;
const box = 'w-full rounded-xl border-2 bg-white p-4 text-lg font-normal leading-snug';

/** As it stands on the phone of a farmer. */
function PhoneView({ words, language, parts }: { words: string; language: string; parts: number }) {
	return (
		<div className="mx-auto w-full max-w-[290px] rounded-[38px] bg-soil p-3">
			<div className="min-h-80 rounded-[28px] bg-mist p-4">
				<p className="text-center text-sm font-semibold text-soil-soft">{language}</p>
				<p className="mt-4 whitespace-pre-wrap break-words rounded-3xl rounded-bl-md bg-white p-4 text-lg leading-snug shadow-sm">
					{words}
				</p>
				<p className="mt-3 text-center text-sm font-semibold text-soil-soft">
					{parts === 1 ? 'One SMS' : `${parts} SMS for each phone`}
				</p>
			</div>
		</div>
	);
}

export default function New({ area, above, below, kinds, topics, languages, most, service, example }: Props) {
	const [topic, setTopic] = useState('');
	const [farms, setFarms] = useState<string[]>([]);
	const [texts, setTexts] = useState<Record<string, string>>({ en: '' });
	const [at, setAt] = useState('');
	const [later, setLater] = useState(false);
	const [urgent, setUrgent] = useState(false);
	const [look, setLook] = useState<Look | null>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const [shown, setShown] = useState('en');
	const first = useRef<HTMLTextAreaElement>(null);
	const form = { area: area.id, topic, farms, texts, urgent, at: later && at ? at : null };
	const asked = JSON.stringify({ ...form, topic: topic || null });
	// Counted again a moment after the last key, so that the cost is always known.
	useEffect(() => {
		const stop = new AbortController();
		const timer = setTimeout(() => {
			const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
			fetch('/hq/messages/look', {
				method: 'POST',
				signal: stop.signal,
				headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
				body: asked,
			})
				.then((answer) => (answer.ok ? answer.json() : null))
				.then((found) => found && setLook(found))
				.catch(() => undefined);
		}, 350);
		return () => {
			clearTimeout(timer);
			stop.abort();
		};
	}, [asked]);
	const choose = (key: string) => {
		const ready = topics.find((one) => one.key === key)?.texts ?? {};
		const old = topics.find((one) => one.key === topic)?.texts ?? {};
		setTopic(key);
		setErrors({});
		// What somebody wrote stays. Only ready words are changed for other ready words.
		setTexts((now) =>
			Object.fromEntries(
				[...new Set([...Object.keys(now), ...Object.keys(ready)])].map((language) => [
					language,
					!now[language] || now[language] === old[language] ? (ready[language] ?? '') : now[language],
				]),
			),
		);
	};
	const missing = Object.entries(look?.languages ?? {}).filter(
		([language]) => language !== 'en' && texts[language] === undefined,
	);
	const open = texts.en?.match(gap)?.[0];
	const send = () =>
		router.post('/hq/messages', form, {
			preserveScroll: true,
			onStart: () => setBusy(true),
			onFinish: () => setBusy(false),
			onError: (found) => {
				setErrors(found);
				if (found['texts.en']) first.current?.focus();
			},
		});
	const sizes = look?.texts[shown] ?? look?.texts.en;
	const problem = errors.message ?? errors.at ?? errors.farms ?? errors.area;
	return (
		<Office title="Write a message" lead="Only farmers who said yes to messages get it, in their language.">
			<Link
				href="/hq/messages"
				className="-mt-3 mb-5 flex min-h-11 w-fit items-center gap-2 font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				All messages
			</Link>
			{example && (
				<p className="mb-5">
					<Status kind="none">Example, nothing is really sent</Status>
				</p>
			)}
			<div className="grid grid-cols-1 items-start gap-9 lg:grid-cols-[1fr_320px]">
				<div className="grid min-w-0 gap-9">
					<section>
						<h2 className="mb-3 text-2xl">What is it about?</h2>
						<div className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
							{topics.map((one) => (
								<Choice key={one.key} on={topic === one.key} onClick={() => choose(one.key)}>
									<Picture name={one.picture} size={48} />
									{one.name}
								</Choice>
							))}
						</div>
						{errors.topic && (
							<p role="alert" className="mt-2 font-semibold text-tomato-dark">
								{errors.topic}
							</p>
						)}
					</section>
					<section>
						<h2 className="mb-3 text-2xl">Who gets it?</h2>
						<div className="mb-4 rounded-3xl bg-mist p-4">
							<p className="flex flex-wrap items-center gap-x-2 text-xl">
								<Users size={24} aria-hidden="true" />
								<strong>{area.name}</strong>
								{above.length > 0 && (
									<Link
										href={`/hq/messages/new?area=${above.at(-1)?.id}`}
										className="inline-flex min-h-11 items-center text-lg font-semibold underline underline-offset-4"
									>
										Back to {above.at(-1)?.name}
									</Link>
								)}
							</p>
							{below.length > 0 && (
								<label className="mt-2 grid gap-1.5 text-lg font-semibold">
									Or only one part of it
									<select
										value=""
										onChange={(event) => router.visit(`/hq/messages/new?area=${event.target.value}`)}
										className="min-h-14 w-full min-w-0 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
									>
										<option value="">All of {area.name}</option>
										{below.map((one) => (
											<option key={one.id} value={one.id}>
												{one.name}
											</option>
										))}
									</select>
								</label>
							)}
						</div>
						<div className="flex flex-wrap gap-2.5">
							<button
								type="button"
								aria-pressed={farms.length === 0}
								onClick={() => setFarms([])}
								className={`min-h-13 rounded-xl border-3 px-5 text-lg font-semibold ${farms.length === 0 ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
							>
								Every farmer
							</button>
							{kinds.map((kind) => {
								const on = farms.includes(kind);
								return (
									<button
										key={kind}
										type="button"
										aria-pressed={on}
										onClick={() => setFarms(on ? farms.filter((one) => one !== kind) : [...farms, kind])}
										className={`flex min-h-13 items-center gap-2 rounded-xl border-3 px-3 text-lg font-semibold ${on ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
									>
										<Picture name={kindPictures[kind] ?? 'spinach'} size={30} />
										{kindNames[kind]}
									</button>
								);
							})}
						</div>
					</section>
					<section className="grid gap-5">
						<h2 className="text-2xl">The words</h2>
						{Object.keys(texts).map((language) => {
							const error = errors[`texts.${language}`];
							const size = look?.texts[language];
							return (
								<label key={language} className="grid gap-1.5 text-lg font-semibold">
									{languages[language]}
									<textarea
										ref={language === 'en' ? first : undefined}
										rows={4}
										maxLength={500}
										value={texts[language]}
										aria-invalid={error ? true : undefined}
										onFocus={() => setShown(language)}
										onChange={(event) => {
											setTexts({ ...texts, [language]: event.target.value });
											setErrors({});
										}}
										className={`${box} ${error ? 'border-tomato' : 'border-soil-soft'}`}
									/>
									{error && (
										<span role="alert" className="text-tomato-dark">
											{error}
										</span>
									)}
									{size && size.parts > most && !error && (
										<span className="text-tomato-dark">This is too long. Write it shorter.</span>
									)}
									{size && size.dear.length > 0 && (
										<span className="font-normal">
											The letters {size.dear.slice(0, 4).join(' ')} make each SMS shorter, so it costs more.
										</span>
									)}
								</label>
							);
						})}
						{open && (
							<p className="flex items-center gap-2.5 rounded-2xl bg-maize-soft p-4 text-lg font-semibold">
								<TriangleAlert size={22} aria-hidden="true" className="flex-none" />
								Write the real word in place of {open}
							</p>
						)}
						{missing.length > 0 && (
							<div className="rounded-2xl bg-mist p-4 text-lg">
								{missing.map(([language, people]) => (
									<p key={language} className="flex flex-wrap items-center gap-x-3 gap-y-1">
										{count(people, 'phone reads', 'phones read')} {languages[language]} and gets English now.
										<button
											type="button"
											onClick={() => setTexts({ ...texts, [language]: '' })}
											className="min-h-11 font-semibold underline underline-offset-4"
										>
											Write it in {languages[language]}
										</button>
									</p>
								))}
							</div>
						)}
					</section>
					<section>
						<h2 className="mb-3 text-2xl">When?</h2>
						<div className="flex flex-wrap gap-2.5">
							{(
								[
									[false, 'As soon as we may'],
									[true, 'On a day'],
								] as const
							).map(([value, name]) => (
								<button
									key={name}
									type="button"
									aria-pressed={later === value}
									onClick={() => setLater(value)}
									className={`min-h-13 rounded-xl px-5 text-lg font-semibold ${later === value ? 'bg-soil text-white' : 'bg-mist'}`}
								>
									{name}
								</button>
							))}
						</div>
						{later && (
							<div className="mt-4 max-w-sm">
								<Field
									label="Day and time"
									type="datetime-local"
									value={at}
									onChange={(event) => setAt(event.target.value)}
									error={errors.at}
								/>
							</div>
						)}
						<label className="mt-4 flex min-h-16 cursor-pointer items-center gap-3.5 rounded-2xl border-2 border-line px-4 py-3 text-lg leading-tight has-checked:border-tomato has-checked:bg-tomato-soft">
							<input
								type="checkbox"
								checked={urgent}
								onChange={(event) => setUrgent(event.target.checked)}
								className="size-7 flex-none accent-tomato"
							/>
							<span>
								<strong className="block">It cannot wait until morning</strong>A flood, a fire or a dangerous
								sickness. A second person must say yes.
							</span>
						</label>
					</section>
				</div>
				<aside aria-label="What will happen" className="grid gap-5 lg:sticky lg:top-6">
					<PhoneView
						words={sizes?.whole ?? 'Here you see what the farmer reads.'}
						language={languages[look?.texts[shown] ? shown : 'en'] ?? ''}
						parts={sizes?.parts ?? 1}
					/>
					<div className="rounded-3xl border-2 border-line p-5 text-lg" aria-live="polite">
						<p className="text-[30px] font-bold leading-tight">
							{look ? count(look.people, 'phone', 'phones') : 'One moment'}
						</p>
						{look && (
							<>
								{look.parts > 0 && (
									<p>
										{look.parts.toLocaleString('en-ZA')} SMS
										{look.price !== null && <strong>, about {rand(look.parts * look.price)}</strong>}
									</p>
								)}
								{look.no > 0 && (
									<p className="mt-1">{count(look.no, 'farmer', 'farmers')} did not say yes to messages.</p>
								)}
								{look.silent > 0 && <p>{count(look.silent, 'farmer has', 'farmers have')} no phone.</p>}
								{look.parts > look.left && (
									<p className="mt-2 font-semibold text-tomato-dark">
										Only {look.left.toLocaleString('en-ZA')} SMS are left this month.
									</p>
								)}
								<p className="mt-3 flex items-start gap-2.5">
									<Clock size={22} aria-hidden="true" className="mt-1 flex-none" />
									{new Date(look.goes).getTime() < Date.now() + 300_000
										? look.two
											? 'It goes out when that person says yes.'
											: 'It goes out now.'
										: `It goes out on ${when(look.goes)}.`}
								</p>
								{look.two && (
									<p className="mt-3 rounded-2xl bg-maize-soft p-3 font-semibold">
										A second person looks at it first.
									</p>
								)}
							</>
						)}
					</div>
					{problem && (
						<p role="alert" className="font-semibold text-tomato-dark">
							{problem}
						</p>
					)}
					{!service && (
						<p className="rounded-2xl bg-tomato-soft p-4 font-semibold text-tomato-dark">
							SMS is not connected yet. Ask the person who manages the integrations.
						</p>
					)}
					<Button large icon={Send} busy={busy} disabled={!service} onClick={send}>
						{look?.two ? 'Ask for a yes' : 'Send it'}
					</Button>
				</aside>
			</div>
		</Office>
	);
}
