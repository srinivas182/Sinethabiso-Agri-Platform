import { Camera, Check } from 'lucide-react-native';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import type { Go } from '@/App';
import type { Grade as Letter, ToGrade } from '@/core/types';
import { exact } from '@/core/weighing';
import { takePhoto } from '@/platform/things';
import { useField, useStored } from '@/state';
import { Btn, Head, Picture, Problem, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Tile, Tiles } from './FarmParts';
import { Frame, Sheet } from './Frame';
import { GradeMark } from './Weigh';
import { picture, whyNot } from './words';

const grades: [Letter, string][] = [
	['A', 'Best'],
	['B', 'Good'],
	['C', 'Can be sold'],
	['refused', 'Refused'],
];

/** Food without a name. So each farmer gets the same eyes. */
export function Grade({ go }: { go: Go }) {
	const queue = useStored((one) => one.toGrade());
	const [open, setOpen] = useState<ToGrade | null>(null);
	return (
		<Frame go={go}>
			<View style={{ gap: 12 }}>
				<Head title="Quality" onBack={() => go({ name: 'home' })} />
				<Txt size={19}>
					{queue?.length === 0
						? 'Nothing waits for you.'
						: `${queue?.length ?? 0} ${queue?.length === 1 ? 'waits' : 'wait'} for a grade. You do not see whose food it is.`}
				</Txt>
				{queue?.length === 0 && (
					<View
						style={{ alignItems: 'center', backgroundColor: c.spinachSoft, borderRadius: 28, padding: 30 }}
					>
						<Picture name="star" size={110} />
					</View>
				)}
				{queue?.map((one) => (
					<Pressable
						key={one.number}
						accessibilityRole="button"
						accessibilityLabel={`${one.name}, ${exact(one.net, one.unit)}, ${one.number.slice(7)}`}
						onPress={() => setOpen(one)}
						style={{
							flexDirection: 'row',
							alignItems: 'center',
							gap: 14,
							minHeight: 116,
							borderRadius: 28,
							borderWidth: 2,
							borderColor: c.line,
							padding: 14,
						}}
					>
						<Picture name={picture(one.picture)} size={72} />
						<View style={{ flex: 1 }}>
							<Txt w="bold" size={20}>
								{one.name}
							</Txt>
							<Txt w="bold" size={25}>
								{exact(one.net, one.unit)}
							</Txt>
							<Txt size={16}>{one.point ?? 'At the farm'}</Txt>
							<Txt size={16} color={c.soilSoft}>
								{one.number.slice(7)}
							</Txt>
						</View>
					</Pressable>
				))}
			</View>
			<Sheet
				open={open !== null}
				title={open ? `${exact(open.net, open.unit)}, ${open.name.toLowerCase()}` : ''}
				onClose={() => setOpen(null)}
			>
				{open && <Form key={open.number} one={open} onDone={() => setOpen(null)} />}
			</Sheet>
		</Frame>
	);
}

function Form({ one, onDone }: { one: ToGrade; onDone: () => void }) {
	const { store, sync } = useField();
	const [grade, setGrade] = useState<Letter | null>(null);
	const [reason, setReason] = useState('');
	const [photo, setPhoto] = useState<string | null>(null);
	const [problem, setProblem] = useState('');
	const why = grade === 'C' || grade === 'refused';
	return (
		<>
			<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
				{grades.map(([key, name]) => (
					<Pressable
						key={key}
						accessibilityRole="radio"
						aria-checked={grade === key}
						accessibilityLabel={key === 'refused' ? name : `${key}, ${name}`}
						onPress={() => {
							setGrade(key);
							setProblem('');
						}}
						style={{
							flexGrow: 1,
							flexBasis: '44%',
							minHeight: 116,
							borderRadius: 26,
							borderWidth: 4,
							borderColor: grade === key ? c.spinach : c.line,
							backgroundColor: grade === key ? c.spinachSoft : c.white,
							alignItems: 'center',
							justifyContent: 'center',
							gap: 6,
						}}
					>
						<GradeMark grade={key} size={58} />
						<Txt w="bold">{name}</Txt>
					</Pressable>
				))}
			</View>
			{why && (
				<>
					<Txt w="bold" size={21}>
						Why?
					</Txt>
					<Tiles>
						{['dirty', 'rotten', 'small', 'insects', 'broken', 'other'].map((key) => (
							<Tile
								key={key}
								name={whyNot[key]?.picture ?? 'call'}
								text={whyNot[key]?.name ?? key}
								on={reason === key}
								onPress={() => {
									setReason(key);
									setProblem('');
								}}
							/>
						))}
					</Tiles>
					<Btn
						tone="soil"
						icon={photo ? Check : Camera}
						onPress={async () => {
							const taken = await takePhoto('plant');
							if (taken === 'not-allowed')
								setProblem('The camera is closed. Allow it in the settings of your phone.');
							else if (taken) {
								setPhoto(taken);
								setProblem('');
							}
						}}
					>
						{photo ? 'The photo is ready' : 'Photo of the food'}
					</Btn>
				</>
			)}
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn
				icon={Check}
				onPress={() => {
					if (!grade) return setProblem('Choose a grade.');
					if (why && !reason) return setProblem('Choose why.');
					if (grade === 'refused' && !photo) return setProblem('Take a photo, so that the farmer sees why.');
					onDone();
					void store
						.grade(
							{ kind: 'weigh.grade', data: { number: one.number, grade, reason: why ? reason : null } },
							why ? photo : null,
						)
						.then(sync);
				}}
			>
				Save
			</Btn>
		</>
	);
}
