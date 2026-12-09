import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const get = vi.fn();
const put = vi.fn();
vi.mock('../../resources/js/lib/api', async (orig) => ({
    ...(await orig<object>()),
    http: {
        get: (...a: unknown[]) => get(...a),
        put: (...a: unknown[]) => put(...a),
        post: vi.fn(),
    },
}));

import Panel from '../../resources/js/components/InspectionPanel.vue';

const saved = (signed = false) => ({
    id: 1,
    work_order_id: 5,
    signed,
    signed_at: null,
    signature_name: signed ? 'Budi' : null,
    signature_url: null,
    items: [{ id: 9, category: 'Ban', condition: 'perhatian', notes: 'aus', photo_url: null }],
});

describe('InspectionPanel', () => {
    beforeEach(() => {
        get.mockReset();
        put.mockReset();
    });

    it('kosong: menawarkan mulai, memuat 8 bagian bawaan, lalu menyimpan', async () => {
        get.mockResolvedValue({ data: { data: null } });
        put.mockResolvedValue({ data: { data: saved() } });
        const w = mount(Panel, { props: { orderId: 5, canEdit: true } });
        expect(w.text()).toContain('Memuat');
        await flushPromises();
        expect(w.text()).toContain('Belum ada inspeksi');

        await w.get('button').trigger('click');
        expect(w.findAll('[data-testid="inspection-row"]')).toHaveLength(8);

        await w
            .findAll('button')
            .find((b) => b.text().includes('Simpan'))!
            .trigger('click');
        await flushPromises();
        expect(put).toHaveBeenCalledOnce();
        expect(w.text()).toContain('Daftar periksa tersimpan.');
    });

    it('terkunci setelah ditandatangani: kolom nonaktif dan tanpa tombol simpan', async () => {
        get.mockResolvedValue({ data: { data: saved(true) } });
        const w = mount(Panel, { props: { orderId: 5, canEdit: true } });
        await flushPromises();
        expect(w.text()).toContain('terkunci');
        expect(w.find('fieldset').attributes('disabled')).toBeDefined();
        expect(w.findAll('button').some((b) => b.text().includes('Simpan'))).toBe(false);
    });

    it('galat dari server tampil sebagai peringatan', async () => {
        get.mockRejectedValue(new Error('x'));
        const w = mount(Panel, { props: { orderId: 5, canEdit: false } });
        await flushPromises();
        expect(w.get('[role="alert"]').text()).toContain('Terjadi galat');
    });
});
