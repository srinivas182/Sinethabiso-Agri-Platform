import { deleteDatabaseAsync, openDatabaseAsync, type SQLiteDatabase } from 'expo-sqlite';
import type { Db } from '@/core/types';
import { randomHex } from './random';
import { safe } from './safe';

const name = 'field.db';
let open: SQLiteDatabase | null = null;

/** The whole database is locked with a key that only this phone has, made on this phone, in its safe. */
export async function openDb(): Promise<Db> {
	let key = await safe.get('db-key');
	if (!key) {
		key = randomHex(32);
		await safe.set('db-key', key);
	}
	const db = await openDatabaseAsync(name);
	open = db;
	await db.execAsync(`PRAGMA key = "x'${key}'"`);
	// Without the right build this is empty, and then we do not write one name to the phone.
	const [cipher] = await db.getAllAsync<{ cipher_version?: string }>('PRAGMA cipher_version');
	if (!cipher?.cipher_version) throw new Error('This phone cannot lock the data');
	await db.execAsync('PRAGMA journal_mode = WAL');
	return wrap(db);
}

export const wrap = (db: SQLiteDatabase): Db => ({
	run: async (sql, params = []) => void (await db.runAsync(sql, params)),
	all: (sql, params = []) => db.getAllAsync(sql, params),
	tx: (work) => db.withTransactionAsync(work),
});

/** Erases the data and its key. Without the key even a copy of the file is worth nothing. */
export async function eraseDb() {
	await safe.remove('db-key');
	await open?.closeAsync().catch(() => undefined);
	open = null;
	await deleteDatabaseAsync(name).catch(() => undefined);
}
