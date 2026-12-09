import { expect, test } from '@playwright/test';
import { collectErrors, login } from './helpers';

test('garansi: terbit dari item bergaransi lalu diklaim di halaman kendaraan', async ({ page }) => {
    const errors = collectErrors(page);
    const run = Date.now().toString().slice(-4);
    const part = `Aki Uji ${run}`;

    await login(page, 'pemilik');
    await page.goto('/katalog');
    await page.getByText('Item baru').click();
    await page.getByLabel('Nama').fill(part);
    await page.getByLabel('Harga').fill('300000');
    await page.getByLabel('Stok awal').fill('5');
    await page.getByLabel('Titik pesan ulang').fill('5');
    await page.getByLabel('Garansi hari').fill('90');
    await page.getByRole('button', { name: 'Simpan' }).click();
    await expect(page.getByRole('cell', { name: part }).first()).toBeVisible();
    // stok 5 pada batas 5 berarti menipis dan muncul di halaman pembelian
    await page.goto('/pembelian');
    await expect(page.getByTestId('low-stock')).toContainText(part);

    const newOrder = async () => {
        await page.goto('/order');
        await page.getByText('Order baru').click();
        await page.getByLabel('Cari plat').fill('B 1234');
        await page.getByRole('button', { name: 'Cari' }).click();
        await page.getByRole('radio').first().check();
        await page.getByRole('button', { name: 'Buat order' }).click();
        await expect(page).toHaveURL(/\/order\/\d+$/);
    };

    await newOrder();
    await page.getByLabel('Tugaskan montir').selectOption({ index: 1 });
    await page.getByRole('button', { name: 'Tandai Dikerjakan' }).click();
    const items = page.getByLabel('Item katalog');
    await items.selectOption(
        await items.locator('option', { hasText: part }).getAttribute('value'),
    );
    await page.getByRole('button', { name: 'Tambah', exact: true }).click();
    await page.getByRole('button', { name: 'Tandai Selesai' }).click();
    await expect(page.getByTestId('status')).toHaveText('Selesai');

    await newOrder();
    await page.goto('/pelanggan');
    await page.getByRole('listitem').filter({ hasText: 'Budi Contoh' }).getByRole('button').click();
    await page.getByRole('link', { name: 'B 1234 XYZ' }).click();

    const row = page.getByRole('listitem').filter({ hasText: part }).filter({ hasText: 'sampai' });
    await expect(row).toContainText('Berlaku');
    await row.getByRole('button', { name: /Klaim pada/ }).click();
    await expect(row).toContainText('Sudah diklaim');
    expect(errors).toEqual([]);
});
