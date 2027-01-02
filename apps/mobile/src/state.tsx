import { addNetworkStateListener, getNetworkStateAsync } from 'expo-network';
import {
	createContext,
	type ReactNode,
	useCallback,
	useContext,
	useEffect,
	useMemo,
	useRef,
	useState,
} from 'react';
import { AppState, Text, View } from 'react-native';
import english from '../../web/texts/en/farmer.json';
import { Api, type SignInStep } from './core/api';
import { Pin } from './core/pin';
import { Store } from './core/store';
import { Sync, type SyncState } from './core/sync';
import { address } from './platform/address';
import { eraseDb, openDb } from './platform/db';
import { films } from './platform/films';
import { hash, newId, randomHex } from './platform/random';
import { safe } from './platform/safe';

export const version = '0.20.0';
/** The app locks itself when it was in the background for this long. */
const lockAfter = 2 * 60_000;

export type Phase = 'starting' | 'sign-in' | 'choose-pin' | 'locked' | 'open' | 'broken';
interface Field {
	phase: Phase;
	api: Api;
	store: Store;
	sync: () => Promise<SyncState>;
	state: SyncState;
	online: boolean;
	/** Goes up with every change, so that the screens read again. */
	turn: number;
	erased: boolean;
	pinLeft: number | null;
	signedIn: (step: Extract<SignInStep, { step: 'done' }>) => Promise<void>;
	choosePin: (pin: string) => Promise<void>;
	unlock: (pin: string) => Promise<boolean>;
	lock: () => void;
	signInAgain: () => void;
	signOut: () => Promise<void>;
	t: (key: string, language?: string, blanks?: Record<string, string>) => string;
	languages: Record<string, string>;
}
const Context = createContext<Field | null>(null);
export const useField = () => {
	const field = useContext(Context);
	if (!field) throw new Error('useField outside of Field');
	return field;
};

function Broken() {
	return (
		<View style={{ flex: 1, justifyContent: 'center', padding: 28, backgroundColor: '#FFC01F' }}>
			<Text style={{ fontSize: 24, fontWeight: '700', color: '#14281E' }}>
				The app cannot open its safe on this phone.
			</Text>
			<Text style={{ fontSize: 19, marginTop: 10, color: '#14281E' }}>
				Close the app and open it again. If this stays, call your manager before you remove the app: work that
				was not sent is still inside.
			</Text>
		</View>
	);
}

