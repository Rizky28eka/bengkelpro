<script setup lang="ts">
import { onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import { errorMessage, http, type Inspection, type WorkOrderDetail } from '../../lib/api';

const props = defineProps<{ id: number }>();
const inspection = ref<Inspection | null>(null);
const order = ref<WorkOrderDetail | null>(null);
const loaded = ref(false);
const error = ref('');
const print = () => window.print();
const conditionLabel: Record<string, string> = {
    baik: 'Baik',
    perhatian: 'Perlu perhatian',
    rusak: 'Rusak',
};

onMounted(async () => {
    try {
        order.value = (
            await http.get<{ data: WorkOrderDetail }>(`/work-orders/${props.id}`)
        ).data.data;
        inspection.value = (
            await http.get<{ data: Inspection | null }>(`/work-orders/${props.id}/inspection`)
        ).data.data;
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loaded.value = true;
    }
});
</script>

<template>
    <AppLayout>
        <p v-if="error" class="rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>
        <p v-else-if="!loaded">Memuat…</p>
        <p v-else-if="!inspection" class="text-steel">Belum ada inspeksi untuk order ini.</p>
        <article v-else class="max-w-2xl rounded border bg-white p-4 print:border-0">
            <h1 class="text-2xl font-bold">Hasil inspeksi {{ order?.number }}</h1>
            <p class="mt-1 text-sm">
                {{ order?.vehicle.plate }} · {{ order?.vehicle.brand }} {{ order?.vehicle.model }}
            </p>
            <table class="mt-4 w-full text-sm">
                <thead>
                    <tr class="text-left">
                        <th class="p-2">Bagian</th>
                        <th class="p-2">Kondisi</th>
                        <th class="p-2">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in inspection.items" :key="r.id" class="border-t align-top">
                        <td class="p-2 font-semibold">{{ r.category }}</td>
                        <td class="p-2">{{ conditionLabel[r.condition] }}</td>
                        <td class="p-2">
                            {{ r.notes ?? '-' }}
                            <img
                                v-if="r.photo_url"
                                :src="r.photo_url"
                                :alt="`Foto ${r.category}`"
                                width="160"
                                height="160"
                                class="mt-2 h-32 w-32 rounded object-cover"
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-if="inspection.signed" class="mt-4 text-sm">
                Ditandatangani oleh <strong>{{ inspection.signature_name }}</strong>
            </p>
            <img
                v-if="inspection.signature_url"
                :src="inspection.signature_url"
                alt="Tanda tangan pelanggan"
                width="300"
                height="100"
                class="mt-2 h-20 w-auto"
            />
            <p v-else class="text-steel mt-4 text-sm">Belum ditandatangani pelanggan.</p>
            <button class="mt-4 rounded border px-3 py-2 print:hidden" @click="print">
                Cetak atau simpan PDF
            </button>
        </article>
    </AppLayout>
</template>
