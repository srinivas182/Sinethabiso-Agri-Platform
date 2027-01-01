import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import * as Location from 'expo-location';
import * as Speech from 'expo-speech';
import { Platform, Share } from 'react-native';

/** Takes a photo, makes it small, and gives it as text. The file of the camera is not kept. */
export async function takePhoto(
	of: 'farmer' | 'plant' | 'paper' = 'farmer',
): Promise<string | null | 'not-allowed'> {
	const allowed = await ImagePicker.requestCameraPermissionsAsync();
	if (!allowed.granted) return 'not-allowed';
	const taken = await ImagePicker.launchCameraAsync({
		quality: 0.8,
		exif: false,
		cameraType: of === 'farmer' ? ImagePicker.CameraType.front : ImagePicker.CameraType.back,
	});
	const photo = taken.assets?.[0];
	if (taken.canceled || !photo) return null;
	const context = ImageManipulator.manipulate(photo.uri);
	// The small numbers of a receipt must stay readable.
	const most = of === 'paper' ? 1280 : 720;
	context.resize(photo.width > photo.height ? { width: most } : { height: most });
	const small = await (await context.renderAsync()).saveAsync({
		format: SaveFormat.JPEG,
		compress: 0.7,
		base64: true,
	});
	return small.base64 ?? null;
}

/** WhatsApp, a message or whatever this phone has. */
export async function share(message: string): Promise<void> {
	try {
		await Share.share({ message });
	} catch {
		// Closed again, or nothing to share with. The slip stays where it is.
	}
}

/** The place comes from satellites, so it also works without network. It can take a minute under a roof. */
export async function findPlace(): Promise<{ latitude: number; longitude: number } | null> {
	try {
		const allowed = await Location.requestForegroundPermissionsAsync();
		if (!allowed.granted) return null;
		const late = new Promise<null>((done) => setTimeout(() => done(null), 45_000));
		const here = await Promise.race([
			Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.High }),
			late,
		]);
		return here && { latitude: here.coords.latitude, longitude: here.coords.longitude };
	} catch {
		return null;
	}
}

/** Gives every step of a walk until the returned function is called. Null when the phone does not allow it. */
export async function walkAround(step: (corner: [number, number]) => void): Promise<(() => void) | null> {
	try {
		const allowed = await Location.requestForegroundPermissionsAsync();
		if (!allowed.granted) return null;
		const watch = await Location.watchPositionAsync(
			{ accuracy: Location.Accuracy.BestForNavigation, timeInterval: 1000, distanceInterval: 3 },
			({ coords }) => {
				// Under trees the place can jump by a whole field. Such a step is left out.
				if ((coords.accuracy ?? 0) <= 20) step([coords.latitude, coords.longitude]);
			},
		);
		return () => watch.remove();
	} catch {
		return null;
	}
}

export async function voiceFor(language: string): Promise<string | null> {
	const voices = await Speech.getAvailableVoicesAsync().catch(() => []);
	return voices.find((voice) => voice.language.toLowerCase().startsWith(language))?.identifier ?? null;
}
export const say = (text: string, language: string, voice: string, done: () => void) =>
	Speech.speak(text, { language, voice, rate: 0.9, onDone: done, onStopped: done, onError: done });
export const hush = () => void Speech.stop();

/** "samsung SM-A055F", so that somebody knows which phone was lost. */
export function phoneName() {
	const facts = (Platform.constants ?? {}) as { Brand?: string; Model?: string };
	return (
		[facts.Brand, facts.Model].filter(Boolean).join(' ') ||
		(Platform.OS === 'web' ? 'Browser preview' : Platform.OS)
	);
}
