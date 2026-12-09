<script setup lang="ts">
import { onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import { errorMessage, http } from '../../lib/api';

type Log = {
    id: number;
    action: string;
    subject_type: string | null;
    subject_id: number | null;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    created_at: string;
    user: { id: number; name: string } | null;
};
type Page = { data: Log[]; current_page: number; last_page: number; total: number };

const logs = ref<Log[]>([]);
const page = ref(1);
const lastPage = ref(1);
const action = ref('');
const loading = ref(true);
const error = ref('');

const labels: Record<string, string> = {
    'payment.voided': 'Pembayaran dibatalkan',
    'workorder.cancelled': 'Order dibatalkan',
    'workorder.deleted': 'Order dihapus',
    'workorder.assigned': 'Montir ditugaskan',
    'orderitem.added': 'Item ditambahkan',
    'catalog.price_changed': 'Harga diubah',
    'inspection.saved': 'Inspeksi disimpan',
    'inspection.signed': 'Inspeksi ditandatangani',
    'warranty.claimed': 'Garansi diklaim',
};
const label = (a: string) => labels[a] ?? a;
const when = (iso: string) => new Date(iso).toLocaleString('id-ID');
const show = (v: Record<string, unknown> | null) =>
    v
        ? Object.entries(v)
              .map(([k, x]) => `${k}: ${JSON.stringify(x)}`)
              .join(', ')
        : '-';

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const res = await http.get<Page>('/audit-logs', {
            params: { page: page.value, action: action.value || undefined },
        });
        logs.value = res.data.data;
        lastPage.value = res.data.last_page;
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}
function filter() {
    page.value = 1;
    void load();
}
function go(n: number) {
    page.value = n;
    void load();
}
onMounted(load);
</script>

<template>
    <AppLayout>
        <h1>Riwayat perubahan</h1>
        <p class="text-steel mt-1 text-sm">
            Catatan aksi penting: siapa, kapan, apa, dan nilai sebelum serta sesudahnya. Hanya bisa
            dibaca.
        </p>
        <form class="mt-4 flex flex-wrap items-end gap-2" @submit.prevent="filter">
            <label class="text-sm">
                Jenis aksi diawali
                <input
                    v-model="action"
                    placeholder="contoh: payment"
                    class="mt-1 block rounded border px-2 py-1"
                />
            </label>
            <button class="min-h-11 rounded border px-4">Terapkan</button>
        </form>

        <p v-if="error" class="mt-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>
        <p v-else-if="loading" class="mt-4">Memuat…</p>
        <p v-else-if="logs.length === 0" class="text-steel mt-4">Belum ada catatan.</p>
        <div v-else class="overflow-x-auto">
            <table class="mt-4 w-full border bg-white text-sm">
                <thead>
                    <tr class="text-left">
                        <th class="p-2">Waktu</th>
                        <th class="p-2">Pelaku</th>
                        <th class="p-2">Aksi</th>
                        <th class="p-2">Sebelum</th>
                        <th class="p-2">Sesudah</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="l in logs"
                        :key="l.id"
                        class="border-t align-top"
                        data-testid="audit-row"
                    >
                        <td class="p-2 whitespace-nowrap">{{ when(l.created_at) }}</td>
                        <td class="p-2">{{ l.user?.name ?? 'Sistem' }}</td>
                        <td class="p-2">
                            {{ label(l.action) }}
                            <span class="text-steel block text-xs"
                                >{{ l.subject_type }} {{ l.subject_id }}</span
                            >
                        </td>
                        <td class="p-2 break-words">{{ show(l.before) }}</td>
                        <td class="p-2 break-words">{{ show(l.after) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <nav v-if="lastPage > 1" class="mt-4 flex items-center gap-3 text-sm" aria-label="Halaman">
            <button
                class="min-h-11 rounded border px-3 disabled:opacity-50"
                :disabled="page <= 1"
                @click="go(page - 1)"
            >
                Sebelumnya
            </button>
            <span>Halaman {{ page }} dari {{ lastPage }}</span>
            <button
                class="min-h-11 rounded border px-3 disabled:opacity-50"
                :disabled="page >= lastPage"
                @click="go(page + 1)"
            >
                Berikutnya
            </button>
        </nav>
    </AppLayout>
</template>
