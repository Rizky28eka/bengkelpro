<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import { errorMessage, http, type ReminderRow } from '../../lib/api';

const reminders = ref<ReminderRow[]>([]);
const dueOnly = ref(false);
const error = ref('');
// kanal pesan tiruan tidak boleh tampil seolah benar-benar terkirim
const simulated = !!usePage().props.simulatedMessaging;
const form = ref({ vehicle_id: 0, note: '', due_date: '', due_odometer_km: null as number | null });

async function load() {
    error.value = '';
    try {
        reminders.value = (
            await http.get<{ data: ReminderRow[] }>('/reminders', {
                params: dueOnly.value ? { due: 1 } : {},
            })
        ).data.data;
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function create() {
    try {
        await http.post('/reminders', { ...form.value, due_date: form.value.due_date || null });
        form.value = { vehicle_id: 0, note: '', due_date: '', due_odometer_km: null };
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function send(r: ReminderRow) {
    try {
        await http.post(`/reminders/${r.id}/send`);
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function done(r: ReminderRow) {
    try {
        await http.post(`/reminders/${r.id}/done`);
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

onMounted(load);
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">Pengingat servis</h1>
        <p v-if="error" class="mt-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>

        <details class="mt-4 rounded border bg-white p-3">
            <summary class="cursor-pointer font-semibold">Pengingat baru</summary>
            <form class="mt-2 flex flex-wrap gap-2" @submit.prevent="create">
                <input
                    v-model.number="form.vehicle_id"
                    type="number"
                    min="1"
                    placeholder="ID kendaraan"
                    aria-label="ID kendaraan"
                    class="w-32 rounded border px-2 py-1"
                />
                <input
                    v-model="form.note"
                    placeholder="Catatan (mis. ganti oli)"
                    aria-label="Catatan"
                    class="rounded border px-2 py-1"
                    required
                />
                <input
                    v-model="form.due_date"
                    type="date"
                    aria-label="Tanggal"
                    class="rounded border px-2 py-1"
                />
                <input
                    v-model.number="form.due_odometer_km"
                    type="number"
                    min="1"
                    placeholder="Km"
                    aria-label="Kilometer"
                    class="w-28 rounded border px-2 py-1"
                />
                <button class="rounded bg-orange-700 px-3 py-1 text-white">Simpan</button>
            </form>
        </details>

        <label class="mt-4 block text-sm"
            ><input v-model="dueOnly" type="checkbox" @change="load" /> Hanya yang jatuh
            tempo</label
        >

        <p v-if="reminders.length === 0" class="mt-4 text-stone-600">Tidak ada pengingat.</p>
        <ul v-else class="mt-4 divide-y rounded border bg-white">
            <li v-for="r in reminders" :key="r.id" class="flex items-center justify-between p-2">
                <span>
                    <strong v-if="r.is_due" class="mr-1 text-red-800">Jatuh tempo</strong>
                    {{ r.vehicle.plate }}: {{ r.note }}
                    <small class="text-stone-500">
                        {{ r.due_date ?? '' }}
                        {{
                            r.due_odometer_km
                                ? `· ${r.due_odometer_km} km (sekarang ${r.vehicle.last_odometer_km})`
                                : ''
                        }}
                    </small>
                </span>
                <span class="flex items-center gap-3 text-sm">
                    <span v-if="r.status === 'sent'" class="text-green-800">
                        {{ simulated ? 'Terkirim (simulasi)' : 'Terkirim' }}
                    </span>
                    <span v-else-if="r.status === 'failed'" class="text-red-800">
                        Gagal dikirim: {{ r.last_error }}
                    </span>
                    <button data-testid="send" class="underline" @click="send(r)">
                        {{ r.status === 'pending' ? 'Kirim' : 'Kirim ulang' }}
                    </button>
                    <button class="underline" @click="done(r)">Selesai</button>
                </span>
            </li>
        </ul>
    </AppLayout>
</template>
