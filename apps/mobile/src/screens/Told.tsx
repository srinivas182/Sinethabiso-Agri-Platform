import { View } from 'react-native';
import type { Go } from '@/App';
import { useStored } from '@/state';
import { Chip, Head, Picture, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Frame } from './Frame';
import { kindPictures, picture, shortDay } from './words';

const topics: Record<string, string> = {
	training: 'star',
	planting: 'seed',
	harvest: 'crate',
	seedlings: 'tray',
	animals: 'hen',
	market: 'truck',
	meeting: 'house',
	other: 'call',
};

/** A farmer asks: "What was that SMS about?" Then the officer knows it, also without network. */
export function Told({ go }: { go: Go }) {
	const told = useStored((store) => store.news('told')) ?? [];
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title="What farmers were told" onBack={() => go({ name: 'home' })} />
				<Txt>By SMS, to everybody who said yes to messages.</Txt>
				{told.map((one) => (
					<View key={one.id} style={{ gap: 10, borderRadius: 26, backgroundColor: c.mist, padding: 16 }}>
						<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
							<Picture name={picture(topics[one.topic] ?? 'call')} size={46} />
							<Txt w="bold" size={20} style={{ flex: 1 }}>
								{shortDay(one.day)}
							</Txt>
							{one.farms.map((kind) => (
								<Picture key={kind} name={kindPictures[kind] ?? 'spinach'} size={30} />
							))}
						</View>
						<Txt size={20}>{one.words}</Txt>
						{one.example && <Chip kind="wait">Example, not sent</Chip>}
					</View>
				))}
			</View>
		</Frame>
	);
}
