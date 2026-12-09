<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import {
    errorMessage,
    http,
    type Customer,
    type CustomerDetail,
    type Paginated,
} from '../../lib/api';

// Daftar dan detail pelanggan menambahkan jumlah dan daftar kendaraan di luar skema Customer.
type CustomerRow = Customer & { vehicles_count?: number; vehicles?: CustomerDetail['vehicles'] };

const customers = ref<CustomerRow[]>([]);
const q = ref('');
const loading = ref(false);
const error = ref('');
const form = ref({ name: '', phone: '' });
const selected = ref<CustomerRow | null>(null);
const accounts = ref<{ id: number; name: string; email: string }[]>([]);
const accountId = ref(0);

async function link() {
    if (!selected.value || !accountId.value) return;
    try {
        await http.post(`/customers/${selected.value.id}/link-user`, { user_id: accountId.value });
        await open(selected.value);
    } catch (e) {
        error.value = errorMessage(e);
    }
}
const vehicleForm = ref({ plate: '', brand: '', model: '', last_odometer_km: 0 });

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const res = await http.get<Paginated<CustomerRow>>('/customers', {
            params: { q: q.value },
        });
        customers.value = res.data.data;
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

async function create() {
    error.value = '';
    try {
        await http.post('/customers', { name: form.value.name, phone: form.value.phone || null });
        form.value = { name: '', phone: '' };
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function open(c: CustomerRow) {
    const res = await http.get<{ data: CustomerRow }>(`/customers/${c.id}`);
    selected.value = res.data.data;
    accountId.value = 0;
    accounts.value = await http
        .get<{ data: { id: number; name: string; email: string }[] }>('/customer-accounts')
        .then((r) => r.data.data)
        .catch(() => []);
}

async function addVehicle() {
    if (!selected.value) return;
    error.value = '';
    try {
        await http.post('/vehicles', { customer_id: selected.value.id, ...vehicleForm.value });
        vehicleForm.value = { plate: '', brand: '', model: '', last_odometer_km: 0 };
        await open(selected.value);
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

onMounted(load);
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">Pelanggan</h1>
        <p v-if="error" class="mt-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>

        <form class="mt-4 flex flex-wrap gap-2" @submit.prevent="create">
            <label class="sr-only" for="c-name">Nama</label>
            <input
                id="c-name"
                v-model="form.name"
                placeholder="Nama pelanggan"
                class="rounded border px-2 py-1"
                required
            />
            <label class="sr-only" for="c-phone">Nomor ponsel</label>
            <input
                id="c-phone"
                v-model="form.phone"
                placeholder="08xxxxxxxxxx"
                class="rounded border px-2 py-1"
            />
            <button class="rounded bg-orange-700 px-3 py-1 text-white">Tambah</button>
        </form>

        <form class="mt-4" @submit.prevent="load">
            <label class="sr-only" for="c-q">Cari</label>
            <input
                id="c-q"
                v-model="q"
                placeholder="Cari nama atau nomor"
                class="rounded border px-2 py-1"
            />
        </form>

        <p v-if="loading" class="mt-4">Memuat…</p>
        <p v-else-if="customers.length === 0" class="mt-4 text-stone-600">Belum ada pelanggan.</p>
        <ul v-else class="mt-4 divide-y rounded border bg-white">
            <li v-for="c in customers" :key="c.id" class="flex items-center justify-between p-3">
                <span
                    >{{ c.name }} <small class="text-stone-500">{{ c.phone }}</small></span
                >
                <button class="min-h-11 px-2 text-sm underline" @click="open(c)">
                    {{ c.vehicles_count }} kendaraan
                </button>
            </li>
        </ul>

        <section v-if="selected" class="mt-6 rounded border bg-white p-4">
            <h2 class="font-semibold">Kendaraan {{ selected.name }}</h2>
            <p v-if="selected.user_id" class="text-steel mt-1 text-sm">Akun pelanggan tertaut.</p>
            <form
                v-else-if="accounts.length"
                class="mt-2 flex flex-wrap gap-2"
                @submit.prevent="link"
            >
                <select
                    v-model.number="accountId"
                    aria-label="Akun pelanggan"
                    class="rounded border px-2 py-1"
                >
                    <option :value="0" disabled>Pilih akun yang mendaftar</option>
                    <option v-for="a in accounts" :key="a.id" :value="a.id">
                        {{ a.name }} ({{ a.email }})
                    </option>
                </select>
                <button class="rounded border px-3 py-1" :disabled="!accountId">
                    Tautkan akun
                </button>
            </form>
            <ul class="mt-2 text-sm">
                <li v-for="v in selected.vehicles" :key="v.id">
                    <Link :href="`/kendaraan/${v.id}`" class="underline">{{ v.plate }}</Link>
                    · {{ v.brand }} {{ v.model }} · {{ v.last_odometer_km }} km
                </li>
            </ul>
            <form class="mt-3 flex flex-wrap gap-2" @submit.prevent="addVehicle">
                <input
                    v-model="vehicleForm.plate"
                    placeholder="Plat (B 1234 XY)"
                    aria-label="Plat"
                    class="rounded border px-2 py-1"
                    required
                />
                <input
                    v-model="vehicleForm.brand"
                    placeholder="Merek"
                    aria-label="Merek"
                    class="rounded border px-2 py-1"
                    required
                />
                <input
                    v-model="vehicleForm.model"
                    placeholder="Model"
                    aria-label="Model"
                    class="rounded border px-2 py-1"
                />
                <input
                    v-model.number="vehicleForm.last_odometer_km"
                    type="number"
                    min="0"
                    aria-label="Kilometer"
                    class="w-28 rounded border px-2 py-1"
                />
                <button class="rounded bg-orange-700 px-3 py-1 text-white">Tambah kendaraan</button>
            </form>
        </section>
    </AppLayout>
</template>
