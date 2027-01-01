import { defineConfig } from '@playwright/test';

const chrome = process.env.CHROME_PATH;
const phone = { browserName: 'chromium', isMobile: true, hasTouch: true } as const;

export default defineConfig({
	testDir: 'e2e',
	workers: 1,
	timeout: 90_000,
	retries: process.env.CI ? 1 : 0,
	reporter: [['line']],
	use: {
		baseURL: 'http://127.0.0.1:8020',
		trace: 'retain-on-failure',
		permissions: ['geolocation', 'camera'],
		geolocation: { latitude: -28.55, longitude: 30.25 },
		launchOptions: {
			...(chrome ? { executablePath: chrome } : {}),
			args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'],
		},
	},
	projects: [
		{ name: 'small phone', use: { ...phone, viewport: { width: 320, height: 640 } } },
		{ name: 'tablet', use: { ...phone, isMobile: false, viewport: { width: 820, height: 1180 } } },
	],
	webServer: { command: 'node e2e/serve.mjs', url: 'http://127.0.0.1:8020', reuseExistingServer: true },
});
