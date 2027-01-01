import { ArrowLeft, ArrowRight, Camera, Check, MapPin } from 'lucide-react-native';
import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, BackHandler, Pressable, View } from 'react-native';
import type { Go } from '@/App';
import { cleanId, cleanPhone } from '@/core/id-number';
import { type Farmer, type NewFarmer, purposes } from '@/core/types';
import { newId } from '@/platform/random';
import { findPlace, takePhoto } from '@/platform/things';
import { useField, useStored } from '@/state';
import { Btn, Face, Field, faceCount, Problem, Speaker, Stepper, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { ConsentQuestion, KindChooser } from './Consent';
import { FarmerRow } from './Farmers';
import { Frame, Sheet } from './Frame';

const last = 4;

export function New({ go }: { go: Go }) {
	const { store, sync, t, languages } = useField();
	const wards = useStored((one) => one.wards());
	const [step, setStep] = useState(0);
	const [data, setData] = useState<Omit<NewFarmer, 'id'> & { bornText: string }>({
		name: '',
		phone: '',
		area: '',
		id_number: '',
		farms: [],
		adults: null,
		children: null,
		born: null,
		bornText: '',
		sex: null,
		face: 0,
		language: 'en',
		latitude: null,
		longitude: null,
		answers: {},
	});
	const [problem, setProblem] = useState<Record<string, string>>({});
	const [doubles, setDoubles] = useState<Farmer[]>([]);
	const [photo, setPhoto] = useState<string | null>(null);
	const [place, setPlace] = useState<'' | 'looking' | 'found' | 'failed'>('');
	const [busy, setBusy] = useState(false);
	const [leaving, setLeaving] = useState(false);
	const looking = useRef(0);
	const set = (more: Partial<typeof data>) => {
		setData((old) => ({ ...old, ...more }));
		setProblem({});
	};
	const area = data.area || (wards?.length === 1 ? (wards[0]?.id ?? '') : '');
	const ward = wards?.find((one) => one.id === area);

	// The back button of the phone goes one step back, and never throws the work away without asking.
	useEffect(() => {
		const back = BackHandler.addEventListener('hardwareBackPress', () => {
			if (step > 0) setStep(step - 1);
			else if (data.name) setLeaving(true);
			else go({ name: 'home' });
			return true;
		});
		return () => back.remove();
	}, [step, data.name, go]);

	const first = async () => {
		const wrong: Record<string, string> = {};
		if (!data.name.trim()) wrong.name = 'Write the name.';
		if (data.phone && !cleanPhone(data.phone)) wrong.phone = 'Write it like 082 123 4567.';
		if (data.id_number && !cleanId(data.id_number))
			wrong.id_number = 'This number has a mistake. Look at the card again.';
		if (!area) wrong.area = 'Choose the ward.';
		setProblem(wrong);
		if (Object.keys(wrong).length > 0) return;
		const found = await store.doubles(data.name, data.phone ? cleanPhone(data.phone) : null);
		if (found.length > 0) setDoubles(found);
		else setStep(1);
	};
	const answered = async (purpose: (typeof purposes)[number], answer: boolean, words: string) => {
		setData((old) => ({
			...old,
			answers: { ...old.answers, [purpose]: { answer, words, at: new Date().toISOString() } },
		}));
		if (purpose === 'photo' && !answer) setPhoto(null);
		if (purpose !== 'place') return;
		const turn = ++looking.current;
		if (!answer) {
			setPlace('');
			return set({ latitude: null, longitude: null });
		}
		setPlace('looking');
		const here = await findPlace();
		// She may have said no while we were looking.
		if (turn !== looking.current) return;
		if (here) set(here);
		setPlace(here ? 'found' : 'failed');
	};
	const save = async () => {
		setBusy(true);
		const id = newId();
		const { bornText, ...rest } = data;
		const born = Number(bornText);
		await store.add(
			{
				...rest,
				id,
				area,
				name: data.name.trim().replace(/\s+/g, ' '),
				phone: data.phone ? cleanPhone(data.phone) : null,
				id_number: data.id_number ? cleanId(data.id_number) : null,
				born: born >= 1900 && born <= new Date().getFullYear() ? born : null,
			},
			photo,
		);
		void sync();
		go({ name: 'farmer', id, fresh: true });
	};
	const titles = [
		'Who is it?',
		t('farmer.farm-what', data.language),
		'At home',
		t('farmer.consent.title', data.language),
		data.answers.photo?.answer ? 'The photo' : t('farmer.face', data.language),
	];

	return (
		<Frame go={(to) => (data.name ? setLeaving(true) : go(to))} key={step}>
			<View style={{ gap: 18 }}>
				<View
					accessibilityRole="image"
					accessibilityLabel={`Step ${step + 1} of 5`}
					style={{ flexDirection: 'row', gap: 6 }}
				>
					{titles.map((title, n) => (
						<View
							key={title}
							style={{
								flex: 1,
								height: 10,
								borderRadius: 5,
								backgroundColor: n <= step ? c.spinach : c.line,
							}}
						/>
					))}
				</View>
				<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
					<View style={{ flex: 1 }}>
						<Title>{titles[step]}</Title>
					</View>
					{step === 1 && <Speaker text={t('farmer.farm-what.say', data.language)} language={data.language} />}
				</View>

				{step === 0 && (
					<>
						<Field
							label="Name and surname"
							autoCapitalize="words"
							autoCorrect={false}
							value={data.name}
							onChangeText={(name) => set({ name })}
							error={problem.name}
						/>
						<Field
							label="Phone number"
							keyboardType="phone-pad"
							value={data.phone ?? ''}
							onChangeText={(phone) => set({ phone })}
							error={problem.phone}
							help="A phone of the family is fine. No phone is fine too."
						/>
						<Field
							label="ID number, if the card is here"
							keyboardType="number-pad"
							value={data.id_number ?? ''}
							onChangeText={(id_number) => set({ id_number })}
							error={problem.id_number}
						/>
						{wards && wards.length !== 1 && (
							<View style={{ gap: 10 }}>
								<Txt w="bold">Ward</Txt>
								{wards.length === 0 && (
									<Txt>Your wards are not on this phone yet. Find network one time.</Txt>
								)}
								<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
									{wards.map((one) => (
										<Btn
											key={one.id}
											small
											on={area === one.id}
											tone={area === one.id ? 'maize' : 'quiet'}
											icon={area === one.id ? Check : undefined}
											onPress={() => set({ area: one.id })}
										>
											{one.name}
										</Btn>
									))}
								</View>
								{problem.area && <Problem>{problem.area}</Problem>}
							</View>
						)}
					</>
				)}
				{step === 1 && (
					<KindChooser chosen={data.farms} language={data.language} onChange={(farms) => set({ farms })} />
				)}
				{step === 2 && (
					<>
						<Stepper label="Adults" value={data.adults} onChange={(adults) => set({ adults })} />
						<Stepper label="Children" value={data.children} onChange={(children) => set({ children })} />
						<Txt w="bold">The farmer is a</Txt>
						<View style={{ flexDirection: 'row', gap: 12 }}>
							{(['woman', 'man'] as const).map((sex) => (
								<Btn
									key={sex}
									style={{ flex: 1 }}
									on={data.sex === sex}
									tone={data.sex === sex ? 'soil' : 'quiet'}
									onPress={() => set({ sex: data.sex === sex ? null : sex })}
								>
									{sex === 'woman' ? 'Woman' : 'Man'}
								</Btn>
							))}
						</View>
						<Field
							label="Year of birth"
							keyboardType="number-pad"
							maxLength={4}
							value={data.bornText}
							onChangeText={(bornText) => set({ bornText })}
							help="Everything on this page can stay empty."
						/>
					</>
				)}
				{step === 3 && (
					<>
						{Object.keys(languages).length > 1 && (
							<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
								{Object.entries(languages).map(([code, name]) => (
									// Another language means other words, so the questions are asked again.
									<Btn
										key={code}
										small
										on={data.language === code}
										tone={data.language === code ? 'maize' : 'quiet'}
										onPress={() =>
											data.language !== code &&
											set({ language: code, answers: {}, latitude: null, longitude: null })
										}
									>
										{name}
									</Btn>
								))}
							</View>
						)}
						<View
							style={{
								flexDirection: 'row',
								alignItems: 'center',
								gap: 12,
								backgroundColor: c.mist,
								borderRadius: 20,
								padding: 16,
							}}
						>
							<Txt w="bold" size={19} style={{ flex: 1 }}>
								{t('farmer.consent.free', data.language)}
							</Txt>
							<Speaker text={t('farmer.consent.free', data.language)} language={data.language} />
						</View>
						{purposes.map((purpose) => (
							<View key={purpose} style={{ gap: 10 }}>
								<ConsentQuestion
									purpose={purpose}
									language={data.language}
									answer={data.answers[purpose]?.answer}
									onAnswer={(answer, words) => void answered(purpose, answer, words)}
								/>
								{purpose === 'place' && place !== '' && (
									<View
										accessibilityLiveRegion="polite"
										style={{ flexDirection: 'row', gap: 10, alignItems: 'center' }}
									>
										{place === 'looking' ? (
											<ActivityIndicator accessibilityLabel="One moment" color={c.soil} />
										) : (
											<MapPin size={25} color={c.soil} />
										)}
										<Txt w="bold" style={{ flex: 1 }}>
											{
												{
													looking: 'Looking for the place. You can go on.',
													found: 'The place is found',
													failed: 'The place was not found. You can add it later.',
												}[place]
											}
										</Txt>
									</View>
								)}
							</View>
						))}
					</>
				)}
				{step === last && (
					<>
						{data.answers.photo?.answer && (
							<View style={{ alignItems: 'center', gap: 16 }}>
								{photo && <Face face={0} photo={photo} size={210} />}
								<Btn
									tone="soil"
									icon={Camera}
									style={{ alignSelf: 'stretch' }}
									onPress={async () => {
										const taken = await takePhoto();
										if (taken === 'not-allowed')
											setProblem({
												photo:
													'The camera is closed. Allow it in the settings of your phone, or choose a face.',
											});
										else if (taken) {
											setPhoto(taken);
											setProblem({});
										}
									}}
								>
									{photo ? 'Take it again' : 'Take a photo'}
								</Btn>
								{problem.photo && <Problem>{problem.photo}</Problem>}
							</View>
						)}
						{!photo && (
							<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
								{Array.from({ length: faceCount }, (_, n) => n).map((n) => (
									<Pressable
										key={n}
										accessibilityRole="radio"
										accessibilityLabel={`Face ${n + 1}`}
										aria-checked={data.face === n}
										onPress={() => set({ face: n })}
										style={{
											borderRadius: 44,
											borderWidth: 4,
											padding: 2,
											borderColor: data.face === n ? c.soil : 'transparent',
										}}
									>
										<Face face={n} size={64} />
									</Pressable>
								))}
							</View>
						)}
						<View
							style={{
								flexDirection: 'row',
								alignItems: 'center',
								gap: 12,
								backgroundColor: c.maize,
								borderRadius: 20,
								padding: 18,
							}}
						>
							<Check size={28} strokeWidth={3.2} color={c.soil} />
							<Txt w="bold" size={20} style={{ flex: 1 }}>
								{data.name} will be a farmer in {ward?.name}.
							</Txt>
						</View>
					</>
				)}
				<View style={{ flexDirection: 'row', gap: 12 }}>
					{step > 0 && (
						<Btn tone="quiet" icon={ArrowLeft} onPress={() => setStep(step - 1)}>
							Back
						</Btn>
					)}
					<Btn
						style={{ flex: 1 }}
						busy={busy}
						icon={step === last ? Check : ArrowRight}
						onPress={() => (step === 0 ? void first() : step < last ? setStep(step + 1) : void save())}
					>
						{step === last ? 'Save' : 'Next'}
					</Btn>
				</View>
			</View>
			<Sheet open={doubles.length > 0} title="Is it one of these?" onClose={() => setDoubles([])}>
				{doubles.map((one) => (
					<FarmerRow key={one.id} farmer={one} onPress={() => go({ name: 'farmer', id: one.id })} />
				))}
				<Btn
					tone="soil"
					onPress={() => {
						setDoubles([]);
						setStep(1);
					}}
				>
					No, a new farmer
				</Btn>
			</Sheet>
			<Sheet open={leaving} title="Stop here?" onClose={() => setLeaving(false)}>
				<Txt size={19}>{data.name} is not saved yet.</Txt>
				<Btn onPress={() => setLeaving(false)}>Go on</Btn>
				<Btn tone="quiet" onPress={() => go({ name: 'home' })}>
					Throw it away
				</Btn>
			</Sheet>
		</Frame>
	);
}
