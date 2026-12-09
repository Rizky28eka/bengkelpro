<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import axios from 'axios';

type Health = { status: 'ok' | 'degraded' | 'down'; checked_at: string };

const health = ref<Health | null>(null);
const failed = ref(false);
let timer: number | undefined;

async function load() {
    try {
        health.value = (await axios.get<Health>('/api/v1/health')).data;
        failed.value = false;
    } catch (e) {
        // 503 membawa status "down" dari server; selain itu server tidak terjangkau
        const data = axios.isAxiosError(e) ? (e.response?.data as Health | undefined) : undefined;
        if (data?.status) health.value = data;
        else failed.value = true;
    }
}

const text = computed(() => {
    if (failed.value)
        return { title: 'Tidak terjangkau', note: 'Server tidak menjawab dari peramban Anda.' };
    switch (health.value?.status) {
        case 'ok':
            return {
                title: 'Semua berjalan',
                note: 'Aplikasi, basis data, dan penyimpanan berfungsi.',
            };
        case 'degraded':
            return {
                title: 'Sebagian terganggu',
                note: 'Fitur inti masih jalan; ada komponen pendukung yang bermasalah.',
            };
        case 'down':
            return {
                title: 'Gangguan',
                note: 'Komponen utama tidak berfungsi. Kami sedang menanganinya.',
            };
        default:
            return { title: 'Memeriksa…', note: '' };
    }
});

onMounted(() => {
    void load();
    timer = window.setInterval(load, 60000);
});
onBeforeUnmount(() => window.clearInterval(timer));
</script>

<template>
    <main class="bg-paper flex min-h-screen items-center justify-center p-4">
        <div class="w-full max-w-md rounded bg-white p-6 sm:p-8">
            <h1 class="display text-3xl">Status BengkelPro</h1>
            <p class="mt-6 text-2xl font-bold" role="status" data-testid="status-title">
                {{ text.title }}
            </p>
            <p class="text-steel mt-1">{{ text.note }}</p>
            <p v-if="health" class="text-steel mt-4 text-sm">
                Diperiksa {{ new Date(health.checked_at).toLocaleTimeString('id-ID') }}. Diperbarui
                tiap menit.
            </p>
            <p class="mt-6 text-sm">
                <a href="/masuk" class="font-semibold underline">Ke halaman masuk</a>
            </p>
        </div>
    </main>
</template>
