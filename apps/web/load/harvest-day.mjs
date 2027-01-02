// A harvest day: field phones send and fetch, farmers look at their money, managers look at their ward.
// Only against an installation of our own that was filled with fill.sql:  node load/harvest-day.mjs http://127.0.0.1:8020 <people> <seconds>
import { randomUUID } from 'node:crypto';
import http from 'node:http';

const [, , base = 'http://127.0.0.1:8020', people = '40', seconds = '30', only = ''] = process.argv;
const at = new URL(base);
if (!['127.0.0.1', 'localhost'].includes(at.hostname) && process.env.MY_OWN_SERVER !== 'yes') {
	console.error('This is not this machine. Load only a server of your own, and write MY_OWN_SERVER=yes.');
	process.exit(1);
}
const agent = new http.Agent({ keepAlive: true, maxSockets: 1000 });
const times = {};
const wrong = {};
let counting = false;

const pick = (list) => list[Math.floor(Math.random() * list.length)];
const between = (a, b) => a + Math.floor(Math.random() * (b - a + 1));

function call(name, method, path, { headers = {}, body } = {}) {
	return new Promise((done) => {
		const start = performance.now();
		const text = body === undefined ? undefined : typeof body === 'string' ? body : JSON.stringify(body);
		const request = http.request(
			{
				agent,
				host: at.hostname,
				port: at.port,
				method,
				path,
				headers: {
					...(text === undefined ? {} : { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(text) }),
					...headers,
				},
			},
			(answer) => {
				const parts = [];
				answer.on('data', (one) => parts.push(one));
				answer.on('end', () => {
					if (counting) {
						if (!times[name]) times[name] = [];
						times[name].push(performance.now() - start);
						if (answer.statusCode >= 400) wrong[`${name} ${answer.statusCode}`] = (wrong[`${name} ${answer.statusCode}`] ?? 0) + 1;
					}
					done({ status: answer.statusCode, headers: answer.headers, text: () => Buffer.concat(parts).toString() });
				});
			},
		);
		request.on('error', (problem) => {
			if (counting) wrong[`${name} ${problem.code}`] = (wrong[`${name} ${problem.code}`] ?? 0) + 1;
			done({ status: 0, headers: {}, text: () => '' });
		});
		request.setTimeout(30_000, () => request.destroy(Object.assign(new Error('slow'), { code: 'SLOW' })));
		request.end(text);
	});
}

/** Signs in like a browser, and keeps the cookies. */
async function signIn(email) {
	const jar = {};
	const keep = (answer) => {
		for (const one of answer.headers['set-cookie'] ?? []) {
			const [name, value] = one.split(';')[0].split(/=(.*)/s);
			jar[name] = value;
		}
	};
	const cookie = () => Object.entries(jar).map(([name, value]) => `${name}=${value}`).join('; ');
	keep(await call('page sign-in', 'GET', '/sign-in?with=email'));
	const answer = await call('sign in', 'POST', '/sign-in', {
		headers: { Cookie: cookie(), 'X-XSRF-TOKEN': decodeURIComponent(jar['XSRF-TOKEN'] ?? ''), Accept: 'text/html' },
		body: { email, password: 'a-long-test-password' },
	});
	keep(answer);
	if (!String(answer.headers.location).endsWith('/home')) throw new Error(`${email}: ${answer.status} ${answer.headers.location}`);
	return cookie;
}
const letters = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
const some = (n) => Array.from({ length: n }, () => pick(letters)).join('');
const now = new Date();
const today = now.toISOString().slice(2, 10).replaceAll('-', '');

