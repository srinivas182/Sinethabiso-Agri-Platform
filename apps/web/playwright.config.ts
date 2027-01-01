import { defineConfig, devices } from '@playwright/test';

const chrome = process.env.CHROME_PATH;

export default defineConfig({
	testDir: 'e2e',
	workers: 1,
	retries: process.env.CI ? 1 : 0,
	reporter: [['line']],
	use: {
		baseURL: process.env.E2E_URL ?? 'http://127.0.0.1:8010',
		trace: 'retain-on-failure',
		launchOptions: {
			...(chrome ? { executablePath: chrome } : {}),
			// A false microphone that beeps, for the recorder.
			args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'],
		},
	},
	projects: [
		{ name: 'computer', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } },
		// A cheap, small phone: 320 px wide.
		{
			name: 'small phone',
			use: { browserName: 'chromium', viewport: { width: 320, height: 640 }, isMobile: true, hasTouch: true },
		},
		{
			name: 'tablet',
			use: { browserName: 'chromium', viewport: { width: 820, height: 1180 }, hasTouch: true },
		},
	],
	webServer: process.env.E2E_URL
		? undefined
		: {
				command: 'php artisan serve --host=127.0.0.1 --port=8010',
				url: 'http://127.0.0.1:8010/status',
				reuseExistingServer: true,
				env: { PHP_CLI_SERVER_WORKERS: '4' },
			},
});
