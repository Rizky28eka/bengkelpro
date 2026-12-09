import { expect, test } from '@playwright/test';
import { collectErrors, login } from './helpers';

test('pembelian: gudang memesan lalu menerima barang dan stok bertambah', async ({ page }) => {
    const errors = collectErrors(page);
    const supplier = `Pemasok Uji ${Date.now().toString().slice(-5)}`;

    await login(page, 'gudang');
    await page.goto('/katalog');
    const stock = page
        .getByRole('row')
        .filter({ hasText: 'Kampas rem depan' })
        .getByRole('cell')
        .nth(2);
    await expect(stock).toHaveText(/\d+/);
    const before = Number((await stock.innerText()).match(/\d+/)![0]);

    await page.goto('/pembelian');
    await page.getByLabel('Nama pemasok').fill(supplier);
    await page.getByRole('button', { name: 'Simpan pemasok' }).click();
    await page.getByLabel('Pemasok', { exact: true }).selectOption({ label: supplier });
    const part = page.getByLabel('Suku cadang');
    await part.selectOption(
        await part.locator('option', { hasText: 'Kampas rem' }).getAttribute('value'),
    );
    await page.getByLabel('Jumlah beli').fill('6');
    await page.getByLabel('Harga beli').fill('50000');
    await page.getByRole('button', { name: 'Masukkan' }).click();
    await page.getByRole('button', { name: 'Buat pesanan' }).click();

    const row = page.getByRole('listitem').filter({ hasText: supplier });
    await row.getByRole('button', { name: 'Tandai dipesan' }).click();
    await row.getByRole('button', { name: 'Terima barang' }).click();
    await expect(row).toContainText('Diterima');

    await page.goto('/katalog');
    await expect(stock).toHaveText(new RegExp(`^${before + 6}\\b`));
    expect(errors).toEqual([]);
});
