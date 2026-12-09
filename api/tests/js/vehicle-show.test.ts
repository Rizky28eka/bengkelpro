import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { post: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { name: 'Uji', role: 'cashier', role_label: 'Kasir/admin' } } },
    }),
}));
const get = vi.fn();
const patch = vi.fn();
const post = vi.fn();
const warranties = vi.fn(() => Promise.resolve({ data: { data: [] as unknown[] } }));
vi.mock('../../resources/js/lib/api', async (orig) => ({
    ...(await orig<object>()),
    http: {
        get: (url: string) =>
            url.endsWith('/warranties') ? warranties() : (get(url) as Promise<unknown>),
        patch: (...a: unknown[]) => patch(...a),
        post: (...a: unknown[]) => post(...a),
    },
}));

import Show from '../../resources/js/pages/vehicles/Show.vue';

const history = (orders: unknown[]) => ({
    data: {
        data: {
            vehicle: {
                id: 3,
                plate: 'B 1 A',
                brand: 'Honda',
                model: 'Beat',
                last_odometer_km: 900,
            },
            orders,
        },
    },
});

describe('vehicles/Show', () => {
    beforeEach(() => {
        get.mockReset();
        patch.mockReset();
    });

    it('menampilkan riwayat servis dengan tautan ke order', async () => {
        get.mockResolvedValue(
            history([
                {
                    id: 5,
                    number: 'WO-5',
                    status: 'done',
                    odometer_in_km: 900,
                    created_at: '2026-12-01T03:00:00Z',
                    completed_at: null,
                    items: ['Ganti oli'],
                },
            ]),
        );
        const w = mount(Show, { props: { id: 3 } });
        await flushPromises();

        expect(get).toHaveBeenCalledWith('/vehicles/3/history');
        expect(w.text()).toContain('B 1 A');
        expect(w.text()).toContain('Ganti oli');
        expect(w.text()).toContain('Selesai');
        expect(w.find('a[href="/order/5"]').exists()).toBe(true);
    });

    it('menampilkan keadaan kosong dan mengirim koreksi kilometer', async () => {
        get.mockResolvedValue(history([]));
        patch.mockResolvedValue({ data: {} });
        const w = mount(Show, { props: { id: 3 } });
        await flushPromises();
        expect(w.text()).toContain('Belum ada riwayat servis.');

        await w.get('input[aria-label="Kilometer"]').setValue(800);
        await w.get('input[type=checkbox]').setValue(true);
        await w.get('form').trigger('submit');
        await flushPromises();
        expect(patch).toHaveBeenCalledWith('/vehicles/3', {
            last_odometer_km: 800,
            odometer_correction: true,
        });
    });

    it('mengklaim garansi aktif memakai order yang sedang berjalan', async () => {
        get.mockResolvedValue(
            history([
                {
                    id: 8,
                    number: 'WO-8',
                    status: 'pending',
                    odometer_in_km: 900,
                    created_at: null,
                    completed_at: null,
                    items: [],
                },
            ]),
        );
        warranties.mockResolvedValue({
            data: {
                data: [
                    {
                        id: 2,
                        name: 'Aki',
                        work_order_id: 5,
                        valid_until_date: '2027-01-07',
                        valid_until_odometer: 6000,
                        status: 'active',
                    },
                ],
            },
        });
        post.mockResolvedValue({ data: {} });
        const w = mount(Show, { props: { id: 3 } });
        await flushPromises();
        expect(w.text()).toContain('Aki');
        await w.get('[data-testid=claim-2]').trigger('click');
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/warranties/2/claim', { work_order_id: 8 });
    });
});