const headers = (n) => ({ Authorization: `Bearer load-${n}`, Accept: 'application/json', 'X-App-Version': '0.20.0' });
async function phone(n) {
	// A phone asks page after page, until it has everybody.
	const farmers = [];
	let answer = { more: true, since: '' };
	while (answer.more) {
		answer = JSON.parse((await call('phone, first time', 'GET', `/api/v1/sync?since=${encodeURIComponent(answer.since)}`, { headers: headers(n) })).text());
		farmers.push(...answer.farmers.map((one) => one.id));
	}
	const has = Object.entries(answer.news).map(([key, one]) => `has[${key}]=${encodeURIComponent(one.mark)}`).join('&');
	return { n, farmers, since: answer.since, has, product: answer.news.weighing?.value?.products?.[0]?.key };
}
const fetchPhone = async (one) => {
	const answer = await call('phone, what is new', 'GET', `/api/v1/sync?since=${encodeURIComponent(one.since)}&${one.has}`, { headers: headers(one.n) });
	if (answer.status === 200) one.since = JSON.parse(answer.text()).since;
};
const sendPhone = async (one) => {
	const items = Array.from({ length: 5 }, () => ({
		id: randomUUID(),
		kind: 'weigh.add',
		at: new Date().toISOString(),
		data: { number: `${today}-${some(5)}-${some(5)}`, farmer: pick(one.farmers), product: one.product, crates: [between(5, 20), between(5, 20)], tare: 1, point: null, agreed: true, source: 'hand' },
	}));
	const answer = await call('phone, five weighings', 'POST', '/api/v1/sync', { headers: headers(one.n), body: { items } });
	if (counting && answer.status === 200) {
		for (const said of JSON.parse(answer.text()).results) if (said.status !== 'done') wrong[`weighing: ${said.message}`] = (wrong[`weighing: ${said.message}`] ?? 0) + 1;
	}
};
// The address of the own ward comes from a first page that only points there.
const known = new Map();
const page = async (name, cookie, path) => {
	const key = `${cookie()}${path}`;
	const answer = await call(known.has(key) ? name : `${name}, the way there`, 'GET', known.get(key) ?? path, { headers: { Cookie: cookie(), Accept: 'text/html' } });
	if (answer.status === 302) known.set(key, new URL(answer.headers.location, base).pathname);
	else if (answer.status === 200) known.set(key, known.get(key) ?? path);
};

// Who is there
const many = Number(people);
const few = Math.max(4, Math.min(40, Math.round(many / 4)));
console.log('Signing in...');
counting = true;
const phones = [];
for (let k = 0; k < Math.max(few, 150); k++) phones.push(await phone(between(1, 2000)));
const farmers = [];
const managers = [];
for (let k = 0; k < few; k++) farmers.push(await signIn(`farmer-${between(1, 20000)}@load.example`));
for (let k = 0; k < Math.ceil(few / 2); k++) managers.push(await signIn(`ward-manager-${between(1, 2000)}@load.example`));
const ceo = await signIn('group-ceo@example.com');

// Of 100 calls on a harvest day
const day = [
	[34, () => fetchPhone(pick(phones))],
	[20, () => sendPhone(pick(phones))],
	[12, () => page('farmer, home', pick(farmers), '/home')],
	[10, () => page('farmer, money', pick(farmers), '/my/money')],
	[8, () => page('farmer, slips', pick(farmers), '/my/slips')],
	[7, () => page('manager, ward today', pick(managers), '/hq/today')],
	[5, () => page('manager, farmers', pick(managers), '/hq/farmers')],
	[2, () => page('CEO, the nation', ceo, '/hq/today')],
	[2, () => phone(between(1, 2000))],
].filter((_, n) => only === '' || only.split(',').includes(String(n)));
const sum = day.reduce((all, [n]) => all + n, 0);
const next = () => {
	let n = Math.random() * sum;
	return day.find(([share]) => (n -= share) < 0)[1]();
};
const report = (title, took) => {
	const rows = Object.entries(times).map(([name, all]) => {
		all.sort((a, b) => a - b);
		const part = (p) => Math.round(all[Math.min(all.length - 1, Math.floor(all.length * p))]);
		return { name, calls: all.length, middle: part(0.5), '95 of 100': part(0.95), slowest: Math.round(all.at(-1)) };
	});
	const calls = rows.reduce((all, one) => all + one.calls, 0);
	console.log(`\n${title}: ${calls} calls, ${(calls / took).toFixed(1)} each second (milliseconds below)`);
	console.table(rows);
	if (Object.keys(wrong).length) console.log('Wrong:', wrong);
};
report('Signing in, one after the other', 1);
for (const key of Object.keys(times)) delete times[key];
counting = false;
let go = true;
const crowd = Array.from({ length: many }, async () => {
	while (go) await next();
});
await new Promise((done) => setTimeout(done, 4000)); // warm
counting = true;
const start = performance.now();
await new Promise((done) => setTimeout(done, Number(seconds) * 1000));
counting = false;
const took = (performance.now() - start) / 1000;
go = false;
report(`${many} at the same time, ${Math.round(took)} seconds`, took);
await Promise.all(crowd);
agent.destroy();
