import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const get = vi.fn();
const post = vi.fn();
vi.mock('../../resources/js/lib/api', async (orig) => ({
    ...(await orig<object>()),
    http: { get: (...a: unknown[]) => get(...a), post: (...a: unknown[]) => post(...a) },
}));

import Approval from '../../resources/js/pages/public/EstimateApproval.vue';
import Panel from '../../resources/js/components/EstimatePanel.vue';

const line = (id: number, name: string, status = 'pending') => ({
    id,
    type: 'service',
    name,
    quantity: 1,
    unit_price: 50000,
    subtotal: 50000,
    approval_status: status,
});
const estimate = {
    workshop: 'Bengkel Contoh',
    number: 'WO-1',
    plate: 'B 1 A',
    id: 1,
    version: 1,
    expires_at: '2026-12-10T10:00:00+07:00',
    responded_at: null,
    total: 100000,
    items: [line(1, 'Servis'), line(2, 'Poles')],
};

describe('estimasi', () => {
    beforeEach(() => {
        get.mockReset();
        post.mockReset();
    });

    it('pelanggan memilih per item lalu mengirim jawaban', async () => {
        get.mockResolvedValueOnce({ data: { data: estimate } }).mockResolvedValue({
            data: {
                data: {
                    ...estimate,
                    responded_at: '2026-12-08T10:00:00+07:00',
                    items: [line(1, 'Servis', 'approved'), line(2, 'Poles', 'rejected')],
                },
            },
        });
        post.mockResolvedValue({ data: {} });
        const w = mount(Approval, { props: { token: 'abc' } });
        await flushPromises();
        expect(get).toHaveBeenCalledWith('/public/estimates/abc');
        const button = w.get('button[type=submit]');
        expect(button.attributes('disabled')).toBeDefined();

        await w.get('input[name=item-1][value=yes]').setValue(true);
        await w.get('input[name=item-2][value=no]').setValue(true);
        await w.get('form').trigger('submit');
        await flushPromises();

        expect(post).toHaveBeenCalledWith('/public/estimates/abc', {
            decisions: [
                { id: 1, approved: true },
                { id: 2, approved: false },
            ],
        });
        expect(w.text()).toContain('Jawaban sudah diterima');
        expect(w.text()).toContain('Ditolak');
        expect(w.find('form').exists()).toBe(false);
    });

    it('kasir menyusun estimasi dari katalog dan mendapat tautan', async () => {
        get.mockResolvedValue({ data: { data: null } });
        post.mockResolvedValue({
            data: { data: estimate, token: 't', url: 'http://x.test/estimasi/t' },
        });
        const w = mount(Panel, {
            props: { orderId: 5, catalog: [{ id: 3, name: 'Kampas', price: 85000 }] },
        });
        await flushPromises();
        await w.get('select[aria-label="Item estimasi"]').setValue(3);
        await w.get('[data-testid=add-line]').trigger('click');
        await w.get('[data-testid=send-estimate]').trigger('click');
        await flushPromises();

        expect(post).toHaveBeenCalledWith('/work-orders/5/estimates', {
            items: [{ catalog_item_id: 3, quantity: 1 }],
        });
        expect(
            (w.get('input[aria-label="Tautan estimasi"]').element as HTMLInputElement).value,
        ).toBe('http://x.test/estimasi/t');
    });
});
