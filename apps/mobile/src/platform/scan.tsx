import { CameraView, useCameraPermissions } from 'expo-camera';
import { useEffect, useRef } from 'react';
import { Platform, View } from 'react-native';
import { cardNumber } from '@/core/weighing';
import { Btn, Txt } from '@/ui/parts';

/** The browser preview has no camera that reads codes. There people search by name. */
export const canScan = Platform.OS !== 'web';

/** Looks through the camera until it sees the code of a farmer card. */
export function ScanCard({ onFound }: { onFound: (number: string) => void }) {
	const [allowed, ask] = useCameraPermissions();
	const done = useRef(false);
	useEffect(() => {
		if (allowed && !allowed.granted && allowed.canAskAgain) void ask();
	}, [allowed, ask]);
	if (!allowed?.granted)
		return (
			<View style={{ gap: 12 }}>
				<Txt size={19}>The camera is closed. Allow it, or search by name.</Txt>
				<Btn tone="quiet" onPress={() => void ask()}>
					Allow the camera
				</Btn>
			</View>
		);
	return (
		<CameraView
			style={{ height: 320, borderRadius: 26, overflow: 'hidden' }}
			barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
			onBarcodeScanned={({ data }) => {
				const number = cardNumber(data);
				// The camera sees the same card many times in a second.
				if (!number || done.current) return;
				done.current = true;
				onFound(number);
			}}
		/>
	);
}
