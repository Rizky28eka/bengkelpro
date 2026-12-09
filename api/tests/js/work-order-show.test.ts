import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const auth = { role: 'cashier' };
vi.mock('@inertiajs/vue3', () => ({
    Link: { template: '<a><slot /></a>' },
    router: { post: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { name: 'Uji', role: auth.role, role_label: auth.role } } },
    }),
}));
const get = vi.fn();
const post = vi.fn();
vi.mock('../../resources/js/lib/api', async (orig) => ({
    ...(await orig<object>()),
    http: {
        get: (...a: unknown[]) => get(...a),
        post: (...a: unknown[]) => post(...a),
        delete: vi.fn(),
    },
}));

vi.mock('../../resources/js/components/EstimatePanel.vue', () => ({
    default: { template: '<div />' },
}));

import Show from '../../resources/js/pages/work-orders/Show.vue';

const order = (status: string) => ({
    id: 1,
    number: 'WO-1',
    status,
    complaint: 'Rem',
    odometer_in_km: 100,
    vehicle: { plate: 'B 1 A', brand: 'Honda', model: null },
    customer: { name: 'Budi' },
    mechanic: { id: 2, name: 'Andi' },
});
const invoice = {
    lines: [
        { id: 1, type: 'service', name: 'Servis', quantity: 1, unit_price: 75000, subtotal: 75000 },
    ],
    total: 75000,
    paid: 0,
    deposit: 0,
    balance: 75000,
    status: 'belum_bayar',
    payments: [],
};

describe('work-orders/Show', () => {
    beforeEach(() => {
        get.mockReset();
        post.mockReset();
        auth.role = 'cashier';
    });

    const serve = () =>
        get.mockImplementation((url: string) => {
            if (url.endsWith('/invoice')) return Promise.resolve({ data: { data: invoice } });
            if (url === '/catalog') return Promise.resolve({ data: { data: [] } });
            return Promise.resolve({ data: { data: order('pending') } });
        });

    it('hanya pemilik yang melihat tombol batal, dengan konfirmasi dua langkah', async () => {
        serve();
        post.mockResolvedValue({ data: {} });
        const kasir = mount(Show, { props: { id: 1 } });
        await flushPromises();
        expect(kasir.find('[data-testid=cancel]').exists()).toBe(false);

        auth.role = 'owner';
        const w = mount(Show, { props: { id: 1 } });
        await flushPromises();
        await w.get('[data-testid=cancel]').trigger('click');
        expect(post).not.toHaveBeenCalled();
        await w.get('[data-testid=cancel-confirm]').trigger('click');
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/work-orders/1/status', { status: 'cancelled' });
    });

    it('menampilkan order, nota, dan memajukan status', async () => {
        let status = 'pending';
        get.mockImplementation((url: string) => {
            if (url.endsWith('/invoice')) return Promise.resolve({ data: { data: invoice } });
            if (url === '/catalog') return Promise.resolve({ data: { data: [] } });
            return Promise.resolve({ data: { data: order(status) } });
        });
        post.mockImplementation(() => {
            status = 'in_progress';
            return Promise.resolve({ data: {} });
        });
        const w = mount(Show, { props: { id: 1 } });
        await flushPromises();
        expect(w.get('[data-testid=status]').text()).toBe('Menunggu');
        expect(w.get('[data-testid=balance]').text()).toContain('75.000');

        await w.get('button.bg-orange-700').trigger('click');
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/work-orders/1/status', { status: 'in_progress' });
        expect(w.get('[data-testid=status]').text()).toBe('Dikerjakan');
    });

    it('mengirim pembayaran dengan Idempotency-Key yang sama saat diulang setelah gagal', async () => {
        serve();
        post.mockRejectedValueOnce(new Error('jaringan')).mockResolvedValue({ data: {} });
        const w = mount(Show, { props: { id: 1 } });
        await flushPromises();
        await w.get('input[aria-label="Jumlah bayar"]').setValue(75000);
        const form = w.get('[aria-label=Nota] form');
        await form.trigger('submit');
        await flushPromises();
        await form.trigger('submit');
        await flushPromises();
        await form.trigger('submit');
        await flushPromises();

        const keys = post.mock.calls.map((c) => c[2].headers['Idempotency-Key']);
        expect(keys[0]).toBeTruthy();
        expect(keys[1]).toBe(keys[0]);
        expect(keys[2]).not.toBe(keys[0]);
    });

    it('memakai kunci baru bila isi pembayaran diubah setelah gagal', async () => {
        serve();
        post.mockRejectedValueOnce(new Error('jaringan')).mockResolvedValue({ data: {} });
        const w = mount(Show, { props: { id: 1 } });
        await flushPromises();
        const amount = w.get('input[aria-label="Jumlah bayar"]');
        await amount.setValue(70000);
        await w.get('[aria-label=Nota] form').trigger('submit');
        await flushPromises();
        await amount.setValue(60000);
        await w.get('[aria-label=Nota] form').trigger('submit');
        await flushPromises();

        const keys = post.mock.calls.map((c) => c[2].headers['Idempotency-Key']);
        expect(keys[1]).not.toBe(keys[0]);
    });

    it('menugaskan montir dari daftar', async () => {
        get.mockImplementation((url: string) => {
            if (url.endsWith('/invoice')) return Promise.resolve({ data: { data: invoice } });
            if (url === '/catalog') return Promise.resolve({ data: { data: [] } });
            if (url === '/mechanics')
                return Promise.resolve({ data: { data: [{ id: 9, name: 'Rudi' }] } });
            return Promise.resolve({ data: { data: { ...order('pending'), mechanic: null } } });
        });
        post.mockResolvedValue({ data: {} });
        const w = mount(Show, { props: { id: 1 } });
        await flushPromises();
        await w.get('select[aria-label="Tugaskan montir"]').setValue(9);
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/work-orders/1/assign', { mechanic_id: 9 });
    });

    it('menampilkan pesan galat dari server', async () => {
        get.mockRejectedValue(new Error('jaringan'));
        const w = mount(Show, { props: { id: 1 } });
        await flushPromises();
        expect(w.get('[role=alert]').text()).toBe('Terjadi galat. Coba lagi.');
    });
});
