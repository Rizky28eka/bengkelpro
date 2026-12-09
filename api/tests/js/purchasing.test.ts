import { describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Link: { template: '<a><slot /></a>' },
    router: { post: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { name: 'Gudang', role: 'warehouse', role_label: 'Gudang' } } },
    }),
}));
const get = vi.fn();
const post = vi.fn();
vi.mock('../../resources/js/lib/api', async (orig) => ({
    ...(await orig<object>()),
    http: { get: (...a: unknown[]) => get(...a), post: (...a: unknown[]) => post(...a) },
}));

import Page from '../../resources/js/pages/inventory/PurchaseOrders.vue';

describe('inventory/PurchaseOrders', () => {
    it('menampilkan stok menipis, membuat pesanan, dan menerima barang', async () => {
        get.mockImplementation((url: string) => {
            if (url === '/suppliers')
                return Promise.resolve({ data: { data: [{ id: 1, name: 'PT Fiktif' }] } });
            if (url === '/catalog')
                return Promise.resolve({
                    data: {
                        data: [{ id: 7, name: 'Busi', type: 'part', stock: 1, reorder_point: 4 }],
                    },
                });
            return Promise.resolve({
                data: {
                    data: [
                        {
                            id: 3,
                            supplier: 'PT Fiktif',
                            status: 'ordered',
                            total: 1000,
                            items: [{ name: 'Busi', quantity: 1, unit_cost: 1000 }],
                        },
                    ],
                },
            });
        });
        post.mockResolvedValue({ data: {} });
        const w = mount(Page);
        await flushPromises();
        expect(w.get('[data-testid=low-stock]').text()).toContain('Busi');

        await w.get('select[aria-label=Pemasok]').setValue(1);
        await w.get('select[aria-label="Suku cadang"]').setValue(7);
        await w.get('input[aria-label="Jumlah beli"]').setValue(10);
        await w.get('input[aria-label="Harga beli"]').setValue(8000);
        await w.get('[data-testid=add-line]').trigger('click');
        await w.get('[data-testid=create-po]').trigger('click');
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/purchase-orders', {
            supplier_id: 1,
            items: [{ catalog_item_id: 7, quantity: 10, unit_cost: 8000 }],
        });

        await w.get('[data-testid=receive-3]').trigger('click');
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/purchase-orders/3/receive');
    });
});
