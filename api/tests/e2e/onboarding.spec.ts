import { expect, test, type Page } from '@playwright/test';
import { collectErrors } from './helpers';

const PASSWORD = 'contoh-sandi-123';

async function register(page: Page, name: string, email: string) {
    await page.getByLabel('Nama Anda').fill(name);
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Kata sandi', { exact: true }).fill(PASSWORD);
    await page.getByLabel('Ulangi kata sandi').fill(PASSWORD);
    await page.getByRole('button', { name: 'Buat akun' }).click();
    await expect(page).toHaveURL(/dashboard/);
}

test('bengkel baru: daftar, tambah montir, tautkan pelanggan, mulai order', async ({ browser }) => {
    const run = Date.now().toString().slice(-5);
    const owner = await browser.newPage();
    const errors = collectErrors(owner);

    await owner.goto('/daftar');
    await owner.getByLabel('Nama bengkel').fill(`Bengkel ${run}`);
    await register(owner, 'Pemilik Baru', `pemilik${run}@example.test`);
    const code = await owner.locator('strong.rounded').innerText();

    await owner.goto('/staf');
    await owner.getByLabel('Nama', { exact: true }).fill('Rudi Montir');
    await owner.getByLabel('Email').fill(`montir${run}@example.test`);
    await owner.getByLabel(/Kata sandi awal/).fill(PASSWORD);
    await owner.getByRole('button', { name: 'Tambah staf' }).click();
    await expect(owner.getByRole('listitem').filter({ hasText: 'Rudi Montir' })).toBeVisible();

    const customer = await (await browser.newContext()).newPage();
    await customer.goto('/daftar');
    await customer.getByRole('radio', { name: /Saya pelanggan/ }).check();
    await customer.getByRole('textbox', { name: 'Kode bengkel' }).fill(code);
    await register(customer, 'Budi Pendaftar', `budi${run}@example.test`);

    await owner.goto('/pelanggan');
    await owner.getByPlaceholder('Nama pelanggan').fill('Budi');
    await owner.getByRole('button', { name: 'Tambah', exact: true }).click();
    await owner.getByRole('listitem').filter({ hasText: 'Budi' }).getByRole('button').click();
    await owner.getByLabel('Akun pelanggan').selectOption({ index: 1 });
    await owner.getByRole('button', { name: 'Tautkan akun' }).click();
    await expect(owner.getByText('Akun pelanggan tertaut.')).toBeVisible();
    await owner.getByLabel('Plat').fill(`B ${run.slice(-4)} BR`);
    await owner.getByLabel('Merek').fill('Honda');
    await owner.getByRole('button', { name: 'Tambah kendaraan' }).click();

    await owner.goto('/order');
    await owner.getByText('Order baru').click();
    await owner.getByLabel('Cari plat').fill(run.slice(-4));
    await owner.getByRole('button', { name: 'Cari' }).click();
    await owner.getByRole('radio').check();
    await owner.getByRole('button', { name: 'Buat order' }).click();
    await expect(owner).toHaveURL(/\/order\/\d+$/);
    await owner.getByLabel('Tugaskan montir').selectOption({ label: 'Rudi Montir' });
    await owner.getByRole('button', { name: 'Tandai Dikerjakan' }).click();
    await expect(owner.getByTestId('status')).toHaveText('Dikerjakan');

    await customer.goto('/order');
    await expect(customer.getByTestId('order-card')).toHaveCount(1);
    expect(errors).toEqual([]);
});
