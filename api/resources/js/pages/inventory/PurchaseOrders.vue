<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import {
    errorMessage,
    http,
    rupiah,
    type CatalogItem,
    type Paginated,
    type PurchaseOrder,
} from '../../lib/api';

type Supplier = { id: number; name: string };

const orders = ref<PurchaseOrder[]>([]);
const suppliers = ref<Supplier[]>([]);
const parts = ref<CatalogItem[]>([]);
const error = ref('');
const supplierName = ref('');
const supplierId = ref(0);
const line = ref({ catalog_item_id: 0, quantity: 1, unit_cost: 0 });
const lines = ref<{ catalog_item_id: number; quantity: number; unit_cost: number }[]>([]);

const low = computed(() => parts.value.filter((p) => p.stock <= p.reorder_point));
const nameOf = (id: number) => parts.value.find((p) => p.id === id)?.name ?? `#${id}`;
const statusText: Record<string, string> = {
    draft: 'Draf',
    ordered: 'Dipesan',
    received: 'Diterima',
    cancelled: 'Dibatalkan',
};

async function load() {
    try {
        orders.value = (await http.get<{ data: PurchaseOrder[] }>('/purchase-orders')).data.data;
        suppliers.value = (await http.get<{ data: Supplier[] }>('/suppliers')).data.data;
        parts.value = (
            await http.get<Paginated<CatalogItem>>('/catalog', { params: { type: 'part' } })
        ).data.data;
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function act(fn: () => Promise<unknown>) {
    error.value = '';
    try {
        await fn();
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

const addSupplier = () =>
    act(async () => {
        await http.post('/suppliers', { name: supplierName.value });
        supplierName.value = '';
    });

function addLine() {
    if (!line.value.catalog_item_id) return;
    lines.value.push({ ...line.value });
    line.value = { catalog_item_id: 0, quantity: 1, unit_cost: 0 };
}

const create = () =>
    act(async () => {
        await http.post('/purchase-orders', {
            supplier_id: supplierId.value,
            items: lines.value,
        });
        lines.value = [];
    });

const move = (id: number, action: 'order' | 'receive' | 'cancel') =>
    act(() => http.post(`/purchase-orders/${id}/${action}`));

onMounted(load);
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">Pembelian suku cadang</h1>
        <p v-if="error" class="mt-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>

        <section v-if="low.length" data-testid="low-stock" class="mt-4 rounded bg-amber-50 p-3">
            <h2 class="font-semibold">Stok menipis</h2>
            <ul class="text-sm">
                <li v-for="p in low" :key="p.id">
                    {{ p.name }}: {{ p.stock }} (batas {{ p.reorder_point }})
                </li>
            </ul>
        </section>

        <section class="mt-4 rounded border bg-white p-3" aria-label="Pesanan baru">
            <h2 class="font-semibold">Pesanan baru</h2>
            <form class="mt-2 flex flex-wrap gap-2" @submit.prevent="addSupplier">
                <input
                    v-model="supplierName"
                    required
                    placeholder="Pemasok baru"
                    aria-label="Nama pemasok"
                    class="rounded border px-2 py-1"
                />
                <button class="rounded border px-3 py-1">Simpan pemasok</button>
            </form>
            <div class="mt-3 flex flex-wrap gap-2">
                <select
                    v-model.number="supplierId"
                    aria-label="Pemasok"
                    class="rounded border px-2 py-1"
                >
                    <option :value="0" disabled>Pilih pemasok</option>
                    <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                </select>
                <select
                    v-model.number="line.catalog_item_id"
                    aria-label="Suku cadang"
                    class="rounded border px-2 py-1"
                >
                    <option :value="0" disabled>Pilih suku cadang</option>
                    <option v-for="p in parts" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
                <input
                    v-model.number="line.quantity"
                    type="number"
                    min="1"
                    aria-label="Jumlah beli"
                    class="w-24 rounded border px-2 py-1"
                />
                <input
                    v-model.number="line.unit_cost"
                    type="number"
                    min="0"
                    aria-label="Harga beli"
                    class="w-32 rounded border px-2 py-1"
                />
                <button data-testid="add-line" class="rounded border px-3 py-1" @click="addLine">
                    Masukkan
                </button>
            </div>
            <ul v-if="lines.length" class="mt-2 text-sm">
                <li v-for="(l, index) in lines" :key="index">
                    {{ nameOf(l.catalog_item_id) }} × {{ l.quantity }} @ {{ rupiah(l.unit_cost) }}
                    <button class="ml-2 underline" @click="lines.splice(index, 1)">hapus</button>
                </li>
            </ul>
            <button
                data-testid="create-po"
                class="mt-3 rounded bg-orange-700 px-3 py-1 text-white disabled:opacity-50"
                :disabled="!lines.length || !supplierId"
                @click="create"
            >
                Buat pesanan
            </button>
        </section>

        <p v-if="orders.length === 0" class="mt-4 text-stone-600">Belum ada pesanan pembelian.</p>
        <ul v-else class="mt-4 divide-y rounded border bg-white">
            <li v-for="o in orders" :key="o.id" class="p-3 text-sm">
                <p>
                    <strong>#{{ o.id }} · {{ o.supplier }}</strong> · {{ statusText[o.status] }} ·
                    {{ rupiah(o.total) }}
                </p>
                <p class="text-stone-600">
                    {{ o.items.map((i) => `${i.name} × ${i.quantity}`).join(', ') }}
                </p>
                <p class="mt-1 space-x-3">
                    <button
                        v-if="o.status === 'draft'"
                        class="underline"
                        @click="move(o.id, 'order')"
                    >
                        Tandai dipesan
                    </button>
                    <button
                        v-if="o.status === 'ordered'"
                        :data-testid="`receive-${o.id}`"
                        class="underline"
                        @click="move(o.id, 'receive')"
                    >
                        Terima barang
                    </button>
                    <button
                        v-if="o.status === 'draft' || o.status === 'ordered'"
                        class="underline"
                        @click="move(o.id, 'cancel')"
                    >
                        Batalkan
                    </button>
                </p>
            </li>
        </ul>
    </AppLayout>
</template>
