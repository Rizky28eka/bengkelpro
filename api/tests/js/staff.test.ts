import { describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Link: { template: '<a><slot /></a>' },
    router: { post: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { id: 1, name: 'P', role: 'owner', role_label: 'Pemilik' } } },
    }),
}));
const get = vi.fn();
const post = vi.fn();
vi.mock('../../resources/js/lib/api', async (orig) => ({
    ...(await orig<object>()),
    http: { get: (...a: unknown[]) => get(...a), post: (...a: unknown[]) => post(...a) },
}));

import Page from '../../resources/js/pages/staff/Index.vue';

describe('staff/Index', () => {
    it('menambah staf dan mencabut akses dengan konfirmasi dua langkah', async () => {
        get.mockResolvedValue({
            data: {
                data: [
                    { id: 1, name: 'P', email: 'p@x.test', role: 'owner', revoked: false },
                    { id: 2, name: 'Rudi', email: 'r@x.test', role: 'mechanic', revoked: false },
                ],
            },
        });
        post.mockResolvedValue({ data: {} });
        const w = mount(Page);
        await flushPromises();
        expect(w.find('[data-testid=revoke-1]').exists()).toBe(false); // diri sendiri

        await w.get('#staff-name').setValue('Sari');
        await w.get('#staff-email').setValue('sari@x.test');
        await w.get('#staff-password').setValue('contoh-sandi-123');
        await w.get('#staff-role').setValue('cashier');
        await w.get('form').trigger('submit');
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/users', {
            name: 'Sari',
            email: 'sari@x.test',
            password: 'contoh-sandi-123',
            role: 'cashier',
        });

        await w.get('[data-testid=revoke-2]').trigger('click');
        expect(post).toHaveBeenCalledTimes(1);
        await w.get('[data-testid=confirm-2]').trigger('click');
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/users/2/revoke');
    });
});
