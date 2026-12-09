<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import { useOrderUpdates } from '../../lib/useOrderUpdates';
import {
    errorMessage,
    http,
    nextStatus,
    statusLabel,
    type Paginated,
    type Vehicle,
    type WorkOrderRow,
} from '../../lib/api';

const role = (usePage().props.auth as { user: { role: string } }).user.role;
const canMove = ['owner', 'cashier', 'mechanic'].includes(role);
const orders = ref<WorkOrderRow[]>([]);
const notice = ref('');
const dragId = ref<number | null>(null);
const overCol = ref('');
const status = ref('');
const loading = ref(false);
const error = ref('');
const plateQuery = ref('');
const vehicles = ref<Vehicle[]>([]);
const form = ref({ vehicle_id: 0, complaint: '', odometer_in_km: 0 });

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const res = await http.get<Paginated<WorkOrderRow>>('/work-orders', {
            params: status.value ? { status: status.value } : {},
        });
        orders.value = res.data.data;
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

async function findVehicle() {
    try {
        const res = await http.get<Paginated<Vehicle>>('/vehicles', {
            params: { q: plateQuery.value },
        });
        vehicles.value = res.data.data;
    } catch (e) {
        error.value = errorMessage(e);
    }
}

function pick(v: Vehicle) {
    form.value.vehicle_id = v.id;
    form.value.odometer_in_km = v.last_odometer_km;
}

async function create() {
    error.value = '';
    try {
        const res = await http.post<{ data: { id: number } }>('/work-orders', form.value);
        window.location.href = `/order/${res.data.data.id}`;
    } catch (e) {
        error.value = errorMessage(e);
    }
}

const columns = computed(() => {
    const defs = status.value
        ? [{ key: status.value, label: statusLabel[status.value] }]
        : ['pending', 'in_progress', 'done'].map((k) => ({ key: k, label: statusLabel[k] }));
    return defs.map((d) => ({ ...d, rows: orders.value.filter((o) => o.status === d.key) }));
});

// status hanya maju satu langkah; server menolak lompatan (409) dan montir lain (403)
async function move(o: WorkOrderRow, to: string) {
    notice.value = '';
    error.value = '';
    if (o.status === to) return;
    if (nextStatus[o.status] !== to) {
        error.value = 'Status hanya bisa maju satu langkah: menunggu, dikerjakan, selesai.';
        return;
    }
    try {
        await http.post(`/work-orders/${o.id}/status`, { status: to });
        notice.value = `${o.number} dipindah ke ${statusLabel[to].toLowerCase()}.`;
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

function drop(col: string) {
    const o = orders.value.find((x) => x.id === dragId.value);
    dragId.value = null;
    overCol.value = '';
    if (o) void move(o, col);
}

onMounted(load);
useOrderUpdates(load);
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">Order kerja</h1>
        <p v-if="error" class="mt-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>
        <p v-if="notice" class="mt-3 rounded bg-green-50 p-2 text-green-900" role="status">
            {{ notice }}
        </p>

        <details class="mt-4 rounded border bg-white p-3">
            <summary class="cursor-pointer font-semibold">Order baru</summary>
            <form class="mt-2 flex flex-wrap gap-2" @submit.prevent="findVehicle">
                <input
                    v-model="plateQuery"
                    placeholder="Cari plat"
                    aria-label="Cari plat"
                    class="rounded border px-2 py-1"
                />
                <button class="rounded border px-3 py-1">Cari</button>
            </form>
            <ul class="mt-2 text-sm">
                <li v-for="v in vehicles" :key="v.id">
                    <label
                        ><input type="radio" name="vehicle" :value="v.id" @change="pick(v)" />
                        {{ v.plate }} · {{ v.brand }}</label
                    >
                </li>
            </ul>
            <form v-if="form.vehicle_id" class="mt-2 flex flex-wrap gap-2" @submit.prevent="create">
                <input
                    v-model="form.complaint"
                    placeholder="Keluhan"
                    aria-label="Keluhan"
                    class="flex-1 rounded border px-2 py-1"
                />
                <input
                    v-model.number="form.odometer_in_km"
                    type="number"
                    min="0"
                    aria-label="Kilometer masuk"
                    class="w-32 rounded border px-2 py-1"
                />
                <button class="rounded bg-orange-700 px-3 py-1 text-white">Buat order</button>
            </form>
        </details>

        <label class="mt-6 block text-sm">
            Tampilkan
            <select v-model="status" class="ml-2 rounded border px-2 py-1" @change="load">
                <option value="">Papan kerja</option>
                <option v-for="(label, key) in statusLabel" :key="key" :value="key">
                    Hanya {{ label.toLowerCase() }}
                </option>
            </select>
        </label>

        <p v-if="loading" class="mt-4">Memuat…</p>
        <p v-else-if="orders.length === 0" class="mt-4 text-stone-600">Tidak ada order.</p>
        <div
            v-else
            class="mt-4 grid gap-4"
            :class="status ? 'sm:grid-cols-2 lg:grid-cols-3' : 'lg:grid-cols-3'"
        >
            <section
                v-for="col in columns"
                :key="col.key"
                :aria-label="col.label"
                class="rounded p-3"
                :class="overCol === col.key ? 'bg-orange-100' : 'bg-stone-200/60'"
                @dragover.prevent="canMove && !status && (overCol = col.key)"
                @dragleave="overCol = ''"
                @drop.prevent="canMove && !status && drop(col.key)"
            >
                <h2 v-if="!status" class="mb-3 flex items-baseline justify-between">
                    <span class="display text-lg">{{ col.label }}</span>
                    <span class="text-steel text-sm">{{ col.rows.length }}</span>
                </h2>
                <p v-if="col.rows.length === 0" class="text-steel text-sm">Kosong.</p>
                <ul class="space-y-3">
                    <li
                        v-for="o in col.rows"
                        :key="o.id"
                        data-testid="order-card"
                        class="relative rounded border bg-white p-3 hover:border-orange-700"
                        :draggable="canMove && !status && !!nextStatus[o.status]"
                        @dragstart="dragId = o.id"
                        @dragend="dragId = null"
                    >
                        <span class="plate text-xl">{{ o.vehicle.plate }}</span>
                        <p class="text-steel mt-1 text-sm">{{ o.vehicle.brand }}</p>
                        <p class="mt-2 font-semibold">{{ o.customer.name }}</p>
                        <p class="mt-1 flex justify-between text-sm">
                            <Link
                                :href="`/order/${o.id}`"
                                class="underline after:absolute after:inset-0"
                                >{{ o.number }}</Link
                            >
                            <span class="text-steel">{{
                                o.mechanic?.name ?? 'Belum ada montir'
                            }}</span>
                        </p>
                        <p v-if="status === ''" class="sr-only">{{ statusLabel[o.status] }}</p>
                        <button
                            v-if="canMove && nextStatus[o.status] && o.status !== 'done'"
                            class="relative z-10 mt-3 w-full rounded border px-3 py-2 text-sm font-semibold hover:border-orange-700"
                            @click="move(o, nextStatus[o.status]!)"
                        >
                            {{ o.status === 'pending' ? 'Mulai dikerjakan' : 'Tandai selesai' }}
                            <span class="sr-only">{{ o.number }}</span>
                        </button>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
