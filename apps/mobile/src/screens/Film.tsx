import { useVideoPlayer, VideoView } from 'expo-video';
import { X } from 'lucide-react-native';
import { Modal, Pressable, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { c } from '@/ui/theme';

/** The whole screen for the video, because hands that speak need space. */
export function Film({ uri, onClose }: { uri: string; onClose: () => void }) {
	const safe = useSafeAreaInsets();
	const player = useVideoPlayer(uri, (one) => one.play());
	return (
		<Modal visible animationType="fade" onRequestClose={onClose}>
			<View style={{ flex: 1, backgroundColor: c.soil, paddingTop: safe.top, paddingBottom: safe.bottom }}>
				<Pressable
					accessibilityRole="button"
					accessibilityLabel="Close the video"
					onPress={onClose}
					style={{
						width: 60,
						height: 60,
						alignSelf: 'flex-end',
						alignItems: 'center',
						justifyContent: 'center',
					}}
				>
					<X size={34} color={c.white} />
				</Pressable>
				<VideoView player={player} nativeControls contentFit="contain" style={{ flex: 1, width: '100%' }} />
			</View>
		</Modal>
	);
}
