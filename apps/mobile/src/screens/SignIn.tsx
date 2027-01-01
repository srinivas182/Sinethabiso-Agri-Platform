import { ArrowRight, Phone } from 'lucide-react-native';
import { type ReactNode, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Circle, Svg } from 'react-native-svg';
import { Offline, Refused, type SignInStep } from '@/core/api';
import { easyPin, MOST_TRIES } from '@/core/pin';
import { phoneName } from '@/platform/things';
import { useField, useStored } from '@/state';
import { Btn, Face, Field, Problem, Speaker, Thandi, Title, Txt } from '@/ui/parts';
import { c, font } from '@/ui/theme';

function Entrance({ children }: { children: ReactNode }) {
	const safe = useSafeAreaInsets();
	return (
		<KeyboardAvoidingView
			behavior={Platform.OS === 'ios' ? 'padding' : undefined}
			style={{ flex: 1, backgroundColor: c.white }}
		>
			<ScrollView
				keyboardShouldPersistTaps="handled"
				contentContainerStyle={{ paddingBottom: safe.bottom + 24 }}
			>
				<View
					style={{
						height: 176 + safe.top,
						backgroundColor: c.maize,
						overflow: 'hidden',
						alignItems: 'center',
						justifyContent: 'flex-end',
					}}
				>
					<Svg
						viewBox="0 0 400 200"
						preserveAspectRatio="xMidYMax slice"
						width="100%"
						height="100%"
						style={{ position: 'absolute' }}
					>
						{[330, 275, 220, 165, 110].map((r) => (
							<Circle key={r} cx={200} cy={290} r={r} stroke={c.spinach} strokeWidth={29} fill="none" />
						))}
					</Svg>
					<View style={{ marginBottom: -120 }}>
						<Thandi height={270} />
					</View>
				</View>
				<View style={{ padding: 22, gap: 18, width: '100%', maxWidth: 520, alignSelf: 'center' }}>
					{children}
				</View>
			</ScrollView>
		</KeyboardAvoidingView>
	);
}

