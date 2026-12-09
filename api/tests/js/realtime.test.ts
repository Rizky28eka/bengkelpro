import { describe, expect, it, vi } from 'vitest';
import { orderChannel, watchOrders } from '../../resources/js/lib/realtime';

describe('realtime', () => {
    it('memilih kanal menurut peran', () => {
        expect(orderChannel({ id: 4, role: 'owner', organization_id: 2 })).toBe(
            'organization.2.orders',
        );
        expect(orderChannel({ id: 4, role: 'mechanic', organization_id: 2 })).toBe(
            'mechanic.4.orders',
        );
        expect(orderChannel({ id: 4, role: 'customer', organization_id: 2 })).toBeNull();
    });

    it('berlangganan, memanggil ulang saat ada perubahan, dan berhenti', () => {
        const listen = vi.fn();
        const leave = vi.fn();
        const client = { private: vi.fn(() => ({ listen })), leave };
        const reload = vi.fn();

        const stop = watchOrders(client, { id: 4, role: 'cashier', organization_id: 2 }, reload);
        expect(client.private).toHaveBeenCalledWith('organization.2.orders');
        listen.mock.calls[0][1]();
        expect(reload).toHaveBeenCalled();
        stop();
        expect(leave).toHaveBeenCalledWith('organization.2.orders');
    });

    it('dua pemantau satu kanal berbagi satu langganan; kanal ditinggalkan saat yang terakhir pergi', () => {
        const listen = vi.fn();
        const leave = vi.fn();
        const client = { private: vi.fn(() => ({ listen })), leave };
        const user = { id: 9, role: 'owner', organization_id: 7 };
        const a = vi.fn();
        const b = vi.fn();

        const stopA = watchOrders(client, user, a);
        const stopB = watchOrders(client, user, b);
        expect(client.private).toHaveBeenCalledTimes(1);
        listen.mock.calls[0][1]();
        expect(a).toHaveBeenCalledTimes(1);
        expect(b).toHaveBeenCalledTimes(1);

        stopA();
        expect(leave).not.toHaveBeenCalled(); // pemantau lain masih butuh kanalnya
        listen.mock.calls[0][1]();
        expect(a).toHaveBeenCalledTimes(1);
        expect(b).toHaveBeenCalledTimes(2);
        stopB();
        expect(leave).toHaveBeenCalledWith('organization.7.orders');
    });

    it('tidak melakukan apa pun tanpa klien real-time', () => {
        expect(() =>
            watchOrders(null, { id: 1, role: 'owner', organization_id: 1 }, vi.fn())(),
        ).not.toThrow();
    });
});
