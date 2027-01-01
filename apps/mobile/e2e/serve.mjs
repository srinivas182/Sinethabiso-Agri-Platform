// Shows the browser preview of the app, and sends /api to the real server.
import { createReadStream, existsSync, statSync } from 'node:fs';
import { createServer, request } from 'node:http';
import { extname, join, normalize } from 'node:path';

const root = new URL('../dist/', import.meta.url).pathname;
const server = new URL(process.env.SERVER ?? 'http://127.0.0.1:8010');
const types = {
	'.html': 'text/html',
	'.js': 'text/javascript',
	'.wasm': 'application/wasm',
	'.ttf': 'font/ttf',
	'.json': 'application/json',
	'.png': 'image/png',
	'.ico': 'image/x-icon',
};

createServer((ask, answer) => {
	if (ask.url?.startsWith('/api/')) {
		const pass = request(
			{ host: server.hostname, port: server.port, path: ask.url, method: ask.method, headers: ask.headers },
			(back) => {
				answer.writeHead(back.statusCode ?? 500, back.headers);
				back.pipe(answer);
			},
		);
		pass.on('error', () => answer.writeHead(502).end());
		ask.pipe(pass);
		return;
	}
	let file = join(
		root,
		normalize(decodeURIComponent((ask.url ?? '/').split('?')[0])).replace(/^(\.\.[/\\])+/, ''),
	);
	if (!existsSync(file) || statSync(file).isDirectory()) file = join(root, 'index.html');
	answer.writeHead(200, {
		'Content-Type': types[extname(file)] ?? 'application/octet-stream',
		// SQLite in the browser needs these two.
		'Cross-Origin-Embedder-Policy': 'credentialless',
		'Cross-Origin-Opener-Policy': 'same-origin',
	});
	createReadStream(file).pipe(answer);
}).listen(Number(process.env.PORT ?? 8020), '127.0.0.1');
