import { fails, kinds, rand, states } from '@money';
import { Check, Eye, Hand, Pencil, Plus, TriangleAlert, X } from 'lucide-react-native';
import { useCallback, useState } from 'react';
import { Pressable, View } from 'react-native';
import type { Go } from '@/App';
import {
	bankNames,
	noMoney,
	type PayKind,
	type Payment,
	type PayWork,
	type Way,
	wrongWay,
} from '@/core/money';
import { exact } from '@/core/weighing';
import { newId } from '@/platform/random';
import { useField, useStored } from '@/state';
import { Btn, Chip, Field, Head, Picture, Problem, Title, Txt } from '@/ui/parts';
import { SignPad } from '@/ui/SignPad';
import { c } from '@/ui/theme';
import { Tile, Tiles } from './FarmParts';
import { Frame, Sheet } from './Frame';
import { GradeMark } from './Weigh';
import { shortDay } from './words';

const wayText = (one: Way) => `${one.bank ?? kinds[one.kind].name}, ends with ${one.last}`;

/** What a farmer earned and got, and where it goes. For the officer, without network too. */
export function Money({ go, id }: { go: Go; id: string }) {
	const { store, sync } = useField();
	const farmer = useStored((one) => one.farmer(id), [id]);
	const [shown, setShown] = useState(false);
	const [form, setForm] = useState(false);
	const [back, setBack] = useState<string | null>(null);
	const [open, setOpen] = useState<string | null>(null);
	if (!farmer) return <Frame go={go}>{null}</Frame>;
	const { owed, year, payments, way, next, backs } = farmer.money ?? noMoney;
	const save = (work: PayWork) => {
		setForm(false);
		setBack(null);
		void store.pay(work).then(sync);
	};
	const payment = payments.find((one) => one.number === open);
	const asks = backs.find((one) => one.id === back);
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title={`Money of ${farmer.name}`} onBack={() => go({ name: 'farmer', id })} />
				{!way && !next && (
					<View style={{ borderRadius: 28, backgroundColor: c.tomatoSoft, padding: 18, gap: 12 }}>
						<Txt w="bold" size={22}>
							Nobody knows where to send the money.
						</Txt>
						<Btn icon={Plus} onPress={() => setForm(true)}>
							Write down where
						</Btn>
					</View>
				)}
				{backs
					.filter((one) => one.state === 'asks')
					.map((one) => (
						<View
							key={one.id}
							style={{ borderRadius: 28, backgroundColor: c.beetrootSoft, padding: 18, gap: 10 }}
						>
							<Txt w="bold" size={22}>{`Pay back: ${one.what}`}</Txt>
							<Txt size={19}>{`${rand(one.cents)}. R ${one.part} of each R 100, until it is paid back.`}</Txt>
							<Btn label={`Ask for ${one.what.toLowerCase()}`} onPress={() => setBack(one.id)}>
								Ask the farmer
							</Btn>
						</View>
					))}
				{shown ? (
					<View style={{ borderRadius: 28, backgroundColor: c.maize, padding: 20, gap: 4 }}>
						<Txt size={19}>Waits for the next payment</Txt>
						<Txt w="bold" size={40}>
							{rand(owed)}
						</Txt>
						<Txt size={18}>{`Paid in one year: ${rand(year)}`}</Txt>
					</View>
				) : (
					<Btn tone="soil" icon={Eye} onPress={() => setShown(true)}>
						Show the farmer how much
					</Btn>
				)}
				{payments.length > 0 && <Title size={24}>Payments</Title>}
				{payments.map((one) => (
					<Pressable
						key={one.number}
						accessibilityRole="button"
						accessibilityLabel={`Payment of ${shortDay(one.day)}`}
						onPress={() => {
							setShown(true);
							setOpen(one.number);
						}}
						style={{
							borderRadius: 26,
							padding: 16,
							gap: 8,
							backgroundColor:
								one.state === 'failed' ? c.tomatoSoft : one.state === 'paid' ? c.spinachSoft : c.maizeSoft,
						}}
					>
						<View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
							<Picture name="money" size={54} />
							<View style={{ flex: 1 }}>
								<Txt w="bold" size={22}>
									{shown ? rand(one.net) : shortDay(one.day)}
								</Txt>
								{shown && <Txt size={18}>{shortDay(one.day)}</Txt>}
								<Chip kind={states[one.state][0]}>{states[one.state][1]}</Chip>
							</View>
						</View>
						{one.why && <Txt size={18}>{`${fails[one.why]?.name}. ${fails[one.why]?.todo}`}</Txt>}
						{one.asked?.answer && <Txt size={18}>{`${one.asked.by}: ${one.asked.answer}`}</Txt>}
					</Pressable>
				))}
				{(way || next) && (
					<View style={{ borderRadius: 28, backgroundColor: c.mist, padding: 18, gap: 12 }}>
						<Title size={22}>Where it goes</Title>
						{way && (
							<View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
								<Picture name={kinds[way.kind].picture} size={56} />
								<Txt w="bold" style={{ flex: 1 }}>
									{wayText(way)}
								</Txt>
							</View>
						)}
						{next && (
							<View style={{ borderRadius: 20, backgroundColor: c.white, padding: 14, gap: 8 }}>
								<Txt w="bold">{wayText(next)}</Txt>
								<Chip kind="wait">
									{next.state === 'asks' ? 'A second person looks' : `From ${shortDay(next.from ?? '')}`}
								</Chip>
							</View>
						)}
						<Btn tone="quiet" icon={Pencil} onPress={() => setForm(true)}>
							Change it
						</Btn>
					</View>
				)}
			</View>
			<Sheet open={form} title="Where does the money go?" onClose={() => setForm(false)}>
				{form && (
					<WayForm
						name={farmer.name}
						phone={farmer.phone}
						save={(data) => save({ kind: 'pay.way', data: { farmer: id, id: newId(), ...data } })}
					/>
				)}
			</Sheet>
			<Sheet open={asks !== undefined} title="The farmer says yes or no" onClose={() => setBack(null)}>
				{asks && (
					<Sign
						text={`${asks.what}: ${rand(asks.cents)}. We take R ${asks.part} of each R 100, until it is paid back.`}
						save={(yes, sign) => save({ kind: 'pay.say', data: { farmer: id, back: asks.id, yes, sign } })}
					/>
				)}
			</Sheet>
			<Sheet
				open={payment !== undefined}
				title={payment ? shortDay(payment.day) : ''}
				onClose={() => setOpen(null)}
			>
				{payment && (
					<Slip
						one={payment}
						ask={() =>
							save({
								kind: 'pay.question',
								data: {
									farmer: id,
									payment: payment.number,
									words: 'The farmer says that this is not right',
								},
							})
						}
					/>
				)}
			</Sheet>
		</Frame>
	);
}

