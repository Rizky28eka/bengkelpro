<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import AppLayout from '../components/AppLayout.vue';
import { errorMessage, http, rupiah, type Dashboard } from '../lib/api';
import { useOrderUpdates } from '../lib/useOrderUpdates';

const page = usePage<{ auth: { user: { name: string; role_label: string } } }>();
const data = ref<Dashboard | null>(null);
const workshopCode = usePage().props.workshopCode as string | null | undefined;
const error = ref('');

const cards = computed(() => {
    const d = data.value;
    if (!d) return [];
    return [
        d.revenue_today !== null && {
            label: 'Omzet hari ini',
            value: rupiah(d.revenue_today),
            href: '/laporan',
        },
        d.orders && { label: 'Menunggu', value: d.orders.pending, href: '/order' },
        d.orders && { label: 'Dikerjakan', value: d.orders.in_progress, href: '/order' },
        d.orders && { label: 'Selesai, belum diambil', value: d.orders.done, href: '/order' },
        d.due_reminders !== null && {
            label: 'Pengingat jatuh tempo',
            value: d.due_reminders,
            href: '/pengingat',
        },
        d.low_stock !== null && { label: 'Stok menipis', value: d.low_stock, href: '/katalog' },
    ].filter((c) => c !== false && c !== null);
});
// satu angka utama per peran: omzet bila boleh dilihat, kalau tidak yang paling mendesak
const main = computed(() => cards.value[0]);
const rest = computed(() => cards.value.slice(1));

async function load() {
    try {
        data.value = (await http.get<{ data: Dashboard }>('/dashboard')).data.data;
        error.value = '';
    } catch (e) {
        error.value = errorMessage(e);
    }
}

onMounted(load);
useOrderUpdates(load);
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">Selamat datang, {{ page.props.auth.user.name }}</h1>
        <p class="mt-1 text-stone-700">Anda masuk sebagai {{ page.props.auth.user.role_label }}.</p>
        <p v-if="workshopCode" class="mt-3 text-sm">
            Kode bengkel untuk pelanggan mendaftar:
            <strong class="rounded bg-white px-2 py-1">{{ workshopCode }}</strong>
        </p>
        <p v-if="error" class="mt-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>
        <p v-else-if="!data" class="mt-4">Memuat…</p>
        <Link
            v-if="main"
            :href="main.href"
            class="bg-ink mt-6 block rounded p-6 text-white hover:outline-2 hover:outline-orange-500 sm:p-8"
        >
            <span class="block text-sm text-stone-300">{{ main.label }}</span>
            <span class="display mt-2 block text-4xl break-words sm:text-7xl">{{
                main.value
            }}</span>
        </Link>
        <ul v-if="rest.length" class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
            <li v-for="c in rest" :key="c.label">
                <Link
                    :href="c.href"
                    class="block rounded border bg-white p-4 hover:border-orange-700"
                >
                    <span class="text-steel block text-sm">{{ c.label }}</span>
                    <span class="mt-1 block text-2xl font-bold">{{ c.value }}</span>
                </Link>
            </li>
        </ul>
    </AppLayout>
</template>
