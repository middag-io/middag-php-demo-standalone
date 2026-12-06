import { randomBytes } from 'node:crypto';
import { defineConfig, devices } from '@playwright/test';

/**
 * Full-stack E2E for the MIDDAG help-desk demo. The webServer seeds a fresh
 * SQLite database and boots the PHP built-in server (which serves the Inertia
 * shell + the built React bundle from shells/standalone/public/build). Locally an already-running
 * server on the port is reused; in CI a fresh server is started. E2E_PORT moves
 * the server off :8080 when that port is taken.
 */
const PORT = Number(process.env.E2E_PORT ?? 8080);
const FAULT_PORT = Number(process.env.E2E_FAULT_PORT ?? PORT + 1);
const BASE_URL = `http://localhost:${PORT}`;
const FAULT_URL = `http://localhost:${FAULT_PORT}`;
const STORAGE = 'fixtures/.auth/user.json';

// The seeded logins read their password from DEMO_USER_PASSWORD and no password
// is a constant: one is generated per run unless the caller set it. The worker
// processes and the web servers inherit it from this process. seed:demo runs
// only with debug on, so debug is set for that one command and the servers
// run as configured.
process.env.DEMO_USER_PASSWORD ||= randomBytes(12).toString('hex');

export default defineConfig({
  testDir: '.',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  workers: process.env.CI ? 1 : undefined,
  timeout: 30_000,
  expect: { timeout: 7_000 },
  reporter: process.env.CI
    ? [['github'], ['html', { open: 'never' }]]
    : [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: BASE_URL,
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
  },
  projects: [
    { name: 'setup', testMatch: /auth\.setup\.ts/ },
    {
      name: 'auth-flows',
      testMatch: /auth\/.*\.spec\.ts/,
      use: { ...devices['Desktop Chrome'] },
    },
    {
      name: 'desktop',
      testMatch: /(navigation|business)\/.*\.spec\.ts/,
      dependencies: ['setup'],
      use: { ...devices['Desktop Chrome'], storageState: STORAGE },
    },
    {
      name: 'mobile',
      testMatch: /(navigation|business)\/.*\.spec\.ts/,
      dependencies: ['setup'],
      use: { ...devices['Pixel 7'], storageState: STORAGE },
    },
    {
      name: 'api',
      testMatch: /api\/.*\.spec\.ts/,
      dependencies: ['setup'],
      use: { storageState: STORAGE },
    },
    {
      name: 'errors',
      testMatch: /errors\/.*\.spec\.ts/,
      use: { ...devices['Desktop Chrome'] },
    },
    {
      // Second server: DEMO_FAULT_MODE=1 on its own database. Serial, because
      // the maintenance flag is server state.
      name: 'fault',
      testMatch: /fault\/.*\.spec\.ts/,
      fullyParallel: false,
      workers: 1,
      use: { ...devices['Desktop Chrome'], baseURL: FAULT_URL },
    },
  ],
  webServer: [
    {
      command: `cd .. && rm -f shells/standalone/var/demo.sqlite && php shells/standalone/bin/console install:db && APP_DEBUG=1 php shells/standalone/bin/console seed:demo && php -S localhost:${PORT} -t shells/standalone/public shells/standalone/public/index.php`,
      url: BASE_URL,
      reuseExistingServer: !process.env.CI,
      timeout: 120_000,
      stdout: 'ignore',
      stderr: 'pipe',
    },
    {
      // The variables reach the PHP process environment; DemoEnv reads them even
      // when variables_order leaves $_ENV empty.
      command: `cd .. && rm -f shells/standalone/var/fault.sqlite && php shells/standalone/bin/console install:db && APP_DEBUG=1 php shells/standalone/bin/console seed:demo && php -S localhost:${FAULT_PORT} -t shells/standalone/public shells/standalone/public/index.php`,
      url: `${FAULT_URL}/login`,
      reuseExistingServer: !process.env.CI,
      timeout: 120_000,
      stdout: 'ignore',
      stderr: 'pipe',
      env: { DATABASE_URL: 'pdo-sqlite:///' + new URL('../shells/standalone/var/fault.sqlite', import.meta.url).pathname, DEMO_FAULT_MODE: '1', MAIL_CAPTURE: '1', MAINTENANCE_FLAG: new URL('../shells/standalone/var/fault-maintenance.flag', import.meta.url).pathname },
    },
  ],
});
