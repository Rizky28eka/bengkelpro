import { expect, test } from '@playwright/test';
import { collectErrors, login } from './helpers';

test('alur inti: pelanggan, kendaraan, order, montir, item, bayar, nota, ambil', async ({
    page,
}) => {
    const errors = collectErrors(page);
    const run = Date.now().toString().slice(-4);
    const name = `Uji E2E ${run}`;
    const plate = `B ${run} UJI`;

    await login(page, 'kasir');
    await page.goto('/pelanggan');
    await page.getByPlaceholder('Nama pelanggan').fill(name);
    await page.getByPlaceholder('08xxxxxxxxxx').fill(`08120000${run}`);
    await page.getByRole('button', { name: 'Tambah', exact: true }).click();

    await page.getByRole('listitem').filter({ hasText: name }).getByRole('button').click();
    await page.getByLabel('Plat').fill(plate);
    await page.getByLabel('Merek').fill('Honda');
    await page.getByLabel('Kilometer').fill('1000');
    await page.getByRole('button', { name: 'Tambah kendaraan' }).click();
    await expect(page.getByRole('link', { name: plate })).toBeVisible();

    await page.goto('/order');
    await page.getByText('Order baru').click();
    await page.getByLabel('Cari plat').fill(plate);
    await page.getByRole('button', { name: 'Cari' }).click();
    await page.getByRole('radio').check();
    await page.getByLabel('Keluhan').fill('Rem bunyi');
    await page.getByLabel('Kilometer masuk').fill('1100');
    await page.getByRole('button', { name: 'Buat order' }).click();
    await expect(page).toHaveURL(/\/order\/\d+$/);
    const orderUrl = page.url();

    await page.getByLabel('Tugaskan montir').selectOption({ index: 1 });
    await expect(page.getByLabel('Tugaskan montir')).not.toHaveValue('0');
    await page.getByRole('button', { name: 'Tandai Dikerjakan' }).click();
    await expect(page.getByTestId('status')).toHaveText('Dikerjakan');

    const items = page.getByLabel('Item katalog');
    const oil = await items.locator('option', { hasText: 'Oli mesin' }).getAttribute('value');
    await items.selectOption(oil);
    await page.getByRole('button', { name: 'Tambah', exact: true }).click();
    await expect(page.getByTestId('total')).toContainText('60.000');

    await page.getByRole('button', { name: 'Tandai Selesai' }).click();
    await expect(page.getByTestId('status')).toHaveText('Selesai');

    await page.getByLabel('Jumlah bayar').fill('60000');
    await page.getByRole('button', { name: 'Catat pembayaran' }).click();
    await expect(page.getByTestId('balance')).toContainText('0');

    await page.getByRole('link', { name: 'Lihat dan cetak nota' }).click();
    await expect(page.getByRole('heading', { name: /^Nota WO-/ })).toBeVisible();
    await expect(page.getByText('Oli mesin 1L')).toBeVisible();

    await page.goto(orderUrl);
    await page.getByRole('button', { name: 'Tandai Diambil' }).click();
    await expect(page.getByTestId('status')).toHaveText('Diambil');

    await page.goto('/pengingat');
    await expect(
        page.getByRole('listitem').filter({ hasText: plate }).filter({ hasText: 'Servis berkala' }),
    ).toContainText('Servis berkala');
    expect(errors).toEqual([]);
});

test('papan order diperbarui real-time di jendela lain', async ({ browser }) => {
    const owner = await browser.newPage();
    const cashier = await browser.newPage();
    await login(owner, 'pemilik');
    await login(cashier, 'kasir');

    const socket = owner.waitForEvent('websocket');
    await owner.goto('/order');
    const ws = await socket;
    await ws.waitForEvent('framereceived', (f) =>
        String(f.payload).includes('subscription_succeeded'),
    );

    const complaint = `Realtime ${Date.now()}`;
    await cashier.goto('/order');
    await cashier.getByText('Order baru').click();
    await cashier.getByLabel('Cari plat').fill('D 4321');
    await cashier.getByRole('button', { name: 'Cari' }).click();
    await cashier.getByRole('radio').check();
    await cashier.getByLabel('Keluhan').fill(complaint);

    const rows = owner.getByTestId('order-card');
    await expect(rows.first()).toBeVisible();
    const before = await rows.count();
    await cashier.getByRole('button', { name: 'Buat order' }).click();
    await expect(rows).toHaveCount(before + 1, { timeout: 15_000 });
});

test('estimasi: kasir membuat tautan, pelanggan tanpa akun menyetujui sebagian', async ({
    browser,
}) => {
    const cashier = await browser.newPage();
    await login(cashier, 'kasir');
    await cashier.goto('/order');
    await cashier.getByRole('link', { name: 'WO-DEMO-002' }).click();

    const panel = cashier.getByRole('region', { name: 'Estimasi' });
    for (const name of ['Oli mesin', 'Servis ringan']) {
        const select = panel.getByLabel('Item estimasi');
        await select.selectOption(
            await select.locator('option', { hasText: name }).getAttribute('value'),
        );
        await panel.getByRole('button', { name: 'Masukkan' }).click();
    }
    await panel.getByRole('button', { name: 'Buat tautan persetujuan' }).click();
    const url = await panel.getByLabel('Tautan estimasi').inputValue();

    const customer = await (
        await browser.newContext({ viewport: { width: 360, height: 740 } })
    ).newPage();
    const errors = collectErrors(customer);
    await customer.goto(url);
    await customer
        .getByRole('group', { name: /Oli mesin/ })
        .getByLabel('Setuju')
        .check();
    await customer
        .getByRole('group', { name: /Servis ringan/ })
        .getByLabel('Tolak')
        .check();
    await customer.getByRole('button', { name: 'Kirim jawaban' }).click();
    await expect(customer.getByText('Jawaban sudah diterima.')).toBeVisible();
    expect(
        await customer.evaluate(() => document.documentElement.scrollWidth - window.innerWidth),
    ).toBeLessThanOrEqual(0);
    expect(errors).toEqual([]);

    await cashier.reload();
    await expect(cashier.getByRole('region', { name: 'Estimasi' })).toContainText('sudah dijawab');
});

const pages: Record<string, string[]> = {
    pemilik: [
        '/dashboard',
        '/order',
        '/pelanggan',
        '/katalog',
        '/pengingat',
        '/laporan',
        '/order/1',
        '/order/1/nota',
        '/kendaraan/1',
    ],
    montir: ['/dashboard', '/order', '/katalog'],
    gudang: ['/dashboard', '/katalog', '/pembelian'],
    pelanggan: ['/dashboard', '/order', '/pengingat', '/kendaraan/1'],
};

for (const [account, urls] of Object.entries(pages)) {
    test(`${account}: setiap halaman tanpa galat dan tanpa gulir samping di 360px`, async ({
        page,
    }) => {
        await page.setViewportSize({ width: 360, height: 740 });
        const errors = collectErrors(page);
        await login(page, account);
        for (const url of urls) {
            await page.goto(url);
            await page.waitForLoadState('networkidle').catch(() => {});
            const overflow = await page.evaluate(
                () => document.documentElement.scrollWidth - window.innerWidth,
            );
            expect.soft(overflow, `gulir samping di ${url}`).toBeLessThanOrEqual(0);
            await expect.soft(page.getByRole('alert'), `galat tampil di ${url}`).toHaveCount(0);
        }
        expect(errors).toEqual([]);
    });
}
