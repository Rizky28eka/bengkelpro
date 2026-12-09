import { expect, test } from '@playwright/test';
import { collectErrors, login } from './helpers';

test('papan: seret kartu antar kolom, lompatan ditolak, tanpa montir ditolak server', async ({
    page,
}) => {
    const errors = collectErrors(page);
    await login(page, 'pemilik');
    await page.goto('/order');

    const pending = page.getByRole('region', { name: 'Menunggu' });
    const progress = page.getByRole('region', { name: 'Dikerjakan' });
    const done = page.getByRole('region', { name: 'Selesai' });
    const card = pending.getByTestId('order-card').filter({ hasText: 'WO-DEMO-002' });

    // melompati satu langkah: ditolak di klien
    await card.dragTo(done);
    await expect(page.getByRole('alert')).toContainText('satu langkah');

    // satu langkah tetapi belum ada montir: server menolak dan pesannya tampil
    await card.dragTo(progress);
    await expect(page.getByRole('alert')).toContainText(/montir/i);
    await expect(
        pending.getByTestId('order-card').filter({ hasText: 'WO-DEMO-002' }),
    ).toBeVisible();

    // tombol sebagai pengganti seret (keyboard)
    await expect(card.getByRole('button', { name: /Mulai dikerjakan/ })).toBeVisible();
    expect(errors.filter((e) => !/status of (409|422)/.test(e))).toEqual([]);
});
