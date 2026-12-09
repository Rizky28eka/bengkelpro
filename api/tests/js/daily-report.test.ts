import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Link: { template: '<a><slot /></a>' },
    router: { post: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { name: 'Uji', role: 'owner', role_label: 'Pemilik' } } },
    }),
}));
const get = vi.fn().mockRejectedValue(new Error('tidak dipakai'));
vi.mock('../../resources/js/lib/api', async (orig) => ({
    ...(await orig<object>()),
    http: { get: (...a: unknown[]) => get(...a) },
}));

import Daily from '../../resources/js/pages/reports/Daily.vue';

describe('reports/Daily', () => {
    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllEnvs();
    });

    it('memakai tanggal setempat, bukan UTC, dan menautkan unduhan CSV', async () => {
        vi.stubEnv('TZ', 'Asia/Jakarta');
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-12-07T23:30:00Z')); // 8 Desember 06.30 WIB
        const w = mount(Daily);
        await flushPromises();

        expect(get).toHaveBeenCalledWith('/reports/daily', { params: { date: '2026-12-08' } });
        expect(w.get('a[download]').attributes('href')).toBe(
            '/api/v1/reports/daily.csv?date=2026-12-08',
        );
    });
});
