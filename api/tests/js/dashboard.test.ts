import { describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { post: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { name: 'Gudang', role: 'warehouse', role_label: 'Gudang' } } },
    }),
}));
const get = vi.fn();
vi.mock('../../resources/js/lib/api', async (orig) => ({
    ...(await orig<object>()),
    http: { get: (...a: unknown[]) => get(...a) },
}));

import Dashboard from '../../resources/js/pages/Dashboard.vue';

describe('Dashboard', () => {
    it('hanya menampilkan kartu yang dikirim server, dengan tautan', async () => {
        get.mockResolvedValue({
            data: {
                data: { orders: null, due_reminders: null, low_stock: 3, revenue_today: null },
            },
        });
        const w = mount(Dashboard);
        await flushPromises();

        const main = w.get('main');
        expect(main.text()).toContain('Stok menipis');
        expect(main.text()).toContain('3');
        expect(main.text()).not.toContain('Omzet');
        expect(main.text()).not.toContain('Menunggu');
        expect(main.find('a[href="/katalog"]').exists()).toBe(true);
    });
});
