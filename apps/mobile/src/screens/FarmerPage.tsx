import { Camera, CircleCheck, Pencil, Phone } from 'lucide-react-native';
import { useState } from 'react';
import { Linking, View } from 'react-native';
import type { Go } from '@/App';
import { cleanPhone } from '@/core/id-number';
import { type Farmer, purposes } from '@/core/types';
import { takePhoto } from '@/platform/things';
import { useField, useStored } from '@/state';
import { Btn, Chip, Face, Field, Head, Picture, Problem, Stepper, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { ConsentQuestion, KindChooser } from './Consent';
import { Frame, Sheet } from './Frame';
import { kindPictures, purposeNames } from './words';

function Change({ farmer, onClose }: { farmer: Farmer; onClose: () => void }) {
	const { store, sync } = useField();
	const [now, setNow] = useState({
		name: farmer.name,
		phone: farmer.phone ?? '',
		farms: farmer.farms,
		adults: farmer.adults,
		children: farmer.children,
	});
	const [problem, setProblem] = useState<Record<string, string>>({});
	const save = async () => {
		const phone = now.phone ? cleanPhone(now.phone) : null;
		if (!now.name.trim()) return setProblem({ name: 'Write the name.' });
		if (now.phone && !phone) return setProblem({ phone: 'Write it like 082 123 4567.' });
		await store.change(farmer.id, { ...now, name: now.name.trim(), phone });
		void sync();
		onClose();
	};
	return (
		<Sheet open title={`Change ${farmer.name}`} onClose={onClose}>
			<Field
				label="Name and surname"
				value={now.name}
				onChangeText={(name) => setNow({ ...now, name })}
				error={problem.name}
			/>
			<Field
				label="Phone number"
				keyboardType="phone-pad"
				value={now.phone}
				onChangeText={(phone) => setNow({ ...now, phone })}
				error={problem.phone}
			/>
			<Stepper label="Adults" value={now.adults} onChange={(adults) => setNow({ ...now, adults })} />
			<Stepper label="Children" value={now.children} onChange={(children) => setNow({ ...now, children })} />
			<KindChooser chosen={now.farms} language="en" onChange={(farms) => setNow({ ...now, farms })} />
			<Btn onPress={save}>Save</Btn>
		</Sheet>
	);
}

export function FarmerPage({ go, id, fresh }: { go: Go; id: string; fresh?: boolean }) {
	const { store, sync } = useField();
	const farmer = useStored((one) => one.farmer(id), [id]);
	const work = useStored((one) => one.work(undefined, id), [id]);
	const photo = useStored((one) => one.photoOf(id), [id]);
	const ward = useStored(
		async (one) => (await one.wards()).find((w) => w.id === farmer?.area)?.name,
		[farmer?.area],
	);
	const [open, setOpen] = useState<'ask' | 'change' | null>(null);
	const [problem, setProblem] = useState<string | null>(null);
	if (farmer === undefined) return <Frame go={go}>{null}</Frame>;
	if (farmer === null)
		return (
			<Frame go={go}>
				<View style={{ gap: 16 }}>
					<Title>This farmer is not on this phone any more</Title>
					<Btn onPress={() => go({ name: 'farmers' })}>All farmers</Btn>
				</View>
			</Frame>
		);
	const waiting = (work?.length ?? 0) > 0 || !!photo;
	const left = purposes.filter((one) => farmer.answers[one] === undefined).length;
	return (
		<Frame go={go}>
			<View style={{ gap: 18 }}>
				{fresh ? (
					<View
						style={{
							backgroundColor: c.spinach,
							borderRadius: 28,
							padding: 20,
							flexDirection: 'row',
							alignItems: 'center',
							gap: 14,
						}}
					>
						<CircleCheck size={48} color={c.white} />
						<View style={{ flex: 1 }}>
							<Title color={c.white} size={25}>
								{farmer.name} is saved
							</Title>
							<Txt color={c.white}>
								{waiting ? 'Safe on this phone. It is sent when there is network.' : 'And sent.'}
							</Txt>
						</View>
					</View>
				) : (
					<Head title={farmer.name} onBack={() => go({ name: 'farmers' })} />
				)}
				<View style={{ backgroundColor: c.maize, borderRadius: 30, padding: 20, gap: 16 }}>
					<View style={{ flexDirection: 'row', alignItems: 'center', gap: 16 }}>
						<Face face={farmer.face} photo={photo} size={88} />
						<View style={{ flex: 1, gap: 4 }}>
							<Txt w="bold" size={21}>
								{farmer.number ?? 'The number comes later'}
							</Txt>
							{ward && <Txt>{ward}</Txt>}
							{waiting && <Chip kind="wait">On this phone</Chip>}
							{farmer.photo && !photo && <Chip kind="good">Photo is sent</Chip>}
						</View>
					</View>
					{farmer.farms.length > 0 && (
						<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
							{farmer.farms.map((kind) => (
								<View key={kind} style={{ backgroundColor: c.white, borderRadius: 16, padding: 8 }}>
									<Picture name={kindPictures[kind] ?? 'spinach'} size={46} />
								</View>
							))}
						</View>
					)}
					{farmer.phone && (
						<Btn tone="soil" icon={Phone} onPress={() => void Linking.openURL(`tel:${farmer.phone}`)}>
							{farmer.phone}
						</Btn>
					)}
				</View>
				{fresh && (
					<Btn tone="maize" onPress={() => go({ name: 'new' })}>
						Add the next farmer
					</Btn>
				)}
				<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
					<Btn small tone="quiet" icon={Pencil} onPress={() => setOpen('change')}>
						Change
					</Btn>
					{farmer.answers.photo && (
						<Btn
							small
							tone="quiet"
							icon={Camera}
							onPress={async () => {
								const taken = await takePhoto();
								if (taken === 'not-allowed')
									return setProblem('The camera is closed. Allow it in the settings of your phone.');
								if (taken) await store.keepPhoto(id, taken);
								void sync();
							}}
						>
							Photo
						</Btn>
					)}
				</View>
				{problem && <Problem>{problem}</Problem>}
				<View style={{ gap: 4 }}>
					<Title size={24}>What {farmer.name.split(' ')[0] ?? 'the farmer'} said</Title>
					{purposes.map((one) => (
						<View
							key={one}
							style={{
								flexDirection: 'row',
								alignItems: 'center',
								gap: 10,
								minHeight: 58,
								borderBottomWidth: 2,
								borderColor: c.line,
							}}
						>
							<Txt style={{ flex: 1 }}>{purposeNames[one]}</Txt>
							{farmer.answers[one] === undefined ? (
								<Chip middle kind="wait">
									Not asked
								</Chip>
							) : farmer.answers[one] ? (
								<Chip middle kind="good">
									Yes
								</Chip>
							) : (
								<Chip middle kind="none">
									No
								</Chip>
							)}
						</View>
					))}
				</View>
				<Btn tone={left > 0 ? 'main' : 'quiet'} onPress={() => setOpen('ask')}>
					{left > 0 ? `Ask ${left === 1 ? 'one question' : `${left} questions`}` : 'Change an answer'}
				</Btn>
				<Txt color={c.soilSoft}>
					{[
						farmer.adults !== null && `Adults: ${farmer.adults}`,
						farmer.children !== null && `Children: ${farmer.children}`,
						farmer.idEnd && `ID ends with ${farmer.idEnd}`,
					]
						.filter(Boolean)
						.join(', ')}
				</Txt>
			</View>
			{open === 'change' && <Change farmer={farmer} onClose={() => setOpen(null)} />}
			<Sheet open={open === 'ask'} title={`Ask ${farmer.name}`} onClose={() => setOpen(null)}>
				{purposes.map((one) => (
					<ConsentQuestion
						key={one}
						purpose={one}
						language={farmer.language}
						answer={farmer.answers[one]}
						onAnswer={(answer, words) => {
							if (farmer.answers[one] !== answer) void store.answer(id, one, answer, words).then(sync);
						}}
					/>
				))}
				<Btn onPress={() => setOpen(null)}>Done</Btn>
			</Sheet>
		</Frame>
	);
}
