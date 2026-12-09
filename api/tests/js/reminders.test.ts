import { describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Link: { template: '<a><slot /></a>' },
    router: { post: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { name: 'Uji', role: 'cashier', role_label: 'Kasir/admin' } } },
    }),
}));
const get = vi.fn();
const post = vi.fn();
vi.mock('../../resources/js/lib/api', async (orig) => ({
    ...(await orig<object>()),
    http: { get: (...a: unknown[]) => get(...a), post: (...a: unknown[]) => post(...a) },
}));

import Index from '../../resources/js/pages/reminders/Index.vue';

const reminder = {
    id: 7,
    note: 'Ganti oli',
    due_date: '2026-12-10',
    due_odometer_km: null,
    is_due: true,
    status: 'failed',
    last_error: 'Kanal pesan belum diaktifkan.',
    vehicle: { plate: 'B 1 A', last_odometer_km: 100 },
};

describe('reminders/Index', () => {
    it('menampilkan alasan gagal kirim dan bisa mengirim ulang', async () => {
        get.mockResolvedValue({ data: { data: [reminder] } });
        post.mockResolvedValue({ data: {} });
        const w = mount(Index);
        await flushPromises();
        expect(w.text()).toContain('Gagal dikirim: Kanal pesan belum diaktifkan.');

        await w.get('[data-testid=send]').trigger('click');
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/reminders/7/send');
    });
});
