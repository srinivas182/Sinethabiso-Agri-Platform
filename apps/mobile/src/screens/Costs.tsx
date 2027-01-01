import { costKinds, costStates, payers } from '@accounts';
import { rand } from '@money';
import { Camera, Check, Plus, TriangleAlert } from 'lucide-react-native';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import type { Go } from '@/App';
import { type CostNews, type CostWork, type Paid, toCents } from '@/core/costs';
import { newId } from '@/platform/random';
import { takePhoto } from '@/platform/things';
import { useField, useStored } from '@/state';
import { Btn, Chip, Field, Head, Picture, Problem, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Days, Tile, Tiles } from './FarmParts';
import { Frame, Sheet } from './Frame';
import { dayOf, shortDay } from './words';

/** What somebody spent for the work: a photo, a picture, an amount. Everything works without network. */
export function Costs({ go }: { go: Go }) {
	const { store, sync } = useField();
	const costs = useStored((one) => one.costs());
	const [open, setOpen] = useState(false);
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title="Costs" onBack={() => go({ name: 'home' })} />
				<Btn icon={Plus} onPress={() => setOpen(true)}>
					Write down a cost
				</Btn>
				{costs?.mine.map((one) => (
					<View
						key={one.id}
						accessible
						accessibilityLabel={`${one.what}, ${rand(one.cents)}, ${costStates[one.state][1]}`}
						style={{
							flexDirection: 'row',
							alignItems: 'center',
							gap: 14,
							borderRadius: 26,
							padding: 16,
							backgroundColor:
								one.state === 'agreed' ? c.spinachSoft : one.state === 'asks' ? c.maizeSoft : c.tomatoSoft,
						}}
					>
						<Picture name={costKinds[one.kind]?.picture ?? 'receipt'} size={58} />
						<View style={{ flex: 1, gap: 2 }}>
							<Txt w="bold" size={23}>
								{rand(one.cents)}
							</Txt>
							<Txt size={18}>{`${one.what}, ${shortDay(one.day)}`}</Txt>
							<Chip kind={costStates[one.state][0]}>{costStates[one.state][1]}</Chip>
							{one.why && <Txt size={18}>{one.why}</Txt>}
						</View>
					</View>
				))}
				{costs?.mine.length === 0 && (
					<View
						style={{ alignItems: 'center', backgroundColor: c.mist, borderRadius: 28, padding: 30, gap: 8 }}
					>
						<Picture name="receipt" size={110} />
						<Txt size={20} center>
							Take a photo of each receipt at once. Then the paper may get lost.
						</Txt>
					</View>
				)}
			</View>
			<Sheet open={open} title="A cost" onClose={() => setOpen(false)}>
				{open && costs && (
					<Form
						known={costs}
						save={(work, photo) => {
							setOpen(false);
							void store.spend(work, photo).then(sync);
						}}
					/>
				)}
			</Sheet>
		</Frame>
	);
}

function Form({ known, save }: { known: CostNews; save: (work: CostWork, photo: string | null) => void }) {
	const [photo, setPhoto] = useState<string | null>(null);
	const [none, setNone] = useState(false);
	const [kind, setKind] = useState('');
	const [what, setWhat] = useState('');
	const [amount, setAmount] = useState('');
	const [day, setDay] = useState(dayOf());
	const [area, setArea] = useState(known.areas[0]?.id ?? '');
	const [paid, setPaid] = useState<Paid>('company');
	const [problem, setProblem] = useState('');
	const change =
		<T,>(set: (value: T) => void) =>
		(value: T) => {
			set(value);
			setProblem('');
		};
	return (
		<>
			<Pressable
				accessibilityRole="button"
				accessibilityLabel={photo ? 'The photo is ready' : 'Photo of the receipt'}
				onPress={async () => {
					const taken = await takePhoto('paper');
					if (taken === 'not-allowed')
						setProblem('The camera is closed. Allow it in the settings of your phone.');
					else if (taken) change(setPhoto)(taken);
				}}
				style={{
					minHeight: 112,
					borderRadius: 28,
					backgroundColor: photo ? c.spinach : c.maize,
					alignItems: 'center',
					justifyContent: 'center',
					gap: 6,
				}}
			>
				{photo ? <Check size={42} strokeWidth={3} color={c.white} /> : <Camera size={42} color={c.soil} />}
				<Txt w="bold" size={21} color={photo ? c.white : c.soil}>
					{photo ? 'The photo is ready' : 'Photo of the receipt'}
				</Txt>
			</Pressable>
			<Field
				label="How many rand?"
				keyboardType="decimal-pad"
				value={amount}
				onChangeText={change(setAmount)}
			/>
			<Txt w="bold">What is it?</Txt>
			<Tiles>
				{Object.entries(costKinds)
					.filter(([key]) => key !== 'tax' && key !== 'bank')
					.map(([key, one]) => (
						<Tile
							key={key}
							name={one.picture}
							text={one.name}
							on={kind === key}
							onPress={() => {
								if (what === '' || what === costKinds[kind]?.name) setWhat(one.name);
								change(setKind)(key);
							}}
						/>
					))}
			</Tiles>
			<Field label="In a few words" maxLength={120} value={what} onChangeText={change(setWhat)} />
			<Days day={day} onChange={setDay} title="When?" />
			{known.areas.length > 1 && (
				<>
					<Txt w="bold">Where?</Txt>
					<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
						{known.areas.map((one) => (
							<Btn
								key={one.id}
								small
								on={area === one.id}
								tone={area === one.id ? 'soil' : 'quiet'}
								onPress={() => setArea(one.id)}
							>
								{one.name}
							</Btn>
						))}
					</View>
				</>
			)}
			<Txt w="bold">Who paid?</Txt>
			<View style={{ gap: 8 }}>
				{(Object.keys(payers) as Paid[]).map((key) => (
					<Btn
						key={key}
						small
						on={paid === key}
						tone={paid === key ? 'soil' : 'quiet'}
						onPress={() => setPaid(key)}
					>
						{payers[key]}
					</Btn>
				))}
			</View>
			{problem !== '' && <Problem>{problem}</Problem>}
			{none && (
				<View
					style={{
						flexDirection: 'row',
						gap: 10,
						borderRadius: 20,
						backgroundColor: c.tomatoSoft,
						padding: 14,
					}}
				>
					<TriangleAlert size={26} color={c.tomatoDark} />
					<Txt style={{ flex: 1 }}>
						Without a photo another person must say yes. Save again if there is no receipt.
					</Txt>
				</View>
			)}
			<Btn
				icon={Check}
				onPress={() => {
					const cents = toCents(amount);
					if (!cents) return setProblem('Write how much.');
					if (!kind) return setProblem('Choose a picture.');
					if (!what.trim()) return setProblem('Write what it was for.');
					if (!photo && !none) return setNone(true);
					save(
						{ kind: 'cost.add', data: { id: newId(), kind, what: what.trim(), cents, day, area, paid } },
						photo,
					);
				}}
			>
				Save
			</Btn>
			<Txt size={17}>{`With a photo and up to ${rand(known.alone)} a day nobody else is needed.`}</Txt>
		</>
	);
}
