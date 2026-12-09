import { expect, test, type Page } from '@playwright/test';
import { collectErrors, login } from './helpers';

async function newAssignedOrder(page: Page) {
    await page.goto('/order');
    await page.getByText('Order baru').click();
    await page.getByLabel('Cari plat').fill('B 1234');
    await page.getByRole('button', { name: 'Cari', exact: true }).click();
    await page.getByRole('radio').first().check();
    await page.getByRole('button', { name: 'Buat order' }).click();
    await expect(page).toHaveURL(/\/order\/\d+$/);
    const url = new URL(page.url()).pathname;
    await page.getByLabel('Tugaskan montir').selectOption({ index: 1 });
    await expect(page.getByText('Montir: Montir Demo')).toBeVisible();
    return url;
}

test('lonceng: montir diberi tahu saat ditugaskan, membuka, menandai dibaca', async ({ page }) => {
    const errors = collectErrors(page);
    await login(page, 'kasir');
    const orderUrl = await newAssignedOrder(page);
    await page.getByRole('button', { name: 'Keluar' }).click();

    await login(page, 'montir');
    const bell = page.getByRole('button', { name: /Notifikasi/ });
    await expect(bell.getByTestId('unread')).toBeVisible();
    await bell.click();
    const panel = page.getByRole('region', { name: 'Daftar notifikasi' });
    await panel
        .getByRole('button', { name: /Order baru untuk/ })
        .first()
        .click();
    await expect(page).toHaveURL(new RegExp(`${orderUrl}$`));
    expect(errors).toEqual([]);
});

test('pencarian Ctrl+K: ketik plat, pilih hasil, Escape menutup', async ({ page }) => {
    const errors = collectErrors(page);
    await login(page, 'pemilik');
    await page.keyboard.press('Control+k');
    const dialog = page.getByRole('dialog', { name: 'Pencarian' });
    await expect(dialog).toBeVisible();
    await dialog.getByRole('combobox').fill('D 4321');
    await expect(dialog.getByRole('option').first()).toBeVisible();
    await dialog.getByRole('option').filter({ hasText: 'Kendaraan' }).first().click();
    await expect(page).toHaveURL(/\/kendaraan\/\d+$/);

    await page.keyboard.press('Control+k');
    await expect(dialog).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    expect(errors).toEqual([]);
});

test('riwayat perubahan: pemilik melihat, kasir tidak diberi menunya', async ({ page }) => {
    const errors = collectErrors(page);
    await login(page, 'pemilik');
    await newAssignedOrder(page); // menghasilkan catatan audit "montir ditugaskan"
    await page.getByRole('link', { name: 'Riwayat perubahan' }).click();
    await expect(page.getByRole('heading', { name: 'Riwayat perubahan' })).toBeVisible();
    await expect(page.getByTestId('audit-row').first()).toBeVisible();
    await page.getByLabel('Jenis aksi diawali').fill('tidak-ada-aksi-ini');
    await page.getByRole('button', { name: 'Terapkan' }).click();
    await expect(page.getByText('Belum ada catatan.')).toBeVisible();

    await page.getByRole('button', { name: 'Keluar' }).click();
    await login(page, 'kasir');
    await expect(page.getByRole('link', { name: 'Riwayat perubahan' })).toHaveCount(0);
    await page.goto('/audit');
    await expect(page.getByRole('alert')).toContainText('tidak berwenang');
    expect(errors.filter((e) => !/status of 403/.test(e))).toEqual([]);
});

test('status publik tanpa masuk, dan preferensi notifikasi tersimpan', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/status');
    await expect(page.getByTestId('status-title')).toHaveText('Semua berjalan');

    await login(page, 'gudang');
    await page.goto('/akun');
    const box = page.getByLabel('Stok suku cadang menipis');
    await expect(box).toBeChecked();
    await box.uncheck();
    await page.getByRole('button', { name: 'Simpan preferensi' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Preferensi' })).toBeVisible();
    await page.reload();
    await expect(page.getByLabel('Stok suku cadang menipis')).not.toBeChecked();
    await page.getByLabel('Stok suku cadang menipis').check();
    await page.getByRole('button', { name: 'Simpan preferensi' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Preferensi' })).toBeVisible();
    expect(errors).toEqual([]);
});
