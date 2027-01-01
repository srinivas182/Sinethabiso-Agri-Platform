import * as Crypto from 'expo-crypto';

export const randomHex = (bytes: number) =>
	[...Crypto.getRandomBytes(bytes)].map((byte) => byte.toString(16).padStart(2, '0')).join('');

/** In time order, so that the database of the server stays fast. */
export function newId() {
	const time = Date.now().toString(16).padStart(12, '0');
	const rest = randomHex(10);
	const variant = (8 + (Number.parseInt(rest[3] ?? '0', 16) % 4)).toString(16);
	return `${time.slice(0, 8)}-${time.slice(8)}-7${rest.slice(0, 3)}-${variant}${rest.slice(4, 7)}-${rest.slice(7, 19)}`;
}

export const hash = (text: string) => Crypto.digestStringAsync(Crypto.CryptoDigestAlgorithm.SHA256, text);