/** Why it is so much: each slip with its grade and its price. */
function Slip({ one, ask }: { one: Payment; ask: () => void }) {
	return (
		<>
			{one.lines.map((it) => (
				<View key={it.slip} style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
					<Picture name={it.picture} size={50} />
					<View style={{ flex: 1 }}>
						<Txt w="bold" size={20}>
							{exact(it.net, it.unit)}
						</Txt>
						<Txt size={17}>{`${rand(it.price)} each`}</Txt>
					</View>
					<GradeMark grade={it.grade as 'A'} size={34} />
					<Txt w="bold" size={20}>
						{rand(it.cents)}
					</Txt>
				</View>
			))}
			{one.backs.map((it) => (
				<View key={it.id} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}>
					<Txt style={{ flex: 1 }}>{`Pays back: ${it.what}`}</Txt>
					<Txt w="bold">{rand(-it.cents)}</Txt>
				</View>
			))}
			<View
				style={{
					flexDirection: 'row',
					justifyContent: 'space-between',
					borderTopWidth: 3,
					borderTopColor: c.soil,
					paddingTop: 10,
				}}
			>
				<Txt w="bold" size={25}>
					Gets
				</Txt>
				<Txt w="bold" size={25}>
					{rand(one.net)}
				</Txt>
			</View>
			{one.asked ? (
				<Txt w="bold">{one.asked.answer ?? 'The finance manager answers this.'}</Txt>
			) : (
				one.state !== 'ready' && (
					<Btn tone="quiet" icon={Hand} onPress={ask}>
						This is not right
					</Btn>
				)
			)}
		</>
	);
}

