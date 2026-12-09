import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { http } from './api';

export type RealtimeConfig = { key: string; host: string; port: number; scheme: string };
export type Listener = { id: number; role: string; organization_id: number };
type Client = {
    private: (channel: string) => { listen: (event: string, cb: () => void) => unknown };
    leave: (channel: string) => void;
};

/** Pelanggan dan gudang tidak mendapat siaran order; server juga menolaknya. */
export function orderChannel(user: Listener): string | null {
    if (user.role === 'owner' || user.role === 'cashier') {
        return `organization.${user.organization_id}.orders`;
    }
    return user.role === 'mechanic' ? `mechanic.${user.id}.orders` : null;
}

// Beberapa komponen (halaman, lonceng) memantau kanal yang sama. Satu langganan per kanal,
// dibagi ke semua pemantau; kanal baru ditinggalkan saat pemantau terakhir pergi.
const watchers = new Map<string, Set<() => void>>();

export function watchOrders(client: Client | null, user: Listener, reload: () => void): () => void {
    const channel = orderChannel(user);
    if (!client || !channel) return () => {};
    let set = watchers.get(channel);
    if (!set) {
        const callbacks = new Set<() => void>();
        set = callbacks;
        watchers.set(channel, callbacks);
        client.private(channel).listen('WorkOrderChanged', () => callbacks.forEach((cb) => cb()));
    }
    set.add(reload);
    return () => {
        const current = watchers.get(channel);
        if (!current) return;
        current.delete(reload);
        if (current.size === 0) {
            watchers.delete(channel);
            client.leave(channel);
        }
    };
}

let echo: Client | null = null;

/** Satu koneksi per tab; null bila server tidak mengaktifkan real-time. */
export function realtimeClient(config: RealtimeConfig | null | undefined): Client | null {
    if (!config) return null;
    echo ??= new Echo({
        broadcaster: 'reverb',
        Pusher,
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        // otorisasi kanal memakai sesi web, termasuk token CSRF dari cookie
        authorizer: (channel: { name: string }) => ({
            authorize: (socketId: string, callback: (e: Error | null, d: never) => void) => {
                http.post(
                    '/broadcasting/auth',
                    { socket_id: socketId, channel_name: channel.name },
                    { baseURL: '/' },
                )
                    .then((r) => callback(null, r.data as never))
                    .catch((e: Error) => callback(e, null as never));
            },
        }),
    }) as unknown as Client;
    return echo;
}