export function FieldProvider({ children }: { children: ReactNode }) {
	const [phase, setPhase] = useState<Phase>('starting');
	const [state, setState] = useState<SyncState>('fresh');
	const [online, setOnline] = useState(true);
	const [turn, setTurn] = useState(0);
	const [erased, setErased] = useState(false);
	const [pinLeft, setPinLeft] = useState<number | null>(null);
	const [packs, setPacks] = useState<Record<string, { name: string; texts: Record<string, string> }>>({});
	const store = useRef<Store | null>(null);
	const api = useMemo(() => new Api(address, version), []);
	const pin = useMemo(() => new Pin(safe, hash, () => randomHex(16)), []);
	const runner = useRef<Sync | null>(null);
	const phaseNow = useRef(phase);
	phaseNow.current = phase;
	const looks = useRef(0);
	const later = useRef<ReturnType<typeof setTimeout>>(undefined);
	const again = useRef<() => Promise<unknown>>(async () => {});

	const openStore = useCallback(async () => {
		const next = new Store(await openDb(), newId);
		await next.open();
		next.onChange(() => setTurn((now) => now + 1));
		store.current = next;
		runner.current = new Sync(next, api, setState);
		const saved = await next.meta('packs');
		if (saved) setPacks(JSON.parse(saved));
	}, [api]);

	const erase = useCallback(async () => {
		await safe.remove('token');
		await pin.forget();
		api.token = null;
		store.current = null;
		runner.current = null;
		await eraseDb();
		await openStore();
	}, [api, pin, openStore]);

	/** Recorded voices are small, so they come by themselves. Videos only when somebody asks. */
	const keepVoices = useCallback(async () => {
		const lessons = (await store.current?.news('lessons')) ?? [];
		const files = lessons.flatMap((one) => one.files);
		try {
			for (const file of files)
				if (file.kind === 'sound' && !(await films.has(file))) await films.keep(file, address);
			await films.tidy(files);
		} catch {
			// The network left. The next time it goes on.
		}
	}, []);

	const sync = useCallback(async (): Promise<SyncState> => {
		if (!runner.current || !api.token) return 'signed-out';
		const result = await runner.current.now();
		if (result === 'erase') {
			await erase();
			setErased(true);
			setPhase('sign-in');
		} else if (result === 'signed-out') {
			// The work stays on the phone, locked. It goes out after the next sign-in of the same person.
			api.token = null;
			await safe.remove('token');
			setPhase('sign-in');
		}
		const saved = await store.current?.meta('packs');
		if (saved) setPacks(JSON.parse(saved));
		if (result === 'fresh') {
			void keepVoices();
			// The photo AI needs a few seconds. We look a few times, and after that every minute like always.
			if (!(await store.current?.waitsForEyes())) looks.current = 0;
			else if (looks.current < 4) {
				clearTimeout(later.current);
				later.current = setTimeout(
					() => phaseNow.current === 'open' && void again.current(),
					4000 * 2 ** looks.current,
				);
				looks.current += 1;
			}
		}
		return result;
	}, [api, erase, keepVoices]);
	again.current = sync;

	useEffect(() => {
		(async () => {
			await openStore();
			api.token = await safe.get('token');
			if (!api.token) setPhase('sign-in');
			else setPhase((await pin.exists()) ? 'locked' : 'choose-pin');
		})().catch(() => setPhase('broken'));
	}, [api, pin, openStore]);

	// Sends when the network comes back, when the app comes to the front, and every minute.
	useEffect(() => {
		const heard = (connected?: boolean) => {
			setOnline(connected !== false);
			if (connected !== false && phaseNow.current === 'open') void sync();
		};
		void getNetworkStateAsync().then((now) => setOnline(now.isConnected !== false));
		const network = addNetworkStateListener((now) => heard(now.isConnected));
		let left = Date.now();
		const front = AppState.addEventListener('change', (now) => {
			if (now !== 'active') left = Date.now();
			else if (phaseNow.current === 'open') {
				if (Date.now() - left > lockAfter) setPhase('locked');
				else void sync();
			}
		});
		const timer = setInterval(() => phaseNow.current === 'open' && void sync(), 60_000);
		return () => {
			network.remove();
			front.remove();
			clearInterval(timer);
			clearTimeout(later.current);
		};
	}, [sync]);

	if (phase === 'broken') return <Broken />;
	if (!store.current) return null;
	const field: Field = {
		phase,
		api,
		store: store.current,
		sync,
		state,
		online,
		turn,
		erased,
		pinLeft,
		signedIn: async ({ token, id, name }) => {
			// Another person on this phone must not see or send the work of the one before.
			const before = await store.current?.meta('owner');
			if (before && before !== id) await erase();
			api.token = token;
			await safe.set('token', token);
			await store.current?.setMeta('owner', id);
			await store.current?.setMeta('owner-name', name);
			await pin.forget();
			setErased(false);
			setPinLeft(null);
			setPhase('choose-pin');
			void sync();
		},
		choosePin: async (four) => {
			await pin.choose(four);
			setPhase('open');
			void sync();
		},
		unlock: async (four) => {
			const right = await pin.check(four);
			if (right === true) {
				setPinLeft(null);
				setPhase('open');
				void sync();
				return true;
			}
			setPinLeft(right);
			return false;
		},
		lock: () => setPhase('locked'),
		signInAgain: () => setPhase('sign-in'),
		signOut: async () => {
			await api.signOut().catch(() => undefined);
			await erase();
			setPhase('sign-in');
		},
		t: (key, language = 'en', blanks = {}) =>
			Object.entries(blanks).reduce(
				(text, [name, value]) => text.replaceAll(`{${name}}`, value),
				packs[language]?.texts[key] ??
					packs.en?.texts[key] ??
					(english as Record<string, string>)[key] ??
					key,
			),
		languages:
			Object.keys(packs).length > 0
				? Object.fromEntries(Object.entries(packs).map(([code, one]) => [code, one.name]))
				: { en: 'English' },
	};
	return <Context.Provider value={field}>{children}</Context.Provider>;
}

/** Reads from the phone, and again after every change. */
export function useStored<T>(read: (store: Store) => Promise<T>, more: unknown[] = []): T | undefined {
	const { store, turn } = useField();
	const [value, setValue] = useState<T>();
	useEffect(() => {
		let here = true;
		void read(store).then((next) => here && setValue(next));
		return () => {
			here = false;
		};
	}, [store, turn, ...more]);
	return value;
}