function Sign({ text, save }: { text: string; save: (yes: boolean, sign: string | null) => void }) {
	const [sign, setSign] = useState('');
	const [problem, setProblem] = useState('');
	return (
		<>
			<Txt w="bold" size={21}>
				{text}
			</Txt>
			<Txt>Read it aloud. The farmer signs for a yes. A cross is fine too.</Txt>
			<SignPad
				onChange={useCallback((line: string) => {
					setSign(line);
					setProblem('');
				}, [])}
			/>
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn icon={Check} onPress={() => (sign ? save(true, sign) : setProblem('The farmer signs for a yes.'))}>
				The farmer says yes
			</Btn>
			<Btn tone="quiet" icon={X} onPress={() => save(false, null)}>
				The farmer says no
			</Btn>
		</>
	);
}

function WayForm({
	name,
	phone,
	save,
}: {
	name: string;
	phone: string | null;
	save: (data: { kind: PayKind; bank: string | null; number: string; holder: string | null }) => void;
}) {
	const [kind, setKind] = useState<PayKind>('bank');
	const [bank, setBank] = useState('');
	const [number, setNumber] = useState('');
	const [holder, setHolder] = useState(name);
	const [problem, setProblem] = useState('');
	return (
		<>
			<Tiles>
				{(Object.keys(kinds) as PayKind[]).map((one) => (
					<Tile
						key={one}
						name={kinds[one].picture}
						text={kinds[one].name}
						on={kind === one}
						onPress={() => {
							setKind(one);
							setNumber(one === 'bank' ? '' : (phone ?? ''));
							setProblem('');
						}}
					/>
				))}
			</Tiles>
			<Txt size={18}>{kinds[kind].help}</Txt>
			{kind === 'bank' && (
				<>
					<Txt w="bold">Which bank?</Txt>
					<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
						{Object.entries(bankNames).map(([key, one]) => (
							<Btn
								key={key}
								small
								on={bank === key}
								tone={bank === key ? 'soil' : 'quiet'}
								onPress={() => {
									setBank(key);
									setProblem('');
								}}
								style={{ flexGrow: 1 }}
							>
								{one}
							</Btn>
						))}
					</View>
				</>
			)}
			<Field
				label={kind === 'bank' ? 'Number of the account' : 'Phone number'}
				keyboardType="number-pad"
				autoComplete="off"
				value={number}
				onChangeText={(text) => {
					setNumber(text);
					setProblem('');
				}}
			/>
			{kind === 'bank' && (
				<Field label="Name on the bank card" autoComplete="off" value={holder} onChangeText={setHolder} />
			)}
			<View
				style={{ flexDirection: 'row', gap: 10, borderRadius: 20, backgroundColor: c.maizeSoft, padding: 14 }}
			>
				<TriangleAlert size={26} color={c.soil} />
				<Txt style={{ flex: 1 }}>Never ask for a PIN or a card. We do not need it.</Txt>
			</View>
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn
				icon={Check}
				onPress={() => {
					const wrong = wrongWay(kind, bank, number);
					if (wrong) return setProblem(wrong);
					if (kind === 'bank' && !holder.trim()) return setProblem('Write the name on the bank card.');
					save({
						kind,
						bank: kind === 'bank' ? bank : null,
						number,
						holder: kind === 'bank' ? holder.trim() : null,
					});
				}}
			>
				Save
			</Btn>
		</>
	);
}
