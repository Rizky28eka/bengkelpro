<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { http } from '../lib/api';

type Hit = { kind: string; id: number; title: string; subtitle: string; url: string };

const kindLabel: Record<string, string> = {
    customer: 'Pelanggan',
    vehicle: 'Kendaraan',
    order: 'Order',
    catalog: 'Katalog',
};
const open = ref(false);
const q = ref('');
const hits = ref<Hit[]>([]);
const busy = ref(false);
const error = ref('');
const active = ref(0);
const input = ref<HTMLInputElement | null>(null);
let timer: number | undefined;
let last: HTMLElement | null = null;

async function show() {
    last = document.activeElement as HTMLElement | null;
    open.value = true;
    await nextTick();
    input.value?.focus();
}
function hide() {
    open.value = false;
    q.value = '';
    hits.value = [];
    last?.focus();
}

function onKey(e: KeyboardEvent) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        if (open.value) hide();
        else void show();
    }
}

// debounce 250 ms; masukan kurang dari 2 huruf tidak memanggil server
watch(q, (v) => {
    window.clearTimeout(timer);
    active.value = 0;
    if (v.trim().length < 2) {
        hits.value = [];
        return;
    }
    timer = window.setTimeout(async () => {
        busy.value = true;
        error.value = '';
        try {
            hits.value = (
                await http.get<{ data: Hit[] }>('/search', { params: { q: v.trim() } })
            ).data.data;
        } catch {
            error.value = 'Pencarian gagal. Coba lagi.';
        } finally {
            busy.value = false;
        }
    }, 250);
});

function pick(h: Hit) {
    hide();
    router.visit(h.url);
}
function nav(e: KeyboardEvent) {
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        active.value = Math.min(active.value + 1, hits.value.length - 1);
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        active.value = Math.max(active.value - 1, 0);
    } else if (e.key === 'Enter' && hits.value[active.value]) {
        e.preventDefault();
        pick(hits.value[active.value]);
    } else if (e.key === 'Escape') {
        hide();
    }
}

onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
defineExpose({ show });
</script>

<template>
    <button
        type="button"
        class="min-h-11 rounded-lg border border-white/30 px-3 text-sm"
        aria-haspopup="dialog"
        @click="show"
    >
        Telusuri <kbd class="ml-1 text-xs text-white/70">Ctrl K</kbd>
    </button>
    <div
        v-if="open"
        class="fixed inset-0 z-40 flex items-start justify-center bg-black/50 p-4 pt-[12vh]"
        @click.self="hide"
    >
        <div
            role="dialog"
            aria-modal="true"
            aria-label="Pencarian"
            class="w-full max-w-lg rounded bg-white p-3 text-ink shadow-lg"
            @keydown="nav"
        >
            <label for="cari-global" class="sr-only">Cari pelanggan, plat, order, atau item</label>
            <input
                id="cari-global"
                ref="input"
                v-model="q"
                role="combobox"
                aria-expanded="true"
                aria-controls="hasil-cari"
                placeholder="Cari plat, nama pelanggan, nomor order, atau item"
                class="w-full rounded border px-3 py-2"
                autocomplete="off"
            />
            <p v-if="error" class="mt-2 text-sm text-red-800" role="alert">{{ error }}</p>
            <p v-else-if="busy" class="text-steel mt-2 text-sm">Mencari…</p>
            <p v-else-if="q.trim().length < 2" class="text-steel mt-2 text-sm">
                Ketik minimal 2 huruf.
            </p>
            <p v-else-if="hits.length === 0" class="text-steel mt-2 text-sm">Tidak ada hasil.</p>
            <ul id="hasil-cari" role="listbox" class="mt-2 max-h-72 overflow-y-auto">
                <li
                    v-for="(h, i) in hits"
                    :key="`${h.kind}-${h.id}`"
                    role="option"
                    :aria-selected="i === active"
                >
                    <button
                        type="button"
                        class="block min-h-11 w-full px-2 py-2 text-left"
                        :class="i === active ? 'bg-orange-100' : 'hover:bg-stone-100'"
                        @click="pick(h)"
                        @mousemove="active = i"
                    >
                        <span class="font-semibold">{{ h.title }}</span>
                        <span class="text-steel ml-2 text-sm"
                            >{{ kindLabel[h.kind] }} · {{ h.subtitle }}</span
                        >
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>