export function SignIn() {
	const { api, signedIn, erased, t, store } = useField();
	const [step, setStep] = useState<'phone' | 'code' | Exclude<SignInStep, { step: 'done' }>>('phone');
	const [phone, setPhone] = useState('');
	const [shown, setShown] = useState('');
	const [demo, setDemo] = useState<string | null>(null);
	const [code, setCode] = useState('');
	const [problem, setProblem] = useState<string | null>(null);
	const [busy, setBusy] = useState(false);
	const unsent = useStored(async () => ({ name: await store.meta('owner-name'), ...(await store.counts()) }));

	const ask = async (work: () => Promise<void>) => {
		setBusy(true);
		setProblem(null);
		try {
			await work();
		} catch (error) {
			if (error instanceof Offline)
				setProblem('You need network for this one time. Go where your phone has signal.');
			else if (error instanceof Refused) setProblem(t(error.message));
			else {
				// Never a button that silently does nothing.
				setProblem('That did not work. Try again.');
				console.error(error);
			}
			setCode('');
		} finally {
			setBusy(false);
		}
	};
	const next = async (answer: SignInStep) => {
		setCode('');
		if (answer.step === 'done') await signedIn(answer);
		else setStep(answer);
	};
	const sendPhone = () =>
		ask(async () => {
			const answer = await api.askCode(phone);
			setShown(answer.phone);
			setDemo(answer.demoCode);
			setStep('code');
		});
	const sendCode = (value: string) =>
		ask(async () =>
			next(
				typeof step === 'object'
					? await api.secondStep(step.ticket, value, phoneName())
					: await api.sendCode(phone, value, phoneName()),
			),
		);
	const typed = (value: string) => {
		setCode(value);
		setProblem(null);
		// Six numbers are complete: no button needed.
		if (/^\d{6}$/.test(value.replace(/\s/g, ''))) void sendCode(value);
	};
	const second = typeof step === 'object' && step.step === 'second';
	const key =
		step === 'phone'
			? 'farmer.signin.phone'
			: typeof step === 'object' && step.step === 'who'
				? 'farmer.signin.who'
				: second
					? 'farmer.signin.second'
					: 'farmer.signin.code';

	return (
		<Entrance>
			{erased && (
				<View style={{ backgroundColor: c.tomatoSoft, borderRadius: 18, padding: 16 }}>
					<Txt w="bold" color={c.tomatoDark}>
						This phone was closed, and everything on it is erased. Call your manager if this is a mistake.
					</Txt>
				</View>
			)}
			{!!unsent?.name && unsent.waiting + unsent.problems > 0 && (
				<View style={{ backgroundColor: c.maizeSoft, borderRadius: 18, padding: 16 }}>
					<Txt w="bold">
						Work of {unsent.name} still waits on this phone. Sign in as {unsent.name} to send it. If somebody
						else signs in, it is lost.
					</Txt>
				</View>
			)}
			<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
				<View style={{ flex: 1 }}>
					<Title>{t(key)}</Title>
				</View>
				<Speaker text={t(`${key}.say`)} language="en" />
			</View>
			{step === 'phone' && (
				<>
					<Field
						label="Phone number"
						keyboardType="phone-pad"
						autoComplete="tel"
						placeholder="082 123 4567"
						value={phone}
						onChangeText={(value) => {
							setPhone(value);
							setProblem(null);
						}}
						onSubmitEditing={sendPhone}
						error={problem}
						style={{ minHeight: 76, fontSize: 28, fontFamily: font.bold }}
					/>
					<Btn icon={ArrowRight} busy={busy} onPress={sendPhone}>
						{t('farmer.signin.next')}
					</Btn>
				</>
			)}
			{(step === 'code' || second) && (
				<>
					<Txt size={20}>
						{second ? t('farmer.signin.second.say') : t('farmer.signin.sent', 'en', { phone: shown })}
					</Txt>
					{demo && !second && (
						<View style={{ backgroundColor: c.maizeSoft, borderRadius: 18, padding: 14 }}>
							<Txt>Test system without SMS. The numbers are {demo}</Txt>
						</View>
					)}
					<Field
						label={second ? 'Numbers from your app' : 'The 6 numbers'}
						value={code}
						onChangeText={typed}
						editable={!busy}
						keyboardType={second ? 'default' : 'number-pad'}
						autoCapitalize="none"
						autoComplete="one-time-code"
						textContentType="oneTimeCode"
						maxLength={second ? 11 : 7}
						error={problem}
						style={{
							minHeight: 80,
							fontSize: 34,
							letterSpacing: 8,
							textAlign: 'center',
							fontFamily: font.bold,
						}}
					/>
					{second && (
						<Btn busy={busy} onPress={() => sendCode(code)}>
							{t('farmer.signin.enter')}
						</Btn>
					)}
					<Btn
						tone="quiet"
						small
						icon={Phone}
						onPress={() => {
							setStep('phone');
							setProblem(null);
						}}
					>
						{t('farmer.signin.again')}
					</Btn>
				</>
			)}
			{typeof step === 'object' && step.step === 'who' && (
				<>
					{step.people.map((one, n) => (
						<Pressable
							key={one.id}
							accessibilityRole="button"
							accessibilityLabel={one.name}
							onPress={() => ask(async () => next(await api.chooseWho(step.ticket, one.id, phoneName())))}
							style={{
								flexDirection: 'row',
								alignItems: 'center',
								gap: 16,
								minHeight: 88,
								borderRadius: 24,
								backgroundColor: c.maizeSoft,
								paddingHorizontal: 16,
							}}
						>
							<Face face={n} size={60} />
							<Txt w="bold" size={24} style={{ flex: 1 }}>
								{one.name}
							</Txt>
							<ArrowRight size={30} color={c.soil} />
						</Pressable>
					))}
					{problem && <Problem>{problem}</Problem>}
				</>
			)}
		</Entrance>
	);
}

