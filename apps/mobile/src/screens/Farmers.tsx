import { Search } from 'lucide-react-native';
import { useState } from 'react';
import { FlatList, Pressable, TextInput, View } from 'react-native';
import type { Go } from '@/App';
import type { Farmer } from '@/core/types';
import { useStored } from '@/state';
import { Btn, Chip, Face, Head, Picture, Txt } from '@/ui/parts';
import { c, font } from '@/ui/theme';
import { Frame } from './Frame';
import { kindPictures } from './words';

export function FarmerRow({
	farmer,
	waiting,
	plain,
	onPress,
}: {
	farmer: Farmer;
	waiting?: boolean;
	/** Without what is still to ask, for somebody who only weighs. */
	plain?: boolean;
	onPress: () => void;
}) {
	return (
		<Pressable
			accessibilityRole="button"
			accessibilityLabel={farmer.name}
			onPress={onPress}
			style={({ pressed }) => ({
				flexDirection: 'row',
				alignItems: 'center',
				gap: 14,
				minHeight: 98,
				borderRadius: 24,
				borderWidth: 2,
				borderColor: c.line,
				backgroundColor: pressed ? c.mist : c.white,
				padding: 12,
			})}
		>
			<Face face={farmer.face} size={66} />
			<View style={{ flex: 1, gap: 4 }}>
				<Txt w="bold" size={21}>
					{farmer.name}
				</Txt>
				<View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 6 }}>
					{farmer.farms.slice(0, 4).map((kind) => (
						<Picture key={kind} name={kindPictures[kind] ?? 'spinach'} size={29} />
					))}
					{waiting ? (
						<Chip kind="wait">On this phone</Chip>
					) : (
						!plain && Object.keys(farmer.answers).length < 4 && <Chip kind="wait">Still to ask</Chip>
					)}
				</View>
			</View>
		</Pressable>
	);
}

export function Farmers({ go, ask = false }: { go: Go; ask?: boolean }) {
	const [search, setSearch] = useState('');
	const [only, setOnly] = useState(ask);
	const [limit, setLimit] = useState(40);
	const farmers = useStored((store) => store.farmers({ search, ask: only, limit }), [search, only, limit]);
	const waiting = useStored(async (store) => new Set((await store.work()).map((one) => one.farmer)));
	return (
		<Frame go={go} scroll={false}>
			<FlatList
				data={farmers ?? []}
				onEndReached={() => farmers?.length === limit && setLimit(limit + 40)}
				onEndReachedThreshold={1}
				keyExtractor={(one) => one.id}
				keyboardShouldPersistTaps="handled"
				contentContainerStyle={{ gap: 10, paddingBottom: 40 }}
				ListHeaderComponent={
					<View style={{ gap: 12, marginBottom: 4 }}>
						<Head title="Farmers" onBack={() => go({ name: 'home' })} />
						<View
							style={{
								flexDirection: 'row',
								alignItems: 'center',
								borderWidth: 2,
								borderColor: c.soilSoft,
								borderRadius: 18,
								paddingLeft: 16,
								gap: 10,
							}}
						>
							<Search size={25} color={c.soil} />
							<TextInput
								accessibilityLabel="Name, phone or number"
								placeholder="Name, phone or number"
								placeholderTextColor={c.soilSoft}
								value={search}
								onChangeText={setSearch}
								autoCorrect={false}
								style={{
									flex: 1,
									minWidth: 0,
									minHeight: 60,
									fontFamily: font.text,
									fontSize: 20,
									color: c.soil,
								}}
							/>
						</View>
						<View style={{ flexDirection: 'row', gap: 10 }}>
							<Btn small on={!only} tone={only ? 'quiet' : 'soil'} onPress={() => setOnly(false)}>
								All
							</Btn>
							<Btn small on={only} tone={only ? 'soil' : 'quiet'} onPress={() => setOnly(true)}>
								Still to ask
							</Btn>
						</View>
					</View>
				}
				ListEmptyComponent={
					farmers ? (
						<View
							style={{
								alignItems: 'center',
								gap: 12,
								backgroundColor: c.mist,
								borderRadius: 26,
								padding: 28,
							}}
						>
							<Picture name="tray" size={90} />
							<Txt w="bold" size={22} center>
								{only ? 'Everybody was asked' : 'Nobody found'}
							</Txt>
							{!only && <Txt center>Try a shorter name.</Txt>}
						</View>
					) : undefined
				}
				renderItem={({ item }) => (
					<FarmerRow
						farmer={item}
						waiting={waiting?.has(item.id)}
						onPress={() => go({ name: 'farmer', id: item.id })}
					/>
				)}
			/>
		</Frame>
	);
}
