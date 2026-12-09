import { expect, test } from '@playwright/test';
import { collectErrors } from './helpers';

const OLD = 'sandi-lama-12345';
const NEW = 'sandi-baru-12345';

test('kata sandi: ubah di halaman akun, masuk ulang dengan yang baru, lupa sandi netral', async ({
    page,
}) => {
    const errors = collectErrors(page);
    const run = Date.now().toString().slice(-5);
    const email = `ubah${run}@example.test`;

    await page.goto('/daftar');
    await page.getByLabel('Nama bengkel').fill(`Bengkel Sandi ${run}`);
    await page.getByLabel('Nama Anda').fill('Pemilik Sandi');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Kata sandi', { exact: true }).fill(OLD);
    await page.getByLabel('Ulangi kata sandi').fill(OLD);
    await page.getByRole('button', { name: 'Buat akun' }).click();
    await expect(page).toHaveURL(/dashboard/);

    await page.getByRole('link', { name: 'Akun saya' }).click();
    await page.getByLabel('Kata sandi saat ini').fill('salah-salah-123');
    await page.getByLabel(/^Kata sandi baru/).fill(NEW);
    await page.getByLabel('Ulangi kata sandi baru').fill(NEW);
    await page.getByRole('button', { name: 'Ubah kata sandi' }).click();
    await expect(page.getByRole('alert').first()).toBeVisible();

    await page.getByLabel('Kata sandi saat ini').fill(OLD);
    await page.getByLabel(/^Kata sandi baru/).fill(NEW);
    await page.getByLabel('Ulangi kata sandi baru').fill(NEW);
    await page.getByRole('button', { name: 'Ubah kata sandi' }).click();
    await expect(page.getByRole('status')).toContainText('Kata sandi diubah');

    await page.getByRole('button', { name: 'Keluar' }).click();
    await page.goto('/masuk');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Kata sandi').fill(OLD);
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await expect(page.getByRole('alert')).toBeVisible(); // sandi lama ditolak
    await page.getByLabel('Kata sandi').fill(NEW);
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);

    // lupa sandi: jawaban sama untuk akun yang tidak ada
    await page.getByRole('button', { name: 'Keluar' }).click();
    await page.goto('/masuk');
    await page.getByRole('link', { name: 'Lupa kata sandi?' }).click();
    await page.getByLabel('Email').fill('tidak-ada@example.test');
    // sandbox berjalan dalam mode demo: pengiriman dimatikan dengan penjelasan, bukan galat
    await expect(page.getByRole('note')).toContainText('Dimatikan di mode demo');
    await expect(page.getByRole('button', { name: 'Kirim tautan atur ulang' })).toBeDisabled();
    expect(errors).toEqual([]);
});
