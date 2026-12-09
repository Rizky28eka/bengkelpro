import { defineConfig } from '@playwright/test';

// Dijalankan terhadap sandbox (scripts/sandbox.sh setup && start), memakai Chrome yang terpasang.
export default defineConfig({
    testDir: 'tests/e2e',
    workers: 1,
    // longgar: mesin pengembang kadang sangat sibuk; kegagalan nyata tetap tertangkap
    timeout: 90_000,
    expect: { timeout: 15_000 },
    reporter: [['list']],
    use: {
        baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:8180',
        channel: 'chrome',
        screenshot: 'only-on-failure',
        locale: 'id-ID',
    },
});
