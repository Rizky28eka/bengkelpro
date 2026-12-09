<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import { errorMessage, http, statusLabel, type VehicleHistory, type Warranty } from '../../lib/api';

const props = defineProps<{ id: number }>();
const history = ref<VehicleHistory | null>(null);
const error = ref('');
const odometer = ref(0);
const correction = ref(false);
const warranties = ref<Warranty[]>([]);
// klaim dicatat pada order kendaraan ini yang masih berjalan
const openOrder = computed(() =>
    history.value?.orders.find((o) => ['pending', 'in_progress'].includes(o.status)),
);
const warrantyText: Record<string, string> = {
    active: 'Berlaku',
    claimed: 'Sudah diklaim',
    expired: 'Berakhir',
};

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('id-ID') : '-');

async function load() {
    error.value = '';
    try {
        history.value = (
            await http.get<{ data: VehicleHistory }>(`/vehicles/${props.id}/history`)
        ).data.data;
        odometer.value = history.value.vehicle.last_odometer_km;
        warranties.value = await http
            .get<{ data: Warranty[] }>(`/vehicles/${props.id}/warranties`)
            .then((r) => r.data.data)
            .catch(() => []);
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function saveOdometer() {
    error.value = '';
    try {
        await http.patch(`/vehicles/${props.id}`, {
            last_odometer_km: odometer.value,
            odometer_correction: correction.value,
        });
        correction.value = false;
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function claim(id: number) {
    if (!openOrder.value) return;
    error.value = '';
    try {
        await http.post(`/warranties/${id}/claim`, { work_order_id: openOrder.value.id });
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

onMounted(load);
</script>

<template>
    <AppLayout>
        <p v-if="error" class="mb-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>
        <p v-if="!history && !error">Memuat…</p>
        <template v-if="history">
            <h1>
                <span class="plate text-4xl sm:text-6xl">{{ history.vehicle.plate }}</span>
            </h1>
            <p class="mt-3 text-lg">
                {{ history.vehicle.brand }} {{ history.vehicle.model }} ·
                {{ history.vehicle.last_odometer_km }} km
            </p>

            <form class="mt-3 flex flex-wrap items-center gap-2" @submit.prevent="saveOdometer">
                <input
                    v-model.number="odometer"
                    type="number"
                    min="0"
                    aria-label="Kilometer"
                    class="w-32 rounded border px-2 py-1"
                />
                <label class="text-sm">
                    <input v-model="correction" type="checkbox" /> Koreksi (kilometer lebih kecil)
                </label>
                <button class="rounded border px-3 py-1">Simpan kilometer</button>
            </form>

            <template v-if="warranties.length">
                <h2 class="mt-6 font-semibold">Garansi</h2>
                <ul class="mt-2 divide-y rounded border bg-white">
                    <li
                        v-for="w in warranties"
                        :key="w.id"
                        class="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                    >
                        <span>
                            <strong>{{ w.name }}</strong> · {{ warrantyText[w.status] }} · sampai
                            {{ date(w.valid_until_date) }}
                            <template v-if="w.valid_until_odometer">
                                atau {{ w.valid_until_odometer }} km
                            </template>
                        </span>
                        <button
                            v-if="w.status === 'active' && openOrder"
                            :data-testid="`claim-${w.id}`"
                            class="rounded border px-3 py-1"
                            @click="claim(w.id)"
                        >
                            Klaim pada {{ openOrder.number }}
                        </button>
                    </li>
                </ul>
            </template>

            <h2 class="mt-6 font-semibold">Riwayat servis</h2>
            <p v-if="history.orders.length === 0" class="mt-2 text-stone-600">
                Belum ada riwayat servis.
            </p>
            <ul v-else class="mt-2 divide-y rounded border bg-white">
                <li v-for="o in history.orders" :key="o.id" class="p-3 text-sm">
                    <Link :href="`/order/${o.id}`" class="font-semibold underline">
                        {{ o.number }}
                    </Link>
                    · {{ statusLabel[o.status] }} · {{ date(o.created_at) }} ·
                    {{ o.odometer_in_km }} km
                    <p class="text-stone-600">{{ o.items.join(', ') || 'Belum ada item' }}</p>
                </li>
            </ul>
        </template>
    </AppLayout>
</template>
