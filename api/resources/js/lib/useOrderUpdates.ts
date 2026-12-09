import { usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';
import { realtimeClient, watchOrders, type Listener, type RealtimeConfig } from './realtime';

/** Memanggil `reload` saat server menyiarkan perubahan order. */
export function useOrderUpdates(reload: () => void): void {
    const props = usePage().props as {
        auth?: { user: Listener | null };
        realtime?: RealtimeConfig | null;
    };
    let stop = () => {};
    onMounted(() => {
        const user = props.auth?.user;
        if (user) stop = watchOrders(realtimeClient(props.realtime), user, reload);
    });
    onBeforeUnmount(() => stop());
}
