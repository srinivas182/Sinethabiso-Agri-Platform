import type { PictureName } from '@art';
import { Check, ChevronRight } from 'lucide-react-native';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import type { Go } from '@/App';
import { type Right, rightProblem } from '@/core/rights';
import { newId } from '@/platform/random';
import { useField, useStored } from '@/state';
import { Btn, Field, Head, Picture, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Frame, Sheet } from './Frame';

const choices: Record<
	Right,
	{ name: string; picture: PictureName; back: string; after: string; ask?: string }
> = {
	see: {
		name: 'See everything we know',
		picture: 'lens',
		back: c.waterSoft,
		after: 'The office prints a paper in plain words. You bring it.',
	},
	correct: {
		name: 'Something is wrong',
		picture: 'unsure',
		back: c.maizeSoft,
		after: 'The ward puts it right, and the farmer hears back.',
		ask: 'What is wrong?',
	},
	stop: {
		name: 'Stop something',
		picture: 'sad',
		back: c.beetrootSoft,
		after: 'The office reads it, and the farmer hears back.',
		ask: 'What must we stop?',
	},
	erase: {
		name: 'Forget me',
		picture: 'forget',
		back: c.tomatoSoft,
		after:
			'The privacy officer answers. After a yes the farmer has a week to change this. Papers about money stay as long as the law wants.',
	},
};

/** At the farm: what does the farmer want us to do with the data? */
export function Rights({ go, id }: { go: Go; id: string }) {
	const { store, sync } = useField();
	const farmer = useStored((one) => one.farmer(id), [id]);
	const waits = useStored((one) => one.work(undefined, id), [id]);
	const [kind, setKind] = useState<Right | null>(null);
	const [words, setWords] = useState('');
	const [problem, setProblem] = useState<string | null>(null);
	const [sent, setSent] = useState<Right | null>(null);
	const asked = (one: Right) =>
		sent === one || waits?.some((work) => work.kind === 'privacy.ask' && work.data.kind === one);
	const send = () => {
		if (!kind) return;
		const wrong = rightProblem(kind, words);
		if (wrong) return setProblem(wrong);
		setSent(kind);
		setKind(null);
		void store
			.askRight({
				kind: 'privacy.ask',
				data: { id: newId(), farmer: id, kind, words: words.trim() || null },
			})
			.then(sync);
	};
	return (
		<Frame go={go} top={sent}>
			<View style={{ gap: 16 }}>
				<Head title="Privacy" onBack={() => go({ name: 'farmer', id })} />
				{sent && (
					<View
						accessibilityLiveRegion="polite"
						style={{
							flexDirection: 'row',
							alignItems: 'center',
							gap: 14,
							borderRadius: 26,
							backgroundColor: c.maize,
							padding: 18,
						}}
					>
						<Picture name="stamp" size={62} />
						<View style={{ flex: 1, gap: 2 }}>
							<Txt w="bold" size={23}>
								It is written down
							</Txt>
							<Txt size={19}>The answer comes within 30 days. It costs nothing.</Txt>
						</View>
					</View>
				)}
				<Txt size={21}>{`What does ${farmer?.name ?? 'the farmer'} want?`}</Txt>
				{(Object.keys(choices) as Right[]).map((one) => {
					const { name, picture, back } = choices[one];
					const done = asked(one);
					return (
						<Pressable
							key={one}
							accessibilityRole="button"
							accessibilityLabel={done ? `${name}. Asked` : name}
							disabled={!!done}
							onPress={() => {
								setWords('');
								setProblem(null);
								setKind(one);
							}}
							style={{
								flexDirection: 'row',
								alignItems: 'center',
								gap: 16,
								minHeight: 96,
								borderRadius: 26,
								backgroundColor: back,
								padding: 16,
							}}
						>
							<Picture name={picture} size={60} />
							<Txt w="bold" size={23} style={{ flex: 1 }}>
								{name}
							</Txt>
							{done ? (
								<Check size={30} strokeWidth={3} color={c.soil} />
							) : (
								<ChevronRight size={28} color={c.soil} />
							)}
						</Pressable>
					);
				})}
			</View>
			<Sheet open={kind !== null} title={kind ? choices[kind].name : ''} onClose={() => setKind(null)}>
				{kind && (
					<>
						<Txt size={20}>{choices[kind].after}</Txt>
						<Field
							label={choices[kind].ask ?? 'Words of the farmer. You can leave this empty'}
							maxLength={500}
							value={words}
							error={problem}
							onChangeText={(text: string) => {
								setWords(text);
								setProblem(null);
							}}
						/>
						<Btn icon={Check} onPress={send}>
							Write it down
						</Btn>
					</>
				)}
			</Sheet>
		</Frame>
	);
}
