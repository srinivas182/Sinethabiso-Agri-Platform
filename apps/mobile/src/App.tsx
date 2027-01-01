import { Andika_400Regular } from '@expo-google-fonts/andika/400Regular';
import { Andika_700Bold } from '@expo-google-fonts/andika/700Bold';
import { BricolageGrotesque_700Bold } from '@expo-google-fonts/bricolage-grotesque/700Bold';
import { useFonts } from 'expo-font';
import { StatusBar } from 'expo-status-bar';
import { useCallback, useEffect, useState } from 'react';
import { BackHandler, View } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { FarmerPage } from './screens/FarmerPage';
import { Farmers } from './screens/Farmers';
import { Home } from './screens/Home';
import { New } from './screens/New';
import { Outbox } from './screens/Outbox';
import { PinScreen, SignIn } from './screens/SignIn';
import { FieldProvider, useField } from './state';
import { c } from './ui/theme';

export type Place =
	| { name: 'home' }
	| { name: 'farmers'; ask?: boolean }
	| { name: 'farmer'; id: string; fresh?: boolean }
	| { name: 'new' }
	| { name: 'outbox' };
export type Go = (place: Place) => void;

function Screens() {
	const { phase } = useField();
	const [path, setPath] = useState<Place[]>([{ name: 'home' }]);
	const go = useCallback<Go>(
		(place) => setPath((old) => (place.name === 'home' ? [place] : [...old.slice(-8), place])),
		[],
	);
	const now = path.at(-1) ?? { name: 'home' };

	useEffect(() => {
		// The form for a new farmer listens to the back button itself.
		if (phase !== 'open' || now.name === 'new') return;
		const back = BackHandler.addEventListener('hardwareBackPress', () => {
			if (path.length < 2) return false;
			setPath(path.slice(0, -1).filter((one, n) => n === 0 || one.name !== 'new'));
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
				{now.name === 'outbox' && <Outbox go={go} />}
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
