import { Andika_400Regular } from '@expo-google-fonts/andika/400Regular';
import { Andika_700Bold } from '@expo-google-fonts/andika/700Bold';
import { BricolageGrotesque_700Bold } from '@expo-google-fonts/bricolage-grotesque/700Bold';
import { useFonts } from 'expo-font';
import { StatusBar } from 'expo-status-bar';
import { useCallback, useEffect, useState } from 'react';
import { BackHandler, View } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { Animals } from './screens/Animals';
import { Ask } from './screens/Ask';
import { Brings, BuyerStop } from './screens/Bring';
import { Costs } from './screens/Costs';
import { Farm } from './screens/Farm';
import { FarmerPage } from './screens/FarmerPage';
import { Farmers } from './screens/Farmers';
import { Grade } from './screens/Grade';
import { Home } from './screens/Home';
import { Lesson } from './screens/Lesson';
import { Money } from './screens/Money';
import { New } from './screens/New';
import { Batch, Nursery } from './screens/Nursery';
import { Outbox } from './screens/Outbox';
import { BadPlants, Plants } from './screens/Plants';
import { Rights } from './screens/Rights';
import { Round, Visit } from './screens/Round';
import { PinScreen, SignIn } from './screens/SignIn';
import { Told } from './screens/Told';
import { Lessons, Need, PlanDay, Training, TrainingDay } from './screens/Training';
import { Stop, Trips } from './screens/Trip';
import { Slip, Slips, Weigh } from './screens/Weigh';
import { Yes } from './screens/Yes';
import { FieldProvider, useField } from './state';
import { c } from './ui/theme';

export type Place =
	| { name: 'home' }
	| { name: 'farmers'; ask?: boolean }
	| { name: 'farmer'; id: string; fresh?: boolean }
	| { name: 'new' }
	| { name: 'outbox' }
	| { name: 'training' }
	| { name: 'farm'; id: string }
	| { name: 'animals'; id: string }
	| { name: 'weigh'; farmer?: string }
	| { name: 'round' }
	| { name: 'visit'; farmer: string; card?: boolean }
	| { name: 'slips' }
	| { name: 'slip'; farmer: string; number: string; fresh?: boolean }
	| { name: 'grade' }
	| { name: 'nursery' }
	| { name: 'costs' }
	| { name: 'ask' }
	| { name: 'yes' }
	| { name: 'trips' }
	| { name: 'brings' }
	| { name: 'buyer'; drive: string; id: string }
	| { name: 'stop'; trip: string; id: string }
	| { name: 'plants'; id: string }
	| { name: 'money'; id: string }
	| { name: 'rights'; id: string }
	| { name: 'bad' }
	| { name: 'batch'; id: string }
	| { name: 'told' }
	| { name: 'lessons' }
	| { name: 'lesson'; id: string; farmer?: string }
	| { name: 'need'; id: string }
	| { name: 'day'; id: string }
	| { name: 'plan'; lesson?: string };
export type Go = (place: Place) => void;

