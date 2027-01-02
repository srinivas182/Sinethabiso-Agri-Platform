import { rand } from '@money';
import { Check, Eye, TriangleAlert, WifiOff, X } from 'lucide-react-native';
import { useCallback, useState } from 'react';
import { Image, View } from 'react-native';
import type { Go } from '@/App';
import type { YesCard } from '@/core/yes';
import { useField, useStored } from '@/state';
import { Btn, Field, Head, Picture, Problem, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Frame, Sheet } from './Frame';

/** What waits for a yes, one card after the other. Whoever says yes has seen the photo first. */
export function Yes({ go }: { go: Go }) {
	const { store, sync, api } = useField();
	const cards = useStored((one) => one.yeses());
	const [no, setNo] = useState<YesCard | null>(null);
	const [photos, setPhotos] = useState<Record<string, string | 'wait' | 'none'>>({});
	const look = useCallback(
		async (one: YesCard) => {
			setPhotos((old) => ({ ...old, [one.id]: 'wait' }));
			const image = await api.yesPhoto(one.kind, one.id).catch(() => null);
			setPhotos((old) => ({ ...old, [one.id]: image?.image ?? 'none' }));
		},
		[api],
	);
	const say = (one: YesCard, yes: boolean, why: string | null) => {
		setNo(null);
		void store
			.sayYes({ kind: 'yes.say', data: { kind: one.kind, id: one.id, yes, why, title: one.title } })
			.then(sync);
	};
	return (
		<Frame go={go}>
			<View style={{ gap: 16 }}>
				<Head title="Waits for you" onBack={() => go({ name: 'home' })} />
				{cards?.length === 0 && (
					<View
						style={{
							alignItems: 'center',
							backgroundColor: c.spinachSoft,
							borderRadius: 28,
							padding: 30,
							gap: 8,
						}}
					>
						<Picture name="glad" size={110} />
						<Txt size={21} center>
							Nothing waits for you. Well done.
						</Txt>
					</View>
				)}
				{cards?.map((one) => {
					const photo = photos[one.id];
					const seen = !one.photo || (photo !== undefined && photo !== 'wait' && photo !== 'none');
					return (
						<View
							key={one.kind + one.id}
							style={{ backgroundColor: c.maizeSoft, borderRadius: 28, overflow: 'hidden' }}
						>
							{one.warn !== null && (
								<View
									style={{
										flexDirection: 'row',
										alignItems: 'center',
										gap: 10,
										backgroundColor: c.tomatoSoft,
										padding: 14,
									}}
								>
									<TriangleAlert size={26} color={c.tomatoDark} />
									<Txt w="bold" size={18} style={{ flex: 1 }}>
										{one.warn}
									</Txt>
								</View>
							)}
							{one.photo && seen && (
								<Image
									source={{ uri: `data:image/jpeg;base64,${photo}` }}
									accessibilityLabel={`The photo for ${one.title}`}
									resizeMode="contain"
									style={{ width: '100%', height: 300, backgroundColor: c.white }}
								/>
							)}
							<View style={{ padding: 18, gap: 12 }}>
								<View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
									<Picture name={one.picture} size={60} />
									<View style={{ flex: 1, gap: 2 }}>
										<Txt w="bold" size={22}>
											{one.title}
										</Txt>
										{!!one.cents && (
											<Txt w="bold" size={25}>
												{rand(one.cents)}
											</Txt>
										)}
										<Txt size={18}>{one.text}</Txt>
									</View>
								</View>
								{one.good !== null && <Txt size={19}>{one.good}</Txt>}
								{photo === 'none' && (
									<View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
										<WifiOff size={24} color={c.soil} />
										<Txt size={18} style={{ flex: 1 }}>
											The photo needs network. Look again later.
										</Txt>
									</View>
								)}
								{seen ? (
									<Btn icon={Check} label={`Yes to ${one.title}`} onPress={() => say(one, true, null)}>
										Yes
									</Btn>
								) : (
									<Btn icon={Eye} label={`Look at the photo for ${one.title}`} onPress={() => void look(one)}>
										{photo === 'wait' ? 'One moment' : 'Look at the photo'}
									</Btn>
								)}
								<Btn icon={X} tone="quiet" label={`No to ${one.title}`} onPress={() => setNo(one)}>
									No
								</Btn>
							</View>
						</View>
					);
				})}
			</View>
			<Sheet open={no !== null} title="Why not?" onClose={() => setNo(null)}>
				{no && <Why title={no.title} say={(why) => say(no, false, why)} />}
			</Sheet>
		</Frame>
	);
}

function Why({ title, say }: { title: string; say: (why: string) => void }) {
	const [why, setWhy] = useState('');
	const [problem, setProblem] = useState(false);
	return (
		<>
			<Txt size={20}>{title}</Txt>
			<Field
				label="In a few words"
				maxLength={200}
				value={why}
				onChangeText={(text: string) => {
					setWhy(text);
					setProblem(false);
				}}
			/>
			{problem && <Problem>Write why not. The person who asked reads it.</Problem>}
			<Btn icon={X} tone="danger" onPress={() => (why.trim() ? say(why.trim()) : setProblem(true))}>
				Say no
			</Btn>
		</>
	);
}
