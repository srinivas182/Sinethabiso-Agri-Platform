import * as SecureStore from 'expo-secure-store';
import type { Safe } from '@/core/pin';

/** The safe of the phone itself (Keystore on Android, Keychain on iPhone). It does not go into a backup. */
const options = { keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY };

export const safe: Safe = {
	get: (key) => SecureStore.getItemAsync(key, options),
	set: (key, value) => SecureStore.setItemAsync(key, value, options),
	remove: (key) => SecureStore.deleteItemAsync(key, options),
};
