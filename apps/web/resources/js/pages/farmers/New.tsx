import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Camera, Check, LoaderCircle, MapPin } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ConsentQuestion } from '@/field/Consent';
import { SpeakButton } from '@/field/parts';
import { Office } from '@/layouts/Office';
import type { SmallFarmer } from '@/lib/farmers';
import type { Area } from '@/lib/roles';
import { type Pack, texts } from '@/lib/texts';
import { Button } from '@/ui/Button';
import { Face } from '@/ui/Face';
import { FaceChooser, KindChooser, Stepper } from '@/ui/FarmerParts';
import { Field } from '@/ui/Field';
import { AreaChooser } from '@/ui/RoleAndArea';
import { Status } from '@/ui/Status';

interface Props {
	starts: Area[];
	kinds: string[];
	faces: number;
	choices: Record<string, string>;
	packs: Record<string, Pack>;
}
type Answers = Partial<Record<'photo' | 'place' | 'messages' | 'share', boolean>>;
const purposes = ['photo', 'place', 'messages', 'share'] as const;
const last = 4;

export default function New({ starts, kinds, faces, choices, packs }: Props) {
	const form = useForm<{
		name: string;
		phone: string;
		id_number: string;
		area: string;
		language: string;
		farms: string[];
		adults: number | null;
		children: number | null;
		born: string;
		sex: string;
		face: number;
		answers: Answers;
		latitude: number | null;
		longitude: number | null;
		photo: File | null;
	}>({
		name: '',
		phone: '',
		id_number: '',
		area: starts.length === 1 && starts[0]?.level === 'ward' ? starts[0].id : '',
		language: 'en',
		farms: [],
		adults: null,
		children: null,
		born: '',
		sex: '',
		face: 0,
		answers: {},
		latitude: null,
		longitude: null,
		photo: null,
	});
	const { data, setData } = form;
	const [step, setStep] = useState(0);
	const [area, setArea] = useState<Area | null>(
		starts.length === 1 && starts[0]?.level === 'ward' ? starts[0] : null,
	);
	const [doubles, setDoubles] = useState<(SmallFarmer & { sameId: boolean })[] | null>(null);
	const [busy, setBusy] = useState(false);
	const [problems, setProblems] = useState<Record<string, string>>({});
	const [place, setPlace] = useState<'' | 'looking' | 'found' | 'failed'>('');
	const [preview, setPreview] = useState<string | null>(null);
	const top = useRef<HTMLHeadingElement>(null);
	const pack = packs[data.language] ?? (packs.en as Pack);
	const t = texts(pack);
	const said = { ...problems, ...(form.errors as Record<string, string>) };

	useEffect(() => {
		if (!data.photo) return setPreview(null);
		const address = URL.createObjectURL(data.photo);
		setPreview(address);
		return () => URL.revokeObjectURL(address);
	}, [data.photo]);

	const question = useRef<HTMLElement>(null);
	useEffect(() => {
		if (doubles) question.current?.scrollIntoView({ block: 'center' });
	}, [doubles]);

	const go = (next: number) => {
		setStep(next);
		setProblems({});
		setTimeout(() => {
			window.scrollTo({ top: 0 });
			top.current?.focus({ preventScroll: true });
		}, 0);
	};
	const write = (field: 'name' | 'phone' | 'id_number' | 'born', value: string) => {
		setData(field, value);
		setDoubles(null);
		setProblems({});
		form.clearErrors();
	};

	/** Looks for the same person before any other question is asked. */
	const lookForDoubles = async () => {
		const missing: Record<string, string> = {};
		if (!data.name.trim()) missing.name = 'Write the name.';
		if (!data.area) missing.area = 'Choose the ward.';
		setProblems(missing);
		if (Object.keys(missing).length > 0) return;
		setBusy(true);
		try {
			const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
			const answer = await fetch('/hq/farmers/doubles', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({
					name: data.name,
					phone: data.phone,
					id_number: data.id_number,
					area: data.area,
				}),
			});
			if (answer.status === 422) {
				const { errors } = (await answer.json()) as { errors: Record<string, string[]> };
				return setProblems(
					Object.fromEntries(Object.entries(errors).map(([key, words]) => [key, words[0] ?? ''])),
				);
			}
			if (!answer.ok) throw new Error();
			const found = (await answer.json()) as { doubles: (SmallFarmer & { sameId: boolean })[] };
			if (found.doubles.length > 0) return setDoubles(found.doubles);
			go(1);
		} catch {
			setProblems({ name: 'The answer did not arrive. Look at your network and try again.' });
		} finally {
			setBusy(false);
		}
	};
	const findPlace = () => {
		setPlace('looking');
		navigator.geolocation?.getCurrentPosition(
			({ coords }) => {
				setData((old) => ({ ...old, latitude: coords.latitude, longitude: coords.longitude }));
				setPlace('found');
			},
			() => setPlace('failed'),
			{ enableHighAccuracy: true, timeout: 20_000 },
		);
	};
	const save = () => {
		form.transform((all) => ({
			...all,
			// A file form sends words, and the server reads 1 and 0 as yes and no.
			answers: Object.fromEntries(
				Object.entries(all.answers).map(([key, yes]) => [key, yes ? '1' : '0']),
			) as unknown as Answers,
		}));
		form.post('/hq/farmers', {
			forceFormData: true,
			onError: (errors) => go(errors.name || errors.phone || errors.id_number || errors.area ? 0 : last),
		});
	};
	const ahead = () => (step === 0 ? void lookForDoubles() : step < last ? go(step + 1) : save());
	const titles = [
		'Who is it?',
		t('farmer.farm-what'),
		'At home',
		t('farmer.consent.title'),
		data.answers.photo ? 'The photo' : t('farmer.face'),
	];

	return (
		<Office title="Add a farmer">
			<div className="max-w-3xl">
				<div className="mb-6 flex gap-2" aria-hidden="true">
					{titles.map((title, n) => (
						<span key={title} className={`h-2.5 flex-1 rounded-full ${n <= step ? 'bg-main' : 'bg-line'}`} />
					))}
				</div>
				<div className="mb-5 flex items-center justify-between gap-3">
					<h2
						ref={top}
						tabIndex={-1}
						lang={step === 1 || step === 3 ? pack.language : undefined}
						className="text-[28px] outline-none"
					>
						<span className="sr-only">Step {step + 1} of 5: </span>
						{titles[step]}
					</h2>
					{step === 1 && <SpeakButton pack={pack} say="farmer.farm-what.say" />}
				</div>

				{step === 0 && (
					<div className="grid gap-6">
						<Field
							label="Name and surname"
							autoComplete="off"
							value={data.name}
							onChange={(event) => write('name', event.target.value)}
							error={said.name}
						/>
						<Field
							label="Phone number"
							type="tel"
							inputMode="tel"
							autoComplete="off"
							value={data.phone}
							onChange={(event) => write('phone', event.target.value)}
							error={said.phone}
							help="A phone of the family is fine. No phone is fine too."
						/>
						<Field
							label="ID number, if the card is here"
							inputMode="text"
							autoComplete="off"
							value={data.id_number}
							onChange={(event) => write('id_number', event.target.value)}
							error={said.id_number}
							help="It is locked away. Nobody can read it again."
						/>
						{!(starts.length === 1 && starts[0]?.level === 'ward') && (
							<div>
								<h3 className="mb-2 text-lg tracking-normal">Ward</h3>
								<AreaChooser
									starts={starts}
									smallest="ward"
									only="ward"
									chosen={area}
									onChoose={(next) => {
										setArea(next);
										setDoubles(null);
										setProblems({});
										setData('area', next?.id ?? '');
									}}
								/>
								{said.area && (
									<p role="alert" className="mt-2 font-semibold text-tomato-dark">
										{said.area}
									</p>
								)}
							</div>
						)}
						{doubles && (
							<section ref={question} role="alert" className="rounded-3xl bg-maize p-5 sm:p-6">
								<h3 className="text-2xl">Is it one of these?</h3>
								<ul className="mt-4 grid gap-2.5">
									{doubles.map((one) => (
										<li key={one.id}>
											<Link
												href={`/hq/farmers/${one.id}`}
												className="flex min-h-20 items-center gap-4 rounded-2xl bg-white p-3 hover:bg-mist"
											>
												<Face face={one.face} photo={one.photo} size={58} />
												<span className="flex-1 leading-snug">
													<span className="block text-xl font-bold">{one.name}</span>
													{one.area}
												</span>
												{one.sameId ? (
													<Status kind="bad">Same ID</Status>
												) : (
													<ArrowRight size={26} aria-hidden="true" />
												)}
											</Link>
										</li>
									))}
								</ul>
								{!doubles.some((one) => one.sameId) && (
									<Button large tone="strong" className="mt-4" onClick={() => go(1)}>
										No, this is a new farmer
									</Button>
								)}
							</section>
						)}
					</div>
				)}

				{step === 1 && (
					<div lang={pack.language}>
						<KindChooser
							kinds={kinds}
							chosen={data.farms}
							name={(kind) => t(`farmer.kind.${kind}`)}
							onChange={(farms) => setData('farms', farms)}
						/>
					</div>
				)}

				{step === 2 && (
					<div className="grid max-w-xl gap-6">
						<Stepper label="Adults" value={data.adults} onChange={(adults) => setData('adults', adults)} />
						<Stepper
							label="Children"
							value={data.children}
							onChange={(children) => setData('children', children)}
						/>
						<fieldset>
							<legend className="mb-2 text-lg font-semibold">The farmer is a</legend>
							<div className="grid grid-cols-2 gap-3">
								{[
									['woman', 'Woman'],
									['man', 'Man'],
								].map(([key, name]) => (
									<button
										key={key}
										type="button"
										aria-pressed={data.sex === key}
										onClick={() => setData('sex', data.sex === key ? '' : (key as string))}
										className={`min-h-15 rounded-2xl border-2 text-xl font-semibold ${data.sex === key ? 'border-soil bg-soil text-white' : 'border-soil-soft'}`}
									>
										{name}
									</button>
								))}
							</div>
						</fieldset>
						<Field
							label="Year of birth"
							inputMode="numeric"
							maxLength={4}
							value={data.born}
							onChange={(event) => write('born', event.target.value)}
							error={said.born}
							help="Everything on this page can stay empty."
						/>
					</div>
				)}

				{step === 3 && (
					<div className="grid gap-4">
						{Object.keys(choices).length > 1 && (
							<label className="w-fit text-lg font-semibold">
								Language of the farmer
								<select
									value={data.language}
									onChange={(event) =>
										setData((old) => ({ ...old, language: event.target.value, answers: {} }))
									}
									className="mt-1.5 block min-h-14 rounded-xl border-2 border-soil-soft bg-white px-4 font-field"
								>
									{Object.entries(choices).map(([code, name]) => (
										<option key={code} value={code}>
											{name}
										</option>
									))}
								</select>
							</label>
						)}
						<div
							lang={pack.language}
							className="flex items-center justify-between gap-3 rounded-2xl bg-mist p-4 font-field text-lg font-bold"
						>
							<p>{t('farmer.consent.free')}</p>
							<SpeakButton pack={pack} say="farmer.consent.free" />
						</div>
						<div className="grid gap-4 md:grid-cols-2">
							{purposes.map((purpose) => (
								<ConsentQuestion
									key={purpose}
									pack={pack}
									purpose={purpose}
									answer={data.answers[purpose]}
									onAnswer={(yes) => {
										setData((old) => ({
											...old,
											answers: { ...old.answers, [purpose]: yes },
											...(purpose === 'photo' && !yes ? { photo: null } : {}),
											...(purpose === 'place' && !yes ? { latitude: null, longitude: null } : {}),
										}));
										if (purpose === 'place') yes ? findPlace() : setPlace('');
									}}
								/>
							))}
						</div>
						{place && (
							<p role="status" className="flex items-center gap-3 text-lg font-semibold">
								{place === 'looking' ? (
									<LoaderCircle size={25} aria-hidden="true" className="motion-safe:animate-spin" />
								) : (
									<MapPin size={25} aria-hidden="true" />
								)}
								{
									{
										looking: 'Looking for the place',
										found: 'The place is found',
										failed: 'The place was not found. You can add it later.',
									}[place]
								}
							</p>
						)}
						<p className="text-soil-soft">
							Ask aloud, and let the farmer answer. An empty question can be asked later.
						</p>
					</div>
				)}

				{step === last && (
					<div className="grid justify-items-start gap-6">
						{data.answers.photo && (
							<>
								{preview && (
									<img
										src={preview}
										alt={`Preview of ${data.name}`}
										className="size-52 rounded-full object-cover"
									/>
								)}
								<label className="inline-flex min-h-18 cursor-pointer items-center gap-3 rounded-2xl bg-soil px-7 text-xl font-semibold text-white has-focus-visible:outline-3 has-focus-visible:outline-water has-focus-visible:outline-offset-3">
									<Camera size={30} aria-hidden="true" />
									{preview ? 'Take it again' : 'Take a photo'}
									<input
										type="file"
										accept="image/*"
										capture="user"
										className="sr-only"
										onChange={(event) => {
											setData('photo', event.target.files?.[0] ?? null);
											form.clearErrors('photo');
										}}
									/>
								</label>
								{said.photo && (
									<p role="alert" className="text-lg font-semibold text-tomato-dark">
										{said.photo}
									</p>
								)}
							</>
						)}
						{!preview && (
							<FaceChooser amount={faces} chosen={data.face} onChoose={(face) => setData('face', face)} />
						)}
						<p className="flex items-center gap-3 rounded-2xl bg-maize px-5 py-4 text-xl font-semibold">
							<Check size={26} strokeWidth={3} aria-hidden="true" className="flex-none" />
							{data.name} will be a farmer{area ? ` in ${area.name}` : ''}.
						</p>
					</div>
				)}

				{Object.keys(form.errors).length > 0 && step === last && !said.photo && (
					<p
						role="alert"
						className="mt-5 rounded-xl bg-tomato-soft px-5 py-4 text-lg font-semibold text-tomato-dark"
					>
						{Object.values(form.errors)[0]}
					</p>
				)}
				<div className="mt-7 flex gap-3">
					{step > 0 && (
						<Button large tone="quiet" icon={ArrowLeft} onClick={() => go(step - 1)}>
							Back
						</Button>
					)}
					{!(step === 0 && doubles) && (
						<Button large className="flex-1 sm:flex-none" busy={busy || form.processing} onClick={ahead}>
							{busy || form.processing ? 'One moment' : step < last ? 'Next' : 'Save'}
							{step < last && <ArrowRight size={26} aria-hidden="true" />}
						</Button>
					)}
				</div>
			</div>
		</Office>
	);
}
