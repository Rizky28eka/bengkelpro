import { expect, type Page } from '@playwright/test';

// Akun demo fiktif dari database/seeders/DemoSeeder.php; hanya ada di lingkungan lokal/sandbox.
const PASSWORD = 'demo-bengkel-123';

export async function login(page: Page, account: string): Promise<void> {
    await page.goto('/masuk');
    await page.getByLabel('Email').fill(`${account}@example.test`);
    await page.getByLabel('Kata sandi').fill(PASSWORD);
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);
}

/** Galat JavaScript dan konsol dikumpulkan; 401/403 yang memang diharapkan diabaikan. */
export function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('pageerror', (e) => errors.push(e.message));
    page.on('console', (m) => {
        if (m.type() === 'error' && !/status of (401|403)/.test(m.text())) errors.push(m.text());
    });
    return errors;
}
