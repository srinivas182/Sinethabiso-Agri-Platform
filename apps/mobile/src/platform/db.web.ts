import { deleteDatabaseAsync, openDatabaseAsync, type SQLiteDatabase } from 'expo-sqlite';
import type { Db } from '@/core/types';

/*
| Only for previews and tests in a browser. A browser has no safe and no locked database,
| so this version is never given to a field officer.
*/
const name = 'field.db';
let open: SQLiteDatabase | null = null;

export async function openDb(): Promise<Db> {
	const db = await openDatabaseAsync(name);
	open = db;
	return {
		run: async (sql, params = []) => void (await db.runAsync(sql, params)),
		all: (sql, params = []) => db.getAllAsync(sql, params),
		tx: (work) => db.withTransactionAsync(work),
	};
}

export async function eraseDb() {
	await open?.closeAsync().catch(() => undefined);
	open = null;
	await deleteDatabaseAsync(name).catch(() => undefined);
}
