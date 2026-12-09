<script setup lang="ts">
import { onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import { errorMessage, http, rupiah, type CatalogItem, type Paginated } from '../../lib/api';

const items = ref<CatalogItem[]>([]);
const lowOnly = ref(false);
const error = ref('');
const form = ref({
    warranty_days: null as number | null,
    warranty_km: null as number | null,
    type: 'part',
    name: '',
    sku: '',
    price: 0,
    stock: 0,
    reorder_point: 0,
});

async function load() {
    error.value = '';
    try {
        items.value = (
            await http.get<Paginated<CatalogItem>>('/catalog', {
                params: lowOnly.value ? { low_stock: 1 } : {},
            })
        ).data.data;
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function create() {
    try {
        await http.post('/catalog', {
            ...form.value,
            sku: form.value.sku || null,
            // isian kosong berarti tanpa garansi
            warranty_days: form.value.warranty_days || null,
            warranty_km: form.value.warranty_km || null,
        });
        form.value = {
            type: 'part',
            name: '',
            sku: '',
            price: 0,
            stock: 0,
            reorder_point: 0,
            warranty_days: null,
            warranty_km: null,
        };
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function adjust(item: CatalogItem, delta: number) {
    try {
        await http.post(`/catalog/${item.id}/stock`, {
            delta,
            reason: delta > 0 ? 'Barang masuk' : 'Koreksi',
        });
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

onMounted(load);
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">Jasa dan suku cadang</h1>
        <p v-if="error" class="mt-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>

        <details class="mt-4 rounded border bg-white p-3">
            <summary class="cursor-pointer font-semibold">Item baru</summary>
            <form class="mt-2 flex flex-wrap gap-2" @submit.prevent="create">
                <select v-model="form.type" aria-label="Jenis" class="rounded border px-2 py-1">
                    <option value="part">Suku cadang</option>
                    <option value="service">Jasa</option>
                </select>
                <input
                    v-model="form.name"
                    placeholder="Nama"
                    aria-label="Nama"
                    class="rounded border px-2 py-1"
                    required
                />
                <input
                    v-model="form.sku"
                    placeholder="SKU"
                    aria-label="SKU"
                    class="w-28 rounded border px-2 py-1"
                />
                <input
                    v-model.number="form.price"
                    type="number"
                    min="0"
                    aria-label="Harga"
                    class="w-32 rounded border px-2 py-1"
                />
                <input
                    v-model.number="form.stock"
                    type="number"
                    min="0"
                    aria-label="Stok awal"
                    class="w-24 rounded border px-2 py-1"
                />
                <input
                    v-model.number="form.reorder_point"
                    type="number"
                    min="0"
                    placeholder="Batas pesan ulang"
                    aria-label="Titik pesan ulang"
                    class="w-40 rounded border px-2 py-1"
                />
                <input
                    v-model.number="form.warranty_days"
                    type="number"
                    min="1"
                    placeholder="Garansi (hari)"
                    aria-label="Garansi hari"
                    class="w-36 rounded border px-2 py-1"
                />
                <input
                    v-model.number="form.warranty_km"
                    type="number"
                    min="1"
                    placeholder="Garansi (km)"
                    aria-label="Garansi km"
                    class="w-36 rounded border px-2 py-1"
                />
                <button class="rounded bg-orange-700 px-3 py-1 text-white">Simpan</button>
            </form>
        </details>

        <label class="mt-4 block text-sm"
            ><input v-model="lowOnly" type="checkbox" @change="load" /> Hanya stok menipis</label
        >

        <div class="overflow-x-auto">
            <table class="mt-4 w-full border bg-white text-sm">
                <thead>
                    <tr class="bg-stone-100 text-left">
                        <th class="p-2">Nama</th>
                        <th class="p-2">Harga</th>
                        <th class="p-2">Stok</th>
                        <th class="p-2"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="i in items" :key="i.id" class="border-t">
                        <td class="p-2">
                            {{ i.name }} <small class="text-stone-500">{{ i.sku }}</small>
                        </td>
                        <td class="p-2">{{ rupiah(i.price) }}</td>
                        <td
                            class="p-2"
                            :class="
                                i.type === 'part' && i.stock <= i.reorder_point
                                    ? 'font-bold text-red-800'
                                    : ''
                            "
                        >
                            {{ i.type === 'part' ? i.stock : '-' }}
                            <span
                                v-if="i.type === 'part' && i.stock <= i.reorder_point"
                                class="ml-1 text-xs font-semibold"
                                >menipis</span
                            >
                        </td>
                        <td class="p-2">
                            <template v-if="i.type === 'part'">
                                <button
                                    class="min-h-11 min-w-11 rounded border font-semibold hover:border-orange-700"
                                    :aria-label="`Tambah stok ${i.name}`"
                                    @click="adjust(i, 1)"
                                >
                                    +1
                                </button>
                                <button
                                    class="ml-2 min-h-11 min-w-11 rounded border font-semibold hover:border-orange-700"
                                    :aria-label="`Kurangi stok ${i.name}`"
                                    @click="adjust(i, -1)"
                                >
                                    −1
                                </button>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
