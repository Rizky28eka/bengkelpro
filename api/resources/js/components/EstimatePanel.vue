<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { errorMessage, http, rupiah, type Estimate } from '../lib/api';

const props = defineProps<{
    orderId: number;
    catalog: { id: number; name: string; price: number }[];
}>();
const latest = ref<Estimate | null>(null);
const lines = ref<{ catalog_item_id: number; quantity: number }[]>([]);
const pick = ref(0);
const quantity = ref(1);
const link = ref('');
const error = ref('');

const nameOf = (id: number) => props.catalog.find((c) => c.id === id)?.name ?? `#${id}`;
const statusText: Record<string, string> = {
    pending: 'menunggu',
    approved: 'disetujui',
    rejected: 'ditolak',
};

async function load() {
    try {
        latest.value = (
            await http.get<{ data: Estimate | null }>(`/work-orders/${props.orderId}/estimates`)
        ).data.data;
    } catch (e) {
        error.value = errorMessage(e);
    }
}

function addLine() {
    if (!pick.value) return;
    lines.value.push({ catalog_item_id: pick.value, quantity: quantity.value });
    pick.value = 0;
    quantity.value = 1;
}

async function send() {
    error.value = '';
    try {
        const res = await http.post<{ url: string }>(`/work-orders/${props.orderId}/estimates`, {
            items: lines.value,
        });
        link.value = res.data.url;
        lines.value = [];
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

onMounted(load);
</script>

<template>
    <section class="mt-6 rounded border bg-white p-4" aria-label="Estimasi">
        <h2 class="font-semibold">Estimasi untuk pelanggan</h2>
        <p v-if="error" class="mt-2 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>

        <div v-if="latest" class="mt-2 text-sm">
            <p>
                Versi {{ latest.version }} · {{ rupiah(latest.total) }} ·
                {{ latest.responded_at ? 'sudah dijawab' : 'menunggu jawaban' }}
            </p>
            <ul>
                <li v-for="i in latest.items" :key="i.id">
                    {{ i.name }} × {{ i.quantity }}: {{ statusText[i.approval_status] }}
                </li>
            </ul>
        </div>

        <div class="mt-3 flex flex-wrap gap-2">
            <select
                v-model.number="pick"
                aria-label="Item estimasi"
                class="rounded border px-2 py-1"
            >
                <option :value="0" disabled>Pilih item</option>
                <option v-for="c in catalog" :key="c.id" :value="c.id">
                    {{ c.name }} ({{ rupiah(c.price) }})
                </option>
            </select>
            <input
                v-model.number="quantity"
                type="number"
                min="1"
                aria-label="Jumlah estimasi"
                class="w-20 rounded border px-2 py-1"
            />
            <button data-testid="add-line" class="rounded border px-3 py-1" @click="addLine">
                Masukkan
            </button>
        </div>
        <ul v-if="lines.length" class="mt-2 text-sm">
            <li v-for="(l, index) in lines" :key="index">
                {{ nameOf(l.catalog_item_id) }} × {{ l.quantity }}
                <button class="ml-2 underline" @click="lines.splice(index, 1)">hapus</button>
            </li>
        </ul>
        <button
            data-testid="send-estimate"
            class="mt-3 rounded bg-orange-700 px-3 py-1 text-white disabled:opacity-50"
            :disabled="!lines.length"
            @click="send"
        >
            Buat tautan persetujuan
        </button>
        <label v-if="link" class="mt-3 block text-sm">
            Kirim tautan ini ke pelanggan (hanya tampil sekali, berlaku 48 jam)
            <input
                :value="link"
                readonly
                aria-label="Tautan estimasi"
                class="mt-1 w-full rounded border px-2 py-1"
                @focus="($event.target as HTMLInputElement).select()"
            />
        </label>
    </section>
</template>