function Screens() {
	const { phase } = useField();
	const [path, setPath] = useState<Place[]>([{ name: 'home' }]);
	const go = useCallback<Go>(
		(place) => setPath((old) => (place.name === 'home' ? [place] : [...old.slice(-8), place])),
		[],
	);
	const now = path.at(-1) ?? { name: 'home' };
	const back = useCallback(() => setPath((old) => (old.length > 1 ? old.slice(0, -1) : old)), []);

	useEffect(() => {
		// The form for a new farmer and a lesson listen to the back button themselves.
		if (phase !== 'open' || now.name === 'new' || now.name === 'lesson') return;
		const back = BackHandler.addEventListener('hardwareBackPress', () => {
			if (path.length < 2) return false;
			setPath(
				path
					.slice(0, -1)
					.filter(
						(one, n) =>
							n === 0 ||
							(one.name !== 'new' && one.name !== 'plan' && one.name !== 'weigh' && one.name !== 'visit'),
					),
			);
			return true;
		});
		return () => back.remove();
	}, [path, phase, now.name]);

	if (phase === 'starting') return <View style={{ flex: 1, backgroundColor: c.maize }} />;
	if (phase === 'sign-in') return <SignIn />;
	if (phase === 'choose-pin') return <PinScreen key="choose" />;
	return (
		<View style={{ flex: 1 }}>
			{/* What somebody was writing stays there while the app is locked. */}
			<View style={{ flex: 1, display: phase === 'open' ? 'flex' : 'none' }}>
				{now.name === 'home' && <Home go={go} />}
				{now.name === 'farmers' && <Farmers key={String(now.ask)} go={go} ask={now.ask} />}
				{now.name === 'farmer' && <FarmerPage key={now.id} go={go} id={now.id} fresh={now.fresh} />}
				{now.name === 'new' && <New key={path.length} go={go} />}
				{now.name === 'farm' && <Farm key={now.id} go={go} id={now.id} />}
				{now.name === 'animals' && <Animals key={now.id} go={go} id={now.id} />}
				{now.name === 'weigh' && <Weigh key={path.length} go={go} farmer={now.farmer} />}
				{now.name === 'round' && <Round go={go} />}
				{now.name === 'visit' && <Visit key={path.length} go={go} id={now.farmer} card={now.card} />}
				{now.name === 'slips' && <Slips go={go} />}
				{now.name === 'slip' && (
					<Slip key={now.number} go={go} farmer={now.farmer} number={now.number} fresh={now.fresh} />
				)}
				{now.name === 'grade' && <Grade go={go} />}
				{now.name === 'costs' && <Costs go={go} />}
				{now.name === 'ask' && <Ask go={go} />}
				{now.name === 'yes' && <Yes go={go} />}
				{now.name === 'nursery' && <Nursery go={go} />}
				{now.name === 'brings' && <Brings go={go} />}
				{now.name === 'buyer' && <BuyerStop key={now.id} go={go} drive={now.drive} id={now.id} />}
				{now.name === 'trips' && <Trips go={go} />}
				{now.name === 'stop' && <Stop key={now.id} go={go} trip={now.trip} id={now.id} />}
				{now.name === 'plants' && <Plants key={now.id} go={go} id={now.id} />}
				{now.name === 'money' && <Money key={now.id} go={go} id={now.id} />}
				{now.name === 'rights' && <Rights key={now.id} go={go} id={now.id} />}
				{now.name === 'bad' && <BadPlants go={go} />}
				{now.name === 'batch' && <Batch key={now.id} go={go} id={now.id} />}
				{now.name === 'told' && <Told go={go} />}
				{now.name === 'outbox' && <Outbox go={go} />}
				{now.name === 'training' && <Training go={go} />}
				{now.name === 'lessons' && <Lessons go={go} />}
				{now.name === 'need' && <Need key={now.id} go={go} id={now.id} />}
				{now.name === 'day' && <TrainingDay key={now.id} go={go} id={now.id} />}
				{now.name === 'plan' && <PlanDay go={go} lesson={now.lesson} />}
				{now.name === 'lesson' && (
					<Lesson key={path.length} go={go} back={back} id={now.id} farmer={now.farmer} />
				)}
			</View>
			{phase === 'locked' && <PinScreen key="open" />}
		</View>
	);
}

export function App() {
	const [ready] = useFonts({
		Andika: Andika_400Regular,
		AndikaBold: Andika_700Bold,
		Bricolage: BricolageGrotesque_700Bold,
	});
	if (!ready) return <View style={{ flex: 1, backgroundColor: c.maize }} />;
	return (
		<SafeAreaProvider>
			<StatusBar style="auto" />
			<FieldProvider>
				<Screens />
			</FieldProvider>
		</SafeAreaProvider>
	);
}
