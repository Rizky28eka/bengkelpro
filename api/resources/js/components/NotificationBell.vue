<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { errorMessage, http } from '../lib/api';
import { useOrderUpdates } from '../lib/useOrderUpdates';

type Item = { id: number; title: string; body: string | null; url: string | null; read: boolean };

const items = ref<Item[]>([]);
const unread = ref(0);
const open = ref(false);
const loading = ref(true);
const error = ref('');
let timer: number | undefined;

async function load() {
    try {
        const res = await http.get<{ data: Item[]; unread_count: number }>('/notifications');
        items.value = res.data.data;
        unread.value = res.data.unread_count;
        error.value = '';
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

async function go(n: Item) {
    if (!n.read) {
        await http.post(`/notifications/${n.id}/read`).catch(() => undefined);
        await load();
    }
    open.value = false;
    if (n.url) router.visit(n.url);
}

async function readAll() {
    try {
        await http.post('/notifications/read-all');
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

onMounted(() => {
    void load();
    timer = window.setInterval(load, 30000); // jaring pengaman bila siaran terlewat
});
onBeforeUnmount(() => window.clearInterval(timer));
useOrderUpdates(load); // order berubah biasanya berarti ada notifikasi baru
</script>

<template>
    <div class="relative">
        <button
            type="button"
            class="min-h-11 rounded-lg border border-white/30 px-3 text-sm"
            :aria-expanded="open"
            aria-controls="panel-notifikasi"
            @click="open = !open"
            @keydown.esc="open = false"
        >
            Notifikasi
            <span
                v-if="unread"
                data-testid="unread"
                class="ml-1 rounded bg-orange-700 px-1.5 py-0.5 text-xs font-bold"
                >{{ unread }}<span class="sr-only"> belum dibaca</span></span
            >
        </button>
        <section
            v-if="open"
            id="panel-notifikasi"
            aria-label="Daftar notifikasi"
            class="absolute left-0 z-30 mt-2 w-80 max-w-[85vw] rounded bg-white p-3 text-ink shadow-lg"
            @keydown.esc="open = false"
        >
            <div class="flex items-center justify-between">
                <h2 class="text-base">Notifikasi</h2>
                <button
                    v-if="unread"
                    type="button"
                    class="min-h-11 px-2 text-sm underline"
                    @click="readAll"
                >
                    Tandai semua dibaca
                </button>
            </div>
            <p v-if="error" class="mt-2 rounded bg-red-50 p-2 text-sm text-red-800" role="alert">
                {{ error }}
            </p>
            <p v-else-if="loading" class="mt-2 text-sm">Memuat…</p>
            <p v-else-if="items.length === 0" class="text-steel mt-2 text-sm">
                Belum ada notifikasi.
            </p>
            <ul v-else class="mt-2 max-h-80 divide-y overflow-y-auto">
                <li v-for="n in items" :key="n.id">
                    <button
                        type="button"
                        class="block min-h-11 w-full py-2 text-left text-sm hover:bg-stone-100"
                        :class="n.read ? 'text-steel' : 'font-semibold'"
                        @click="go(n)"
                    >
                        {{ n.title }}
                        <span v-if="!n.read" class="sr-only">(belum dibaca)</span>
                        <span v-if="n.body" class="text-steel block text-xs font-normal">{{
                            n.body
                        }}</span>
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>
