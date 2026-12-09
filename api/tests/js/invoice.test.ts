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
vi.mock('../../resources/js/lib/api', async (orig) => ({
    ...(await orig<object>()),
    http: { get: (...a: unknown[]) => get(...a) },
}));

import Invoice from '../../resources/js/pages/work-orders/Invoice.vue';

describe('work-orders/Invoice', () => {
    it('merinci item, DP, sisa, melewati pembayaran batal, dan bisa dicetak', async () => {
        get.mockResolvedValue({
            data: {
                data: {
                    work_order: { id: 1, number: 'WO-1', status: 'done' },
                    customer: { id: 1, name: 'Budi' },
                    vehicle: { id: 1, plate: 'B 1 A', brand: 'Honda', model: null },
                    lines: [
                        { id: 1, name: 'Servis', quantity: 2, unit_price: 50000, subtotal: 100000 },
                    ],
                    payments: [
                        { id: 1, method: 'cash', amount: 30000, is_deposit: true, voided_at: null },
                        {
                            id: 2,
                            method: 'transfer',
                            amount: 99999,
                            is_deposit: false,
                            voided_at: 'x',
                        },
                    ],
                    total: 100000,
                    paid: 30000,
                    deposit: 30000,
                    balance: 70000,
                    status: 'dp',
                },
            },
        });
        window.print = vi.fn();
        const w = mount(Invoice, { props: { id: 1 } });
        await flushPromises();

        expect(get).toHaveBeenCalledWith('/work-orders/1/invoice');
        const text = w.text().replace(/ /g, ' ');
        expect(text).toContain('WO-1');
        expect(text).toContain('Servis');
        expect(text).toContain('DP Tunai');
        expect(text).toContain('Rp 70.000');
        expect(text).not.toContain('99.999');
        await w.get('[data-testid=print]').trigger('click');
        expect(window.print).toHaveBeenCalled();
    });
});
