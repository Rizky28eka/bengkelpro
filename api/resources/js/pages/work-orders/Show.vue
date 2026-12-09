<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import EstimatePanel from '../../components/EstimatePanel.vue';
import InspectionPanel from '../../components/InspectionPanel.vue';
import { useOrderUpdates } from '../../lib/useOrderUpdates';
import {
    errorMessage,
    http,
    nextStatus,
    rupiah,
    statusLabel,
    type CatalogItem,
    type Invoice,
    type Paginated,
    type WorkOrderDetail,
} from '../../lib/api';

const props = defineProps<{ id: number }>();

const order = ref<WorkOrderDetail | null>(null);
const invoice = ref<Invoice | null>(null);
const catalog = ref<CatalogItem[]>([]);
const mechanics = ref<{ id: number; name: string }[]>([]);
const error = ref('');
const itemForm = ref({ catalog_item_id: 0, quantity: 1 });
const payForm = ref({ method: 'cash', amount: 0 });

const next = computed(() => (order.value ? nextStatus[order.value.status] : null));
const editable = computed(
    () => order.value && ['pending', 'in_progress'].includes(order.value.status),
);

async function load() {
    error.value = '';
    try {
        order.value = (
            await http.get<{ data: WorkOrderDetail }>(`/work-orders/${props.id}`)
        ).data.data;
    } catch (e) {
        error.value = errorMessage(e);
        return;
    }
    // Nota dan katalog bisa ditolak untuk peran tertentu (mis. montir tidak melihat nota): itu wajar.
    invoice.value = await http
        .get<{ data: Invoice }>(`/work-orders/${props.id}/invoice`)
        .then((r) => r.data.data)
        .catch(() => null);
    // hanya peran yang boleh menugaskan yang mendapat daftar; peran lain ditolak server
    mechanics.value = await http
        .get<{ data: { id: number; name: string }[] }>('/mechanics')
        .then((r) => r.data.data)
        .catch(() => []);
    catalog.value = await http
        .get<Paginated<CatalogItem>>('/catalog')
        .then((r) => r.data.data)
        .catch(() => []);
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

// Server tetap menolak peran lain; ini hanya menyembunyikan tombol.
const role = (usePage().props.auth as { user: { role: string } | null }).user?.role ?? '';
const isOwner = role === 'owner';
const canEstimate = role === 'owner' || role === 'cashier';
const canInspect = role === 'owner' || role === 'cashier' || role === 'mechanic';
const confirmingCancel = ref(false);
const cancel = () => {
    confirmingCancel.value = false;
    return act(() => http.post(`/work-orders/${props.id}/status`, { status: 'cancelled' }));
};

const assign = (event: Event) =>
    act(() =>
        http.post(`/work-orders/${props.id}/assign`, {
            mechanic_id: Number((event.target as HTMLSelectElement).value),
        }),
    );

const advance = () =>
    act(() => http.post(`/work-orders/${props.id}/status`, { status: next.value }));
const addItem = () => act(() => http.post(`/work-orders/${props.id}/items`, itemForm.value));
const removeItem = (id: number) => act(() => http.delete(`/work-orders/${props.id}/items/${id}`));
// Kunci dipertahankan sampai server menerima, agar kirim ulang tidak mencatat uang dua kali.
let paymentKey = '';
// isi berubah berarti pembayaran lain: kunci lama akan ditolak server (409)
watch(payForm, () => (paymentKey = ''), { deep: true });
const pay = () =>
    act(async () => {
        paymentKey ||= `web-${Date.now()}-${Math.random().toString(36).slice(2)}`;
        await http.post(`/work-orders/${props.id}/payments`, payForm.value, {
            headers: { 'Idempotency-Key': paymentKey },
        });
        paymentKey = '';
    });

onMounted(load);
useOrderUpdates(load);
defineExpose({ load });
</script>

<template>
    <AppLayout>
        <p v-if="error" class="mb-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>
        <p v-if="!order && !error">Memuat…</p>
        <template v-if="order">
            <h1 class="text-2xl font-bold">{{ order.number }}</h1>
            <p class="mt-1">
                {{ order.vehicle.plate }} · {{ order.vehicle.brand }} {{ order.vehicle.model }},
                {{ order.customer.name }}
            </p>
            <p class="mt-1 text-sm text-stone-700">
                Keluhan: {{ order.complaint ?? '-' }} · Km masuk: {{ order.odometer_in_km }}
            </p>
            <p class="mt-1 text-sm">
                Montir: {{ order.mechanic?.name ?? 'belum ditugaskan' }}
                <select
                    v-if="editable && mechanics.length"
                    aria-label="Tugaskan montir"
                    class="ml-2 rounded border px-2 py-1"
                    :value="order.mechanic?.id ?? 0"
                    @change="assign"
                >
                    <option :value="0" disabled>Pilih montir</option>
                    <option v-for="m in mechanics" :key="m.id" :value="m.id">{{ m.name }}</option>
                </select>
            </p>
            <p class="mt-2">
                Status: <strong data-testid="status">{{ statusLabel[order.status] }}</strong>
                <button
                    v-if="next"
                    class="ml-3 rounded bg-orange-700 px-3 py-1 text-white"
                    @click="advance"
                >
                    Tandai {{ statusLabel[next] }}
                </button>
                <template v-if="isOwner && editable">
                    <button
                        v-if="!confirmingCancel"
                        data-testid="cancel"
                        class="ml-3 rounded border border-red-700 px-3 py-1 text-red-700"
                        @click="confirmingCancel = true"
                    >
                        Batalkan order
                    </button>
                    <span v-else class="ml-3">
                        Yakin? Stok suku cadang dikembalikan.
                        <button
                            data-testid="cancel-confirm"
                            class="ml-2 rounded bg-red-700 px-3 py-1 text-white"
                            @click="cancel"
                        >
                            Ya, batalkan
                        </button>
                        <button class="ml-2 underline" @click="confirmingCancel = false">
                            Tidak
                        </button>
                    </span>
                </template>
            </p>

            <section class="mt-6 rounded border bg-white p-4">
                <h2 class="font-semibold">Jasa dan suku cadang</h2>
                <ul v-if="invoice" class="mt-2 text-sm">
                    <li v-for="l in invoice.lines" :key="l.id" class="flex justify-between">
                        <span>{{ l.name }} × {{ l.quantity }}</span>
                        <span>
                            {{ rupiah(l.subtotal) }}
                            <button
                                v-if="editable"
                                class="ml-2 underline"
                                @click="removeItem(l.id)"
                            >
                                hapus
                            </button>
                        </span>
                    </li>
                </ul>
                <form
                    v-if="editable && catalog.length"
                    class="mt-3 flex flex-wrap gap-2"
                    @submit.prevent="addItem"
                >
                    <select
                        v-model.number="itemForm.catalog_item_id"
                        aria-label="Item katalog"
                        class="rounded border px-2 py-1"
                    >
                        <option :value="0" disabled>Pilih item</option>
                        <option v-for="c in catalog" :key="c.id" :value="c.id">
                            {{ c.name }} ({{ rupiah(c.price)
                            }}{{ c.type === 'part' ? `, stok ${c.stock}` : '' }})
                        </option>
                    </select>
                    <input
                        v-model.number="itemForm.quantity"
                        type="number"
                        min="1"
                        aria-label="Jumlah"
                        class="w-20 rounded border px-2 py-1"
                    />
                    <button class="rounded border px-3 py-1">Tambah</button>
                </form>
            </section>

            <EstimatePanel
                v-if="canEstimate && order.status === 'pending'"
                :order-id="props.id"
                :catalog="catalog"
            />

            <InspectionPanel :order-id="props.id" :can-edit="canInspect && editable === true" />

            <section v-if="invoice" class="mt-6 rounded border bg-white p-4" aria-label="Nota">
                <h2 class="font-semibold">Nota</h2>
                <Link :href="`/order/${props.id}/nota`" class="text-sm underline">
                    Lihat dan cetak nota
                </Link>
                <dl class="mt-2 grid grid-cols-2 gap-1 text-sm">
                    <dt>Total</dt>
                    <dd data-testid="total">{{ rupiah(invoice.total) }}</dd>
                    <dt>Dibayar (DP {{ rupiah(invoice.deposit) }})</dt>
                    <dd>{{ rupiah(invoice.paid) }}</dd>
                    <dt>Sisa</dt>
                    <dd data-testid="balance">{{ rupiah(invoice.balance) }}</dd>
                </dl>
                <form
                    v-if="invoice.balance > 0"
                    class="mt-3 flex flex-wrap gap-2"
                    @submit.prevent="pay"
                >
                    <select
                        v-model="payForm.method"
                        aria-label="Metode"
                        class="rounded border px-2 py-1"
                    >
                        <option value="cash">Tunai</option>
                        <option value="transfer">Transfer</option>
                    </select>
                    <input
                        v-model.number="payForm.amount"
                        type="number"
                        min="1"
                        aria-label="Jumlah bayar"
                        class="w-36 rounded border px-2 py-1"
                    />
                    <button class="rounded bg-orange-700 px-3 py-1 text-white">
                        Catat pembayaran
                    </button>
                </form>
            </section>
        </template>
    </AppLayout>
</template>