/** Big keys that fit a thumb in the sun. */
function Keys({ length, onKey }: { length: number; onKey: (key: string) => void }) {
	return (
		<View style={{ gap: 20 }}>
			<View
				accessibilityRole="image"
				accessibilityLabel={`${length} of 4 numbers`}
				style={{ flexDirection: 'row', justifyContent: 'center', gap: 18 }}
			>
				{[0, 1, 2, 3].map((n) => (
					<View
						key={n}
						style={{
							width: 24,
							height: 24,
							borderRadius: 12,
							borderWidth: 3,
							borderColor: c.soil,
							backgroundColor: n < length ? c.soil : 'transparent',
						}}
					/>
				))}
			</View>
			<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10, justifyContent: 'center' }}>
				{['1', '2', '3', '4', '5', '6', '7', '8', '9', '', '0', 'Back'].map((key) =>
					key === '' ? (
						<View key="empty" style={{ width: '30%', height: 70 }} />
					) : (
						<Pressable
							key={key}
							accessibilityRole="button"
							accessibilityLabel={key === 'Back' ? 'Take the last number away' : key}
							onPress={() => onKey(key)}
							style={({ pressed }) => ({
								width: '30%',
								height: 70,
								borderRadius: 22,
								alignItems: 'center',
								justifyContent: 'center',
								backgroundColor: pressed ? c.maizeSoft : key === 'Back' ? 'transparent' : c.white,
							})}
						>
							<Txt w="bold" size={key === 'Back' ? 19 : 31}>
								{key === 'Back' ? 'Delete' : key}
							</Txt>
						</Pressable>
					),
				)}
			</View>
		</View>
	);
}

export function PinScreen() {
	const safe = useSafeAreaInsets();
	const { phase, choosePin, unlock, pinLeft, signInAgain } = useField();
	const choosing = phase === 'choose-pin';
	const [pin, setPin] = useState('');
	const [first, setFirst] = useState<string | null>(null);
	const [problem, setProblem] = useState<string | null>(null);
	const over = !choosing && pinLeft === 0;

	const press = async (key: string) => {
		if (key === 'Back') return setPin(pin.slice(0, -1));
		const now = (pin + key).slice(0, 4);
		setPin(now);
		setProblem(null);
		if (now.length < 4) return;
		setPin('');
		if (!choosing) return void (await unlock(now));
		if (!first)
			return easyPin(now) ? setProblem('Everybody guesses this. Choose other numbers.') : setFirst(now);
		if (first === now) return void (await choosePin(now));
		setFirst(null);
		setProblem('They were not the same. Start again.');
	};
	return (
		<ScrollView
			style={{ backgroundColor: c.maize }}
			contentContainerStyle={{
				flexGrow: 1,
				justifyContent: 'center',
				padding: 22,
				paddingTop: safe.top + 22,
				paddingBottom: safe.bottom + 22,
			}}
		>
			<View style={{ width: '100%', maxWidth: 400, alignSelf: 'center', gap: 18 }}>
				<View style={{ gap: 6 }}>
					<Title>
						{choosing
							? first
								? 'The same 4 numbers again'
								: 'Choose 4 numbers'
							: over
								? 'Too many tries'
								: 'Your 4 numbers'}
					</Title>
					{choosing && !first && <Txt size={19}>They lock this app, also when there is no network.</Txt>}
					{over && (
						<Txt size={19}>Your work is safe on this phone. Sign in with your phone number to open it.</Txt>
					)}
				</View>
				{problem && <Problem>{problem}</Problem>}
				{!choosing && pinLeft !== null && pinLeft > 0 && (
					<Problem>{`Not right. You can try ${pinLeft} more ${pinLeft === 1 ? 'time' : 'times'}.`}</Problem>
				)}
				{!over && <Keys length={pin.length} onKey={press} />}
				{!choosing && (
					<Btn tone={over ? 'soil' : 'quiet'} small={!over} onPress={signInAgain}>
						{over ? 'Sign in' : 'I forgot them'}
					</Btn>
				)}
			</View>
		</ScrollView>
	);
}
export const pinTries = MOST_TRIES;
