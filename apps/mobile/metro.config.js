const path = require('node:path');
const { getDefaultConfig } = require('expo/metro-config');

const config = getDefaultConfig(__dirname);
// The pictures, the words of the nursery and the texts are the same as on the website. There is one copy of them, over there.
const web = path.resolve(__dirname, '../web');
config.watchFolders = [
	path.join(web, 'resources/js/art'),
	path.join(web, 'resources/js/lib'),
	path.join(web, 'texts'),
];
config.resolver.nodeModulesPaths = [path.join(__dirname, 'node_modules')];
// SQLite in the browser, for previews and tests.
config.resolver.assetExts.push('wasm');
config.server.enhanceMiddleware = (next) => (request, response, done) => {
	response.setHeader('Cross-Origin-Embedder-Policy', 'credentialless');
	response.setHeader('Cross-Origin-Opener-Policy', 'same-origin');
	return next(request, response, done);
};
module.exports = config;
