import { expect, test } from '@playwright/test';
import { collectErrors, login } from './helpers';

// PNG 1x1 untuk unggah foto
const PNG = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
    'base64',
);

test('inspeksi: montir mengisi, mengunggah foto, pelanggan menandatangani, terkunci', async ({
    page,
}) => {
    const errors = collectErrors(page);
    // order baru milik uji ini, supaya bisa diulang tanpa mereset data
    await login(page, 'kasir');
    await page.goto('/order');
    await page.getByText('Order baru').click();
    await page.getByLabel('Cari plat').fill('B 1234');
    await page.getByRole('button', { name: 'Cari' }).click();
    await page.getByRole('radio').first().check();
    await page.getByRole('button', { name: 'Buat order' }).click();
    await expect(page).toHaveURL(/\/order\/\d+$/);
    const orderUrl = page.url();
    await page.getByLabel('Tugaskan montir').selectOption({ index: 1 });
    await expect(page.getByText('Montir: Montir Demo')).toBeVisible();
    await page.getByRole('button', { name: 'Keluar' }).click();

    await login(page, 'montir');
    await page.goto(orderUrl);

    const panel = page.getByRole('region', { name: 'Inspeksi kendaraan' });
    await panel.getByRole('button', { name: 'Mulai daftar periksa' }).click();
    await expect(panel.getByTestId('inspection-row')).toHaveCount(8);
    await panel.getByLabel('Catatan Ban').fill('Aus di sisi kiri');
    await panel.getByRole('radio', { name: 'Perlu perhatian' }).first().check();
    await panel.getByRole('button', { name: 'Simpan daftar periksa' }).click();
    await expect(panel.getByRole('status')).toContainText('tersimpan');

    await panel
        .getByLabel('Foto Ban')
        .setInputFiles({ name: 'ban.png', mimeType: 'image/png', buffer: PNG });
    await expect(panel.getByRole('img', { name: 'Foto Ban' })).toBeVisible();

    // tanpa gambar tanda tangan: ditolak dengan pesan
    await panel.getByLabel('Nama penanda tangan').fill('Budi Contoh');
    await panel.getByRole('button', { name: 'Tandatangani dan kunci' }).click();
    await expect(panel.getByRole('alert')).toContainText('menandatangani');

    const box = (await panel.getByLabel('Kotak tanda tangan').boundingBox())!;
    await page.mouse.move(box.x + 20, box.y + 30);
    await page.mouse.down();
    await page.mouse.move(box.x + 120, box.y + 70, { steps: 8 });
    await page.mouse.up();
    await panel.getByRole('button', { name: 'Tandatangani dan kunci' }).click();
    await expect(panel.getByText('daftar periksa terkunci')).toBeVisible();
    await expect(panel.getByRole('img', { name: 'Tanda tangan pelanggan' })).toBeVisible();
    await expect(panel.getByRole('button', { name: 'Simpan daftar periksa' })).toHaveCount(0);

    // halaman cetak
    await panel.getByRole('link', { name: 'Cetak atau simpan PDF' }).click();
    await expect(page.getByRole('heading', { name: /Hasil inspeksi/ })).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Ban', exact: true })).toBeVisible();
    expect(errors).toEqual([]);
});
