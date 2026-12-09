import { expect, test } from '@playwright/test';
import { collectErrors, login } from './helpers';

test('pesan: kirim, status maju lewat webhook, balasan masuk, email sandbox', async ({ page }) => {
    const errors = collectErrors(page);
    await login(page, 'pemilik');
    await page.getByRole('link', { name: 'Pesan', exact: true }).click();
    await expect(page.getByRole('note')).toContainText('tidak ada pesan');

    const text = `Halo uji ${Date.now().toString().slice(-5)}`;
    await page.getByLabel('Penerima').selectOption({ label: 'Budi Contoh' });
    await page.getByLabel('Isi pesan').fill(text);
    await page.getByRole('button', { name: 'Kirim', exact: true }).click();
    const row = page.getByTestId('message-row').filter({ hasText: text });
    await expect(row.getByTestId('status')).toHaveText('Terkirim');

    await row.getByRole('button', { name: 'Simulasikan sampai' }).click();
    await expect(row.getByTestId('status')).toHaveText('Sampai');
    await row.getByRole('button', { name: 'Simulasikan dibaca' }).click();
    await expect(row.getByTestId('status')).toHaveText('Dibaca');
    await row.getByRole('button', { name: 'Simulasikan balasan' }).click();
    await expect(
        page.getByTestId('message-row').filter({ hasText: 'Baik, terima kasih.' }).first(),
    ).toBeVisible();

    await page.getByRole('tab', { name: 'Kotak email' }).click();
    await expect(page.getByRole('region', { name: 'Kotak email' })).toBeVisible();

    // kasir tidak melihat kotak email
    await page.getByRole('button', { name: 'Keluar' }).click();
    await login(page, 'kasir');
    await page.goto('/pesan');
    await expect(page.getByRole('tab', { name: 'Kotak email' })).toHaveCount(0);
    expect(errors).toEqual([]);
});
