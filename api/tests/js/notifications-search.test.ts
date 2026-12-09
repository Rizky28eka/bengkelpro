import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const visit = vi.fn();
vi.mock('@inertiajs/vue3', () => ({
    router: { visit: (...a: unknown[]) => visit(...a) },
    usePage: () => ({ props: { auth: { user: null }, realtime: null } }),
}));
const get = vi.fn();
const post = vi.fn();
vi.mock('../../resources/js/lib/api', async (orig) => ({
    ...(await orig<object>()),
    http: { get: (...a: unknown[]) => get(...a), post: (...a: unknown[]) => post(...a) },
}));

import Bell from '../../resources/js/components/NotificationBell.vue';
import Palette from '../../resources/js/components/CommandPalette.vue';

const note = (id: number, read: boolean) => ({
    id,
    type: 'order_done',
    title: `Kendaraan ${id} selesai`,
    body: null,
    url: `/order/${id}`,
    read,
});

describe('NotificationBell', () => {
    beforeEach(() => {
        get.mockReset();
        post.mockReset();
        visit.mockReset();
    });

    it('menampilkan jumlah belum dibaca, membuka daftar, menandai dibaca, lalu pindah halaman', async () => {
        get.mockResolvedValue({ data: { data: [note(1, false), note(2, true)], unread_count: 1 } });
        post.mockResolvedValue({});
        const w = mount(Bell);
        await flushPromises();
        expect(w.get('[data-testid="unread"]').text()).toContain('1');

        await w.get('button').trigger('click');
        expect(w.text()).toContain('Kendaraan 1 selesai');
        await w.findAll('li button')[0].trigger('click');
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/notifications/1/read');
        expect(visit).toHaveBeenCalledWith('/order/1');
    });

    it('kosong dan galat punya tampilan sendiri', async () => {
        get.mockResolvedValue({ data: { data: [], unread_count: 0 } });
        const w = mount(Bell);
        await flushPromises();
        await w.get('button').trigger('click');
        expect(w.text()).toContain('Belum ada notifikasi');

        get.mockRejectedValue(new Error('x'));
        const e = mount(Bell);
        await flushPromises();
        await e.get('button').trigger('click');
        expect(e.get('[role="alert"]').text()).toContain('Terjadi galat');
    });
});

describe('CommandPalette', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        get.mockReset();
        visit.mockReset();
    });
    afterEach(() => vi.useRealTimers());

    it('Ctrl+K membuka, kurang dari 2 huruf tanpa panggilan, debounce, panah dan Enter', async () => {
        get.mockResolvedValue({
            data: {
                data: [
                    {
                        kind: 'vehicle',
                        id: 1,
                        title: 'B 1 A',
                        subtitle: 'Honda',
                        url: '/kendaraan/1',
                    },
                    {
                        kind: 'order',
                        id: 2,
                        title: 'WO-2',
                        subtitle: 'Order B 1 A',
                        url: '/order/2',
                    },
                ],
            },
        });
        const w = mount(Palette, { attachTo: document.body });
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true }));
        await flushPromises();
        const input = w.get('input');

        await input.setValue('B');
        await vi.advanceTimersByTimeAsync(400);
        expect(get).not.toHaveBeenCalled();

        await input.setValue('B 1');
        await input.setValue('B 1 ');
        await vi.advanceTimersByTimeAsync(400);
        expect(get).toHaveBeenCalledTimes(1); // debounce: satu panggilan, bukan dua
        await flushPromises();

        await input.trigger('keydown', { key: 'ArrowDown' });
        await input.trigger('keydown', { key: 'Enter' });
        expect(visit).toHaveBeenCalledWith('/order/2');
        w.unmount();
    });

    it('Escape menutup dan tanpa hasil memberi tahu', async () => {
        get.mockResolvedValue({ data: { data: [] } });
        const w = mount(Palette, { attachTo: document.body });
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', metaKey: true }));
        await flushPromises();
        await w.get('input').setValue('zzz');
        await vi.advanceTimersByTimeAsync(400);
        await flushPromises();
        expect(w.text()).toContain('Tidak ada hasil');
        await w.get('input').trigger('keydown', { key: 'Escape' });
        expect(w.find('[role="dialog"]').exists()).toBe(false);
        w.unmount();
    });
});
