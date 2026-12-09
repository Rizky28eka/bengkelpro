<script setup lang="ts">
import { onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import { errorMessage, http, rupiah, type DailyReport } from '../../lib/api';

// 'en-CA' menghasilkan YYYY-MM-DD menurut zona waktu perangkat; toISOString() memakai UTC.
const date = ref(new Date().toLocaleDateString('en-CA'));
const report = ref<DailyReport | null>(null);
const error = ref('');

async function load() {
    error.value = '';
    try {
        report.value = (
            await http.get<{ data: DailyReport }>('/reports/daily', {
                params: { date: date.value },
            })
        ).data.data;
    } catch (e) {
        error.value = errorMessage(e);
    }
}

onMounted(load);
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">Laporan harian</h1>
        <label class="mt-3 block text-sm"
            >Tanggal
            <input v-model="date" type="date" class="ml-2 rounded border px-2 py-1" @change="load"
        /></label>
        <a
            class="mt-2 inline-block text-sm underline"
            :href="`/api/v1/reports/daily.csv?date=${date}`"
            download
        >
            Unduh CSV
        </a>
        <p v-if="error" class="mt-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>
        <template v-if="report">
            <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded border bg-white p-3">
                    <dt class="text-sm">Omzet</dt>
                    <dd class="text-xl font-bold">{{ rupiah(report.revenue) }}</dd>
                </div>
                <div class="rounded border bg-white p-3">
                    <dt class="text-sm">Tunai / transfer</dt>
                    <dd>
                        {{ rupiah(report.revenue_by_method.cash) }} /
                        {{ rupiah(report.revenue_by_method.transfer) }}
                    </dd>
                </div>
                <div class="rounded border bg-white p-3">
                    <dt class="text-sm">Kendaraan</dt>
                    <dd class="text-xl font-bold">{{ report.vehicles }}</dd>
                </div>
                <div class="rounded border bg-white p-3">
                    <dt class="text-sm">Order</dt>
                    <dd class="text-xl font-bold">{{ report.work_orders }}</dd>
                </div>
            </dl>
            <h2 class="mt-6 font-semibold">Suku cadang terpakai</h2>
            <p v-if="report.parts_used.length === 0" class="text-stone-600">Tidak ada.</p>
            <ul v-else class="mt-2 text-sm">
                <li v-for="p in report.parts_used" :key="p.name">
                    {{ p.name }} × {{ p.quantity }}, {{ rupiah(p.value) }}
                </li>
            </ul>
        </template>
    </AppLayout>
</template>
